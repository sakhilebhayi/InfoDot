<?php

namespace App\Services\Privacy;

use App\Models\EarnerProfile;
use App\Models\Gig;
use App\Models\GigApplication;
use App\Models\GigRating;
use App\Models\GigReport;
use App\Models\User;

/**
 * A copy of everything the gig board holds about one person (R-76 P1, POPIA section 23): their earner record (never a bank account number, which
 * InfoDot never holds), their applications, the gigs they did, the ratings they gave and were given, and the reports they made.
 */
class GigDataExporter
{
    /** @return array<string, mixed> */
    public function export(User $user): array
    {
        $profile = EarnerProfile::where('user_id', $user->getKey())->first();

        return [
            'earner' => $profile === null ? null : [
                'confirmed_18_or_over_at' => $profile->adult_confirmed_at?->toIso8601String(),
                'terms_version' => $profile->terms_version,
                'terms_accepted_at' => $profile->terms_accepted_at?->toIso8601String(),
                'payout_account_ends_in' => $profile->payout_last4,
            ],
            'applications' => GigApplication::with('gig:id,uuid,title')->where('user_id', $user->getKey())->orderBy('id')->get()
                ->map(fn (GigApplication $a) => ['gig' => $a->gig?->title, 'pitch' => $a->pitch, 'status' => $a->status, 'sent_at' => $a->created_at?->toIso8601String()])->all(),
            'gigs_done' => Gig::with('team:id,name')->where('earner_user_id', $user->getKey())->orderBy('id')->get()
                ->map(fn (Gig $g) => ['gig' => $g->title, 'business' => $g->team?->name, 'status' => $g->status, 'price' => Gig::money($g->price_cents),
                    'delivery_note' => $g->delivery_note, 'delivery_link' => $g->delivery_link, 'paid_to_you' => $g->released_at ? Gig::money($g->release_cents) : null])->all(),
            'ratings_given' => GigRating::where('rater_user_id', $user->getKey())->get(['gig_id', 'direction', 'score', 'comment', 'created_at'])->toArray(),
            'ratings_received' => GigRating::query()->whereIn('gig_id', Gig::where('earner_user_id', $user->getKey())->select('id'))
                ->where('direction', GigRating::BUSINESS_RATES_EARNER)->get(['gig_id', 'score', 'comment', 'created_at'])->toArray(),
            'reports_made' => GigReport::where('reporter_user_id', $user->getKey())->get(['gig_id', 'about', 'reason', 'status', 'created_at'])->toArray(),
        ];
    }
}
