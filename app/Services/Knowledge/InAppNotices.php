<?php

namespace App\Services\Knowledge;

use App\Jobs\SendNoticeEmail;
use App\Models\Booking;
use App\Models\BusinessProcess;
use App\Models\Enquiry;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Notifications\NotificationPreferences;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * In-app notices for contributors. `record()` is the only writer; it is called from a listener that can never fail the
 * request that raised the event. Rules, so nobody is nagged and nothing private leaks:
 *  - only the person the event is about is told, never the person who did it (nobody is notified of their own act);
 *  - nothing is recorded for a person who switched notices off;
 *  - the same fact is one notice however often the event is raised (unique per person, kind and reference);
 *  - a notice holds no words; the page writes them from what the viewer may see, so a question that was hidden or made
 *    private afterwards shows as "no longer available", not as its title.
 *
 * Refactoring Phase 2f: the words of a notice are written by NoticeWords; this class records, counts, lists and puts notices away, and stays
 * the one door every caller uses.
 */
class InAppNotices
{
    public function __construct(private NoticeWords $words) {}

    /** A recipient who no longer exists (their account was deleted) is simply not told. */
    public function record(string $kind, ?User $recipient, string $subjectType, int $subjectId, string $ref, ?User $actor = null): bool
    {
        if ($recipient === null || ! in_array($kind, UserNotice::KINDS, true) || (! $recipient->wantsInAppNotices() && ! in_array($kind, UserNotice::SERVICE_KINDS, true))) {
            return false;
        }

        if ($actor !== null && $actor->is($recipient)) {
            return false;
        }

        try {
            $notice = UserNotice::create([
                'user_id' => $recipient->id, 'team_id' => $this->companyOf($recipient, $subjectType, $subjectId), 'priority' => UserNotice::priorityOf($kind),
                'kind' => $kind, 'subject_type' => $subjectType,
                'subject_id' => $subjectId, 'ref' => mb_substr($ref, 0, 96), 'created_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        // R-72 (E-03): security and business notices without a message of their own are emailed as it happens (the job checks the
        // person's settings and everything else when it runs). After the current transaction, so a rolled-back change sends nothing.
        if (SendNoticeEmail::covers($kind)) {
            SendNoticeEmail::dispatch($notice->id)->afterCommit();
        }

        return true;
    }

    /**
     * Business workspace, W3: the company a notice is about, kept only when the person belongs to that company. A customer told about their
     * own enquiry or booking with a business is not part of that business, so their notice carries no company.
     */
    private function companyOf(User $recipient, string $subjectType, int $subjectId): ?int
    {
        $teamId = match ($subjectType) {
            'business' => $subjectId,
            'enquiry' => Enquiry::whereKey($subjectId)->value('team_id'),
            'booking' => Booking::whereKey($subjectId)->value('team_id'),
            'process' => BusinessProcess::whereKey($subjectId)->value('team_id'),
            default => null,
        };

        if ($teamId === null) {
            return null;
        }

        $team = Team::find((int) $teamId);

        return $team !== null && $recipient->belongsToTeam($team) ? $team->id : null;
    }

    /** Unread notices that are still on the person's list (an archived one has been put away and no longer counts). */
    public function unreadCount(User $user): int
    {
        return UserNotice::where('user_id', $user->id)->whereNull('read_at')->whereNull('archived_at')->count();
    }

    /**
     * The bell's unread count and the newest notice id in one query, kept for the rest of the request: the header and the pop-up area both need them, and a page
     * should not pay for them twice.
     *
     * @return array{unread: int, latest: int}
     */
    public function bellSummary(User $user): array
    {
        $key = 'notices.bell.'.$user->getKey();
        $request = request();

        if ($request->attributes->has($key)) {
            return $request->attributes->get($key);
        }

        $row = DB::table('user_notices')->where('user_id', $user->getKey())
            ->selectRaw('max(id) as latest, sum(case when read_at is null and archived_at is null then 1 else 0 end) as unread')->first();
        $summary = ['unread' => (int) ($row->unread ?? 0), 'latest' => (int) ($row->latest ?? 0)];
        $request->attributes->set($key, $summary);

        return $summary;
    }

    /**
     * One page of the person's notices: the current list, or the archive. `$category` is one of UserNotice::CATEGORIES (anything else means all).
     *
     * @return LengthAwarePaginator<UserNotice>
     */
    public function page(User $user, int $perPage = 30, ?string $category = null, bool $archived = false)
    {
        return $this->scope($user, $category, $archived)->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage);
    }

    /**
     * How many notices (current list, or archive) each category holds, with the unread ones counted separately, for the filter chips.
     *
     * @return array<string, array{total: int, unread: int}>
     */
    public function categoryCounts(User $user, bool $archived = false): array
    {
        $out = array_fill_keys(array_keys(UserNotice::CATEGORIES), ['total' => 0, 'unread' => 0]);

        // R-72 (P-24): counted by the database, one row per kind, not one per notice.
        $rows = $this->scope($user, null, $archived)->reorder()->toBase()
            ->selectRaw('kind, count(*) as total, sum(case when read_at is null then 1 else 0 end) as unread')->groupBy('kind')->get();
        foreach ($rows as $row) {
            $c = UserNotice::categoryOf((string) $row->kind);
            $out[$c]['total'] += (int) $row->total;
            $out[$c]['unread'] += (int) $row->unread;
        }

        return $out;
    }

    /** @return Builder<UserNotice> */
    private function scope(User $user, ?string $category, bool $archived)
    {
        $query = UserNotice::where('user_id', $user->id);
        $archived ? $query->whereNotNull('archived_at') : $query->whereNull('archived_at');

        if ($category !== null && isset(UserNotice::CATEGORIES[$category])) {
            $query->whereIn('kind', array_values(array_filter(UserNotice::KINDS, fn (string $k) => UserNotice::categoryOf($k) === $category)));
        }

        return $query;
    }

    /** Puts one notice away (and counts it as read: a notice nobody can see should not hold a badge up). Null when it is not this person's. */
    public function archive(User $user, int $noticeId): ?UserNotice
    {
        $notice = UserNotice::where('user_id', $user->id)->whereKey($noticeId)->first();

        if ($notice !== null && $notice->archived_at === null) {
            $notice->forceFill(['archived_at' => now(), 'read_at' => $notice->read_at ?? now()])->save();
        }

        return $notice;
    }

    public function restore(User $user, int $noticeId): ?UserNotice
    {
        $notice = UserNotice::where('user_id', $user->id)->whereKey($noticeId)->first();

        if ($notice !== null && $notice->archived_at !== null) {
            $notice->forceFill(['archived_at' => null])->save();
        }

        return $notice;
    }

    /** Puts away everything already read. @return int how many */
    public function archiveRead(User $user): int
    {
        return UserNotice::where('user_id', $user->id)->whereNull('archived_at')->whereNotNull('read_at')->update(['archived_at' => now()]);
    }

    /**
     * Notices that arrived after one the page already knew about, still unread and on the list, oldest first, for the pop-ups. Nothing older than
     * ten minutes is offered (a pop-up is news, not a backlog).
     *
     * @return Collection<int, UserNotice>
     */
    public function arrivedAfter(User $user, int $afterId, int $limit = 3)
    {
        $muted = app(NotificationPreferences::class)->mutedPopupKinds($user);

        return UserNotice::where('user_id', $user->id)->where('id', '>', $afterId)->whereNull('read_at')->whereNull('archived_at')
            ->when($muted !== [], fn ($q) => $q->whereNotIn('kind', $muted))
            ->where('created_at', '>=', now()->subMinutes(10))->orderBy('id')->limit($limit)->get();
    }

    /** The newest notice id the person has, so a page can tell later arrivals from what was already there. */
    public function latestId(User $user): int
    {
        return (int) UserNotice::where('user_id', $user->id)->max('id');
    }

    public function markRead(User $user, int $noticeId): ?UserNotice
    {
        $notice = UserNotice::where('user_id', $user->id)->whereKey($noticeId)->first();

        if ($notice !== null && $notice->read_at === null) {
            $notice->forceFill(['read_at' => now()])->save();
        }

        return $notice;
    }

    public function markAllRead(User $user): int
    {
        return UserNotice::where('user_id', $user->id)->whereNull('read_at')->update(['read_at' => now()]);
    }

    /** Read notices older than $readDays and any notice older than $anyDays go. @return int rows removed */
    public function prune(int $readDays = 90, int $anyDays = 365): int
    {
        return UserNotice::where(fn ($q) => $q->whereNotNull('read_at')->where('created_at', '<', now()->subDays($readDays)))
            ->orWhere('created_at', '<', now()->subDays($anyDays))->delete();
    }

    /**
     * One query per kind of subject for a whole page of notices, instead of one per notice (see NoticeWords::preload).
     *
     * @param  iterable<UserNotice>  $notices
     */
    public function preload(iterable $notices): void
    {
        $this->words->preload($notices);
    }

    /**
     * What to show for one notice, from what the signed-in person may see now (see NoticeWords::describe).
     *
     * Holds `text` and `url`, `gone` when the item is no longer there for this reader, and `actions` for an open invitation.
     *
     * @return array<string, mixed>
     */
    public function describe(UserNotice $notice): array
    {
        return $this->words->describe($notice);
    }

    /** An invitation belongs to whoever owns the address it was sent to, and only once that address is confirmed. */
    public static function invitationIsFor(TeamInvitation $invitation, User $user): bool
    {
        return NoticeWords::invitationIsFor($invitation, $user);
    }

    /** The short plate shown beside a notice: what kind of thing happened. */
    public static function label(string $kind): string
    {
        return NoticeWords::label($kind);
    }
}
