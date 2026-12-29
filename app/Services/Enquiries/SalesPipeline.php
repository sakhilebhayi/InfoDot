<?php

namespace App\Services\Enquiries;

use App\Models\Attachment;
use App\Models\Enquiry;
use App\Models\EnquiryMessage;
use App\Models\Team;
use App\Models\User;
use App\Support\Processes\Rhythm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Possible sales in a business's inbox (Business Operating System R7). A person moves a sale from stage to stage; nothing moves it for them.
 * The stage is apart from the status of the conversation: a won sale can still have messages to answer.
 *
 * A lead added by hand is an enquiry nobody sent: it has a name and a way to reach the person, notes, and no conversation. It is never counted
 * as an enquiry received. What identifies the person is removed on request, and a set time after the lead last changed.
 */
final class SalesPipeline
{
    /** Enquiries of these kinds are possible sales from the start; any other can be added. */
    public const KINDS = ['quote', 'product'];

    /** Rows shown for each stage before "show all". */
    public const PER_STAGE = 25;

    public function __construct(private readonly SalesPipelineFeature $feature) {}

    public function available(): bool
    {
        return $this->feature->available();
    }

    /** The stage a new enquiry of this kind starts in. */
    public function firstStage(string $category): ?string
    {
        return $this->available() && in_array($category, self::KINDS, true) ? Enquiry::SALE_NEW : null;
    }

    /**
     * The sales this person may see: all of them for the owner and administrators, otherwise those given to them. An open sale whose
     * details were removed is over: nobody can act on it, so it is not in the list or the totals. A won or lost one stays in both.
     *
     * @return Builder<Enquiry>
     */
    public function visible(Team $team, User $user, bool $manager): Builder
    {
        return Enquiry::query()->where('team_id', $team->id)->whereNotNull('sale_stage')
            ->where(fn (Builder $q) => $q->whereNull('lead_cleared_at')->orWhereNotIn('sale_stage', Enquiry::SALE_OPEN))
            ->when(! $manager, fn (Builder $q) => $q->where('assigned_to', $user->id));
    }

    /**
     * How many sales are in each stage and what those with a value add up to. Won and lost count the last 90 days.
     *
     * @param  Builder<Enquiry>  $visible
     * @return array<string, array{count: int, valued: int, value: int}>
     */
    public function totals(Builder $visible): array
    {
        $rows = (clone $visible)
            ->where(fn (Builder $q) => $q->whereIn('sale_stage', Enquiry::SALE_OPEN)->orWhere('sale_settled_at', '>=', now()->subDays(90)))
            ->selectRaw('sale_stage, count(*) as n, count(sale_value) as valued, coalesce(sum(sale_value), 0) as total')->groupBy('sale_stage')->toBase()->get()->keyBy('sale_stage');

        return collect(Enquiry::SALE_STAGES)->map(fn (string $label, string $stage) => [
            'count' => (int) ($rows[$stage]->n ?? 0), 'valued' => (int) ($rows[$stage]->valued ?? 0), 'value' => (int) ($rows[$stage]->total ?? 0),
        ])->all();
    }

    /**
     * Someone who asked in another way. Whoever adds them has them, so a member can always see the ones they added.
     *
     * @param  array{name: string, phone: ?string, email: ?string, source: string, subject: string, category: string, value: ?int, month: ?string, note: ?string, way?: ?int}  $data
     */
    public function add(Team $team, User $user, array $data): Enquiry
    {
        return DB::transaction(function () use ($team, $user, $data) {
            $lead = new Enquiry(['subject' => $data['subject'], 'category' => $data['category']]);
            $lead->forceFill([
                'team_id' => $team->id, 'assigned_to' => $user->id, 'status' => Enquiry::OPEN, 'sale_stage' => Enquiry::SALE_NEW,
                'sale_value' => $data['value'], 'sale_month' => $data['month'] !== null ? Carbon::parse($data['month'].'-01') : null,
                'lead_source' => $data['source'], 'lead_name' => $data['name'], 'lead_phone' => $data['phone'], 'lead_email' => $data['email'], 'brought_by_run_id' => $data['way'] ?? null,
            ])->save();
            $this->event($lead, $user, 'Added by hand');
            if (filled($data['note'])) {
                EnquiryMessage::create(['enquiry_id' => $lead->id, 'user_id' => $user->id, 'kind' => EnquiryMessage::NOTE, 'body' => trim((string) $data['note']), 'created_at' => now()]);
            }

            return $lead;
        });
    }

    /**
     * Puts an enquiry in the list, moves it, or takes it out (stage null). Only what changed is written in the thread. $way is the run of a way
     * of finding customers that brought it (CustomerTries).
     */
    public function set(Enquiry $enquiry, User $actor, ?string $stage, ?int $value, ?string $month, ?string $reason, ?int $way): void
    {
        $was = $enquiry->sale_stage;
        $settled = in_array($stage, [Enquiry::SALE_WON, Enquiry::SALE_LOST], true);

        DB::transaction(function () use ($enquiry, $actor, $stage, $value, $month, $reason, $way, $was, $settled) {
            $enquiry->forceFill([
                'sale_stage' => $stage,
                'sale_value' => $stage === null ? null : $value,
                'sale_month' => $stage === null || $month === null ? null : Carbon::parse($month.'-01'),
                'sale_lost_reason' => $stage === Enquiry::SALE_LOST ? $reason : null,
                'brought_by_run_id' => $stage === null ? null : $way,
                'sale_settled_at' => $settled ? ($stage === $was ? $enquiry->sale_settled_at : now()) : null,
            ]);
            // A lead added by hand has no conversation, so its status follows the sale: once it is won or lost, nothing more is waited for.
            if ($enquiry->isByHand()) {
                $enquiry->status = $settled ? Enquiry::RESOLVED : Enquiry::OPEN;
            }
            if (! $enquiry->isDirty()) {
                return;
            }
            $moved = $stage !== $was;
            $enquiry->save();
            $this->event($enquiry, $actor, match (true) {
                $moved && $stage === null => 'Taken out of the sales list',
                $moved && $stage === Enquiry::SALE_LOST => 'Sale: Lost, '.mb_strtolower(Enquiry::SALE_LOST_REASONS[$reason] ?? 'no reason given'),
                $moved => 'Sale: '.Enquiry::SALE_STAGES[$stage],
                default => 'Sale details changed',
            });
        });
    }

    /** An enquiry that turns out to be about something already bought is not an open sale. A won or lost one stays as it was. */
    public function leaveFor(Enquiry $enquiry): void
    {
        if (in_array($enquiry->sale_stage, Enquiry::SALE_OPEN, true)) {
            $enquiry->forceFill(['sale_stage' => null, 'sale_value' => null, 'sale_month' => null, 'brought_by_run_id' => null]);
        }
    }

    /**
     * Removes everything that says who a lead added by hand was: the name, how to reach them, what they asked for, the notes and their files.
     * The stage, value and dates stay, so a won or lost sale still counts in the business's figures.
     */
    public function clear(Enquiry $lead): void
    {
        if (! $lead->isByHand() || $lead->lead_cleared_at !== null) {
            return;
        }

        DB::transaction(function () use ($lead) {
            $messages = EnquiryMessage::where('enquiry_id', $lead->id)->pluck('id');
            // One at a time: each file is deleted with its record.
            Attachment::where('attachable_type', (new EnquiryMessage)->getMorphClass())->whereIn('attachable_id', $messages)->get()->each(fn (Attachment $a) => $a->delete());
            EnquiryMessage::whereIn('id', $messages)->delete();
            $lead->forceFill([
                'subject' => 'Details removed', 'lead_name' => null, 'lead_phone' => null, 'lead_email' => null, 'lead_cleared_at' => now(),
                'follow_up_on' => null, 'status' => Enquiry::RESOLVED,
            ]);
            Enquiry::withoutTimestamps(fn () => $lead->save());
        });
    }

    /** @return int leads cleared because nothing changed on them for the whole period */
    public function clearOld(): int
    {
        $cleared = 0;
        Enquiry::query()->whereNotNull('lead_source')->whereNull('lead_cleared_at')
            ->where('updated_at', '<', now()->subMonthsNoOverflow((int) config('enquiries.lead_months')))
            ->chunkById(100, function ($leads) use (&$cleared) {
                foreach ($leads as $lead) {
                    $this->clear($lead);
                    $cleared++;
                }
            });

        return $cleared;
    }

    /** "R45 000" */
    public static function rand(int $value): string
    {
        return 'R'.number_format($value, 0, '.', ' ');
    }

    /** @return array<string, string> the months a sale may be expected in: this one and the next 17, and the one it already has. */
    public static function months(?Carbon $has = null): array
    {
        $months = [];
        if ($has !== null && $has->lt(Rhythm::today()->startOfMonth())) {
            $months[$has->format('Y-m')] = $has->format('F Y');
        }
        for ($i = 0; $i < 18; $i++) {
            $m = Rhythm::today()->startOfMonth()->addMonths($i);
            $months[$m->format('Y-m')] = $m->format('F Y');
        }

        return $months;
    }

    private function event(Enquiry $enquiry, User $actor, string $what): void
    {
        EnquiryMessage::create(['enquiry_id' => $enquiry->id, 'user_id' => $actor->id, 'kind' => EnquiryMessage::EVENT, 'body' => $what, 'created_at' => now()]);
    }
}
