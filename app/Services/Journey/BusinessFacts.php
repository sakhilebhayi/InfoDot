<?php

namespace App\Services\Journey;

use App\Models\Enquiry;
use App\Models\Team;
use App\Models\TeamProfile;
use App\Support\BusinessTools;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What InfoDot can truthfully say about one business today, counted from records it holds: profile completeness, platforms switched on, people and
 * invitations, enquiries received and answered. Anything held by another Dot platform (tasks, sales, revenue) is not read here and is never
 * estimated; the dashboard says so and says how to see it.
 */
final class BusinessFacts
{
    /** @return array{essentials: array{done: int, total: int, missing: list<string>}, products: bool, public: bool, accepts: bool, platforms: int, switchable: int, people: int, pending_invites: int, enquiries: array{total: int, last_30_days: int, answered: int, waiting: int, oldest_waiting_days: ?int}} */
    public static function for(Team $team): array
    {
        $profile = $team->profile()->first();
        $checks = [
            'a description' => filled($profile?->description),
            'an industry' => filled($team->industry) && $team->industry !== 'general',
            'a way to contact it' => filled($profile?->website) || filled($profile?->contact_email) || filled($profile?->contact_phone),
            'a logo' => $team->logo()->exists(),
        ];

        $enq = Enquiry::query()->where('team_id', $team->id)->received();
        $waitingQuery = (clone $enq)->whereNull('first_response_at')->whereNotIn('status', [Enquiry::RESOLVED, Enquiry::CLOSED])->where('category', '!=', Enquiry::APPOINTMENT);
        $oldest = (clone $waitingQuery)->min('created_at');

        return [
            'essentials' => ['done' => count(array_filter($checks)), 'total' => count($checks), 'missing' => array_keys(array_filter($checks, fn ($ok) => ! $ok))],
            'products' => filled($profile?->products_services),
            'public' => $profile?->visibility === TeamProfile::PUBLIC,
            'accepts' => (bool) ($profile->accepts_enquiries ?? false),
            'platforms' => DB::table('platform_entitlements')->where('team_id', $team->id)->whereIn('status', ['active', 'trial'])->where('source', '!=', 'core')->distinct()->count('platform_key'),
            'switchable' => collect((array) config('onboarding.objectives'))->pluck('platforms')->flatten()->unique()->filter(fn ($k) => BusinessTools::shown((string) $k))->count(),
            'people' => $team->users()->count() + 1,
            'pending_invites' => $team->teamInvitations()->count(),
            'enquiries' => [
                'total' => (clone $enq)->count(),
                'last_30_days' => (clone $enq)->where('created_at', '>=', now()->subDays(30))->count(),
                'answered' => (clone $enq)->whereNotNull('first_response_at')->count(),
                'waiting' => (clone $waitingQuery)->count(),
                'oldest_waiting_days' => $oldest === null ? null : (int) Carbon::parse($oldest)->diffInDays(now()),
            ],
        ];
    }

    /**
     * Next things worth doing, each one read from the facts above. Nothing is suggested that the facts do not support.
     *
     * @param  array<string, mixed>  $f  the result of for()
     * @return list<array{key: string, title: string, why: string, url: string, action: string}>
     */
    public static function recommendations(Team $team, array $f): array
    {
        $out = [];
        $e = $f['enquiries'];

        if ($e['waiting'] > 0) {
            $out[] = ['key' => 'reply', 'title' => $e['waiting'] === 1 ? 'An enquiry is waiting for a reply' : $e['waiting'].' enquiries are waiting for a reply',
                'why' => 'The oldest has waited '.($e['oldest_waiting_days'] === 0 ? 'less than a day' : $e['oldest_waiting_days'].' '.($e['oldest_waiting_days'] === 1 ? 'day' : 'days')).'. A quick, clear reply is often what turns interest into an order.',
                'url' => route('inbox'), 'action' => 'Open the inbox'];
        } elseif ($e['total'] > 0 && $e['answered'] === $e['total']) {
            $out[] = ['key' => 'follow-up', 'title' => 'You have answered every enquiry', 'why' => 'Set a follow-up date on the ones that are still open, so none goes quiet.', 'url' => route('inbox'), 'action' => 'Review the inbox'];
        }

        if ($f['essentials']['missing'] !== []) {
            $out[] = ['key' => 'essentials', 'title' => 'Complete your business page', 'why' => 'Still to add: '.implode(', ', $f['essentials']['missing']).'. Customers decide quickly whether a business looks real.', 'url' => route('business.edit', $team), 'action' => 'Edit the business page'];
        }
        if (! $f['products']) {
            $out[] = ['key' => 'products', 'title' => 'Say what you sell', 'why' => 'Your products and services are blank, so people who find your page cannot tell whether you offer what they need.', 'url' => route('business.edit', $team), 'action' => 'Add products and services'];
        }
        if (! $f['public']) {
            $out[] = ['key' => 'public', 'title' => 'Your business page is not public', 'why' => 'Only people you choose can see it, so it cannot bring in new customers. You can make it public when you are ready.', 'url' => route('business.edit', $team), 'action' => 'Choose who can see it'];
        } elseif (! $f['accepts']) {
            $out[] = ['key' => 'accepts', 'title' => 'Switch on enquiries', 'why' => 'Your page is public but does not accept enquiries, so a visitor has no way to write to you.', 'url' => route('business.edit', $team), 'action' => 'Allow enquiries'];
        }
        if ($f['pending_invites'] > 0) {
            $out[] = ['key' => 'invites', 'title' => $f['pending_invites'] === 1 ? 'One invitation has not been answered' : $f['pending_invites'].' invitations have not been answered', 'why' => 'You can resend or withdraw each one from the people list.', 'url' => route('teams.show', $team).'#members', 'action' => 'See the invitations'];
        }
        if ($f['platforms'] === 0) {
            $out[] = ['key' => 'platforms', 'title' => 'Switch on a platform that fits', 'why' => 'None of the Dot platforms is switched on for this business yet. Choose one for the job that costs you the most time.', 'url' => route('onboarding.recommendations'), 'action' => 'See the suggestions'];
        }

        return array_slice($out, 0, 4);
    }
}
