<?php

namespace App\Services\Journey;

use App\Models\EmailSuppression;
use App\Models\JourneyEmail;
use App\Models\User;
use Carbon\CarbonInterface;

/** What the journey email engine has recorded, counted from its own table. No opens or clicks: nothing is tracked in the message. */
final class JourneyMailReport
{
    /** @return array{rows: list<array{label: string, step: string, sent: int, failed: int}>, opted_out: int, suppressed: int} */
    public static function summary(?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $rows = JourneyEmail::query()
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to))
            ->selectRaw("sequence, step, sum(case when status = 'sent' then 1 else 0 end) as sent, sum(case when status = 'failed' then 1 else 0 end) as failed")
            ->groupBy('sequence', 'step')->orderBy('sequence')->orderBy('step')->get();

        return [
            'rows' => $rows->map(fn ($r) => [
                'label' => (string) config('journey_mail.sequences.'.$r->sequence.'.label', $r->sequence),
                'step' => (string) $r->step, 'sent' => (int) $r->sent, 'failed' => (int) $r->failed,
            ])->all(),
            'opted_out' => User::query()->whereNotNull('journey_emails_off_at')->count(),
            'suppressed' => EmailSuppression::query()->count(),
        ];
    }
}
