<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Models\User;
use App\Services\Knowledge\KnowledgeSeeder;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * R-77 (owner order 2026-12-02): there must be ONE official InfoDot account, the one in config('knowledge.official.email')
 * (info@infodot.co.za). This moves everything another account holds onto it (every row that points at the old user or
 * its personal workspace), makes the official account verified, then deletes the old account and its workspace.
 *
 * Safe by construction: the whole move is one transaction, so a row the database will not let go of aborts everything and
 * nothing is lost; --dry prints the inventory and writes nothing; a platform administrator is never deleted; rows that would
 * duplicate one the target already has (a like, a membership) are dropped, never merged into a conflict. Take a backup first.
 */
class ConsolidateOfficialAccount extends Command
{
    protected $signature = 'knowledge:consolidate-account
        {--from=library@infodot.co.za : The account to fold into the official one and delete}
        {--dry : List what would move; write nothing}';

    protected $description = 'Move everything from another InfoDot account onto the official account, verify it, and delete the other account (R-77)';

    /** Tables that only make sense for the account that is going away: removed, not moved. */
    private const DISCARD = ['sessions', 'personal_access_tokens', 'notifications'];

    public function handle(KnowledgeSeeder $seeder): int
    {
        $toEmail = (string) config('knowledge.official.email');
        $fromEmail = (string) $this->option('from');
        $dry = (bool) $this->option('dry');

        if ($toEmail === '' || strcasecmp($toEmail, $fromEmail) === 0) {
            $this->error('The account to remove must differ from the official account ('.$toEmail.').');

            return self::FAILURE;
        }

        $from = User::where('email', $fromEmail)->first();

        if (! $from) {
            $this->warn('No account '.$fromEmail.' exists. Nothing to move.');
            $this->line($this->ensureOfficial($seeder, $dry));

            return self::SUCCESS;
        }

        if ($from->hasPlatformAdminRole()) {
            $this->error($fromEmail.' is a platform administrator. It is never deleted by this command.');

            return self::FAILURE;
        }

        $to = User::where('email', $toEmail)->first();

        if (! $to && $dry) {
            $this->line('The official account '.$toEmail.' does not exist yet; a real run creates it (verified) first.');
        } elseif (! $to) {
            $to = $seeder->officialAccount();
        }

        $fromTeams = Team::where('user_id', $from->id)->where('personal_team', true)->pluck('id')->all();

        $toTeamId = $this->teamIdOf($to);

        $userRefs = $this->references('users', 'id', $from->id);
        $teamRefs = $fromTeams === [] ? [] : $this->references('teams', 'id', $fromTeams);

        $this->info(sprintf('Moving %s (#%d, "%s") onto %s%s.', $fromEmail, $from->id, $from->name, $toEmail, $to ? ' (#'.$to->id.')' : ''));
        foreach (array_merge($teamRefs, $userRefs) as $ref) {
            $this->line(sprintf('  %-45s %-22s %d row(s)%s', $ref['table'], $ref['column'], $ref['count'], in_array($ref['table'], self::DISCARD, true) ? '  (removed, not moved)' : ''));
        }

        if ($dry) {
            $this->info('Dry run: nothing was written.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($from, $to, $fromTeams, $toTeamId, $teamRefs, $userRefs): void {
            if ($to->email_verified_at === null) {
                $to->forceFill(['email_verified_at' => now()])->save();
            }

            // Workspace rows first: they point at the old personal team, which must be free before it can be deleted.
            foreach ($teamRefs as $ref) {
                if ($ref['table'] === 'teams' || $this->isMembership($ref['table'], $ref['column'])) {
                    continue;
                }
                if ($ref['table'] === 'users' && $ref['column'] === 'current_team_id') {
                    // Someone whose active workspace was the old one: they fall back to their own.
                    DB::table('users')->whereIn('current_team_id', $fromTeams)->update(['current_team_id' => null]);

                    continue;
                }
                $this->repoint($ref['table'], $ref['column'], $fromTeams, $toTeamId);
            }

            foreach ($fromTeams as $teamId) {
                foreach ($this->references('teams', 'id', $teamId) as $ref) {
                    if ($ref['table'] !== 'teams' && $this->isMembership($ref['table'], $ref['column'])) {
                        DB::table($ref['table'])->where($ref['column'], $teamId)->delete();
                    }
                }
                DB::table('teams')->where('id', $teamId)->delete();
            }

            foreach ($userRefs as $ref) {
                if (in_array($ref['table'], self::DISCARD, true)) {
                    DB::table($ref['table'])->where($ref['column'], $from->id)->delete();

                    continue;
                }
                $this->repoint($ref['table'], $ref['column'], [$from->id], $to->id);
            }

            if (Schema::hasTable('password_reset_tokens')) {
                DB::table('password_reset_tokens')->where('email', $from->email)->delete();
            }
            DB::table('users')->where('id', $from->id)->delete();
        });

        $this->info('Done. '.$fromEmail.' is gone; everything it held is on '.$toEmail.', which is verified.');

        return self::SUCCESS;
    }

    private function teamIdOf(?User $user): ?int
    {
        if ($user === null) {
            return null;
        }

        return $user->current_team_id ?? Team::where('user_id', $user->id)->where('personal_team', true)->value('id');
    }

    private function ensureOfficial(KnowledgeSeeder $seeder, bool $dry): string
    {
        $email = (string) config('knowledge.official.email');

        if (User::where('email', $email)->exists()) {
            return $dry ? 'Official account exists.' : $this->verify(User::where('email', $email)->first());
        }

        return $dry ? 'The official account does not exist yet.' : $this->verify($seeder->officialAccount());
    }

    private function verify(User $user): string
    {
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return 'Official account '.$user->email.' (#'.$user->id.') is verified.';
    }

    /**
     * Every column that points at the given table's key: real foreign keys, plus any column called user_id or team_id (some
     * tables have no constraint). Each with how many rows hold the given value(s).
     *
     * @param  int|list<int>  $ids
     * @return list<array{table: string, column: string, count: int}>
     */
    private function references(string $target, string $key, int|array $ids): array
    {
        $ids = (array) $ids;
        $found = [];

        foreach (Schema::getTables() as $table) {
            $name = $table['name'];
            $columns = [];

            foreach (Schema::getForeignKeys($name) as $fk) {
                if ($fk['foreign_table'] === $target && count($fk['columns']) === 1) {
                    $columns[] = $fk['columns'][0];
                }
            }

            if ($target === 'users' && Schema::hasColumn($name, 'user_id')) {
                $columns[] = 'user_id';
            }

            if ($target === 'teams' && Schema::hasColumn($name, 'team_id')) {
                $columns[] = 'team_id';
            }

            foreach (array_unique($columns) as $column) {
                $count = DB::table($name)->whereIn($column, $ids)->count();
                if ($count > 0) {
                    $found[] = ['table' => $name, 'column' => $column, 'count' => $count];
                }
            }
        }

        return $found;
    }

    /** Pivot rows that say who belongs to a workspace: removed with the workspace, never moved. */
    private function isMembership(string $table, string $column): bool
    {
        return in_array($table, ['team_user', 'team_invitations'], true);
    }

    /**
     * @param  list<int>  $oldIds
     */
    private function repoint(string $table, string $column, array $oldIds, ?int $newId): void
    {
        if ($newId === null) {
            return;
        }

        try {
            DB::table($table)->whereIn($column, $oldIds)->update([$column => $newId]);
        } catch (QueryException) {
            // A unique key already holds the new owner's twin of some rows (a like, a vote): keep theirs, drop ours.
            $ignore = DB::getDriverName() === 'sqlite' ? 'UPDATE OR IGNORE' : 'UPDATE IGNORE';
            $marks = implode(',', array_fill(0, count($oldIds), '?'));
            DB::update("{$ignore} `{$table}` SET `{$column}` = ? WHERE `{$column}` IN ({$marks})", array_merge([$newId], $oldIds));
            DB::table($table)->whereIn($column, $oldIds)->delete();
        }
    }
}
