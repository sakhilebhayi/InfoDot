<?php

namespace App\Services\Enquiries;

use App\Models\BookingSetting;
use App\Models\Enquiry;
use App\Models\EnquiryAnswerTimes;
use App\Models\EnquiryMessage;
use App\Models\Team;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Support requests in a business's inbox (Business Operating System R7): the enquiries about something a customer bought. The clock starts at the
 * first message the business has not answered and stops when it answers or settles the request, so `answer_by` is empty whenever nothing waits.
 * What is late is worked out when it is read; nothing runs on a schedule. The customer sees neither the priority nor the time.
 */
final class CustomerSupport
{
    /** @var array<int, \DateTimeZone> one lookup for each business, however many rows a list has */
    private array $zones = [];

    public function __construct(private readonly CustomerSupportFeature $feature) {}

    public function available(): bool
    {
        return $this->feature->available();
    }

    public function isRequest(Enquiry $enquiry): bool
    {
        return $enquiry->category === Enquiry::SUPPORT && $this->available();
    }

    public function times(Team $team): EnquiryAnswerTimes
    {
        return EnquiryAnswerTimes::where('team_id', $team->id)->first() ?? (new EnquiryAnswerTimes)->forceFill(['team_id' => $team->id]);
    }

    /** Works out again when this request must be answered. Called after anything that can change it. */
    public function settle(Enquiry $enquiry): void
    {
        if (! $this->available()) {
            return;
        }

        $by = null;
        $since = $enquiry->category === Enquiry::SUPPORT && ! in_array($enquiry->status, [Enquiry::RESOLVED, Enquiry::CLOSED], true) ? $this->waitingSince($enquiry) : null;

        if ($since !== null) {
            $times = $this->times($enquiry->team);
            $hours = $times->getAttribute($enquiry->priority);
            $by = $hours === null ? null : $this->after($since, (int) $hours, $times->weekends, $this->zone($enquiry->team));
        }

        $enquiry->forceFill(['answer_by' => $by]);
        if ($enquiry->isDirty('answer_by')) {
            // The inbox is in order of what last happened in each conversation, and this is not something that happened in it.
            Enquiry::withoutTimestamps(fn () => $enquiry->saveQuietly());
        }
    }

    /** The business changed how long it gives itself: every request that waits gets its new time. */
    public function settleAll(Team $team): void
    {
        Enquiry::where('team_id', $team->id)->where('category', Enquiry::SUPPORT)->active()->with('team')
            ->chunkById(200, fn ($page) => $page->each(fn (Enquiry $e) => $this->settle($e)));
    }

    /** @param Builder<Enquiry> $query */
    public function late(Builder $query): void
    {
        $query->where('category', Enquiry::SUPPORT)->active()->where('answer_by', '<', now());
    }

    public function isLate(Enquiry $enquiry): bool
    {
        return $this->isRequest($enquiry) && $enquiry->answer_by !== null && $enquiry->answer_by->isPast();
    }

    /** "Tue 2 Dec, 14:00" in the business's own time zone, named when it is not the one InfoDot shows times in; null when nothing waits or no time was set. */
    public function answerByLabel(Enquiry $enquiry): ?string
    {
        if ($enquiry->answer_by === null || ! $this->isRequest($enquiry)) {
            return null;
        }

        $zone = $this->zone($enquiry->team);
        $named = $zone->getName() === config('app.display_timezone') ? '' : ' ('.$zone->getName().')';

        return $enquiry->answer_by->copy()->setTimezone($zone)->format('D j M, H:i').$named;
    }

    /** Whether to ask the customer now: it is marked resolved, and they have not said. */
    public function asks(Enquiry $enquiry): bool
    {
        return $this->isRequest($enquiry) && $enquiry->status === Enquiry::RESOLVED && $enquiry->solved_asked_at !== null && $enquiry->solved === null;
    }

    /** @return array{yes: int, answers: int} what customers last said about the business's requests, in the last 90 days */
    public function said(Team $team): array
    {
        $answers = Enquiry::where('team_id', $team->id)->where('category', Enquiry::SUPPORT)->whereNotNull('solved')->where('solved_asked_at', '>=', now()->subDays(90))
            ->selectRaw('solved, count(*) as n')->groupBy('solved')->toBase()->pluck('n', 'solved');

        return ['yes' => (int) ($answers[1] ?? 0), 'answers' => (int) $answers->sum()];
    }

    /** When the oldest message the business has not answered arrived. Internal notes and events are not answers. */
    private function waitingSince(Enquiry $enquiry): ?Carbon
    {
        $answered = EnquiryMessage::where('enquiry_id', $enquiry->id)->where('kind', EnquiryMessage::BUSINESS)->max('id') ?? 0;
        $first = EnquiryMessage::where('enquiry_id', $enquiry->id)->where('kind', EnquiryMessage::CUSTOMER)->where('id', '>', $answered)->orderBy('id')->first();

        return $first?->created_at;
    }

    /** So many hours later, counting Saturdays and Sundays or passing over them. */
    private function after(Carbon $from, int $hours, bool $weekends, \DateTimeZone $zone): Carbon
    {
        if ($weekends) {
            return $from->copy()->addHours($hours);
        }

        $at = $from->copy()->setTimezone($zone);
        $left = $hours * 3600;

        while (true) {
            if ($at->isWeekend()) {
                $at = $at->copy()->next(Carbon::MONDAY)->startOfDay();
            }
            $midnight = $at->copy()->addDay()->startOfDay();
            $today = $midnight->getTimestamp() - $at->getTimestamp();
            if ($left <= $today) {
                $at = $at->copy()->addSeconds($left);

                // Ending exactly at midnight on Friday is the end of Friday, not a time on Saturday.
                return $at->setTimezone('UTC');
            }
            $left -= $today;
            $at = $midnight;
        }
    }

    private function zone(Team $team): \DateTimeZone
    {
        return $this->zones[$team->id] ??= BookingSetting::forTeam($team)->zone();
    }
}
