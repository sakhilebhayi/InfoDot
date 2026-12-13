<?php

namespace App\Services\Earn;

use App\Models\BusinessPack;
use App\Models\BusinessService;
use App\Models\StarterKit;
use App\Models\TeamProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Jetstream\Contracts\CreatesTeams;

/**
 * Starter kits (R-76 P3): from a business pack to a business that can take a first enquiry and a first payment, in one afternoon.
 *
 * InfoDot sets up its own parts in one step: a company (through the normal CreateTeam action, so it gets its owner code and everything a company
 * gets), a PRIVATE business page carrying the pack's offer, the pack as its first service, and enquiries on. The Dot platforms in the kit open
 * signed in from the checklist; nothing is created on another platform without the person doing it there. Platform steps are ticked by the
 * person; InfoDot's own steps tick themselves from what is really on the page.
 */
class StarterKits
{
    public function __construct(private readonly EarnFeatures $features) {}

    public function for(User $user, BusinessPack $pack): ?StarterKit
    {
        return StarterKit::with('team.profile')->where('user_id', $user->getKey())->where('pack_slug', $pack->slug)->first();
    }

    public function setUp(User $user, BusinessPack $pack, string $businessName): StarterKit
    {
        if ($existing = $this->for($user, $pack)) {
            return $existing;
        }

        $team = app(CreatesTeams::class)->create($user, ['name' => $businessName, 'description' => $pack->offer, 'visibility' => TeamProfile::PRIVATE]);

        return DB::transaction(function () use ($user, $pack, $team) {
            $service = new BusinessService(['name' => $pack->title, 'kind' => 'service', 'description' => $pack->offer]);
            $service->team()->associate($team);
            $service->save();

            return StarterKit::create(['user_id' => $user->getKey(), 'team_id' => $team->getKey(), 'pack_slug' => $pack->slug, 'ticked' => []]);
        });
    }

    /**
     * The checklist: InfoDot's own steps first (worked out from the page itself), then the platform steps the person ticks.
     *
     * @return list<array{key: string, title: string, body: string, url: ?string, action: string, done: bool, manual: bool}>
     */
    public function steps(StarterKit $kit, BusinessPack $pack): array
    {
        $team = $kit->team;
        $ticked = (array) $kit->ticked;

        if ($team === null) {
            return [];
        }

        $profile = $team->profile;
        $priced = BusinessService::where('team_id', $team->getKey())->whereNotNull('price_note')->where('price_note', '<>', '')->exists();
        $steps = [
            ['key' => 'page', 'title' => 'Your business page is set up', 'body' => 'It says what you offer. It is private until you choose who can see it.', 'url' => route('business.edit', $team), 'action' => 'Open the page', 'done' => true, 'manual' => false],
            ['key' => 'price', 'title' => 'Set your price', 'body' => 'Add a starting price to "'.$pack->title.'". The pack\'s example prices are a guide.', 'url' => route('business.edit', $team), 'action' => 'Add a price', 'done' => $priced, 'manual' => false],
            ['key' => 'public', 'title' => 'Let people find you', 'body' => 'Choose who can see your page. Public pages are listed in the business directory and can receive enquiries.', 'url' => route('business.edit', $team), 'action' => 'Choose who sees it', 'done' => $profile !== null && $profile->visibility !== TeamProfile::PRIVATE, 'manual' => false],
        ];

        if ($this->features->available('bookings')) {
            $steps[] = ['key' => 'bookings', 'title' => 'Take bookings', 'body' => 'Publish times when customers can book you, such as a first consultation.', 'url' => route('business.booking.types', $team), 'action' => 'Set up bookings',
                'done' => $team->appointmentTypes()->exists(), 'manual' => false];
        }

        foreach ($this->platformSteps($pack) as $key => [$platform, $title, $body]) {
            $steps[] = ['key' => $key, 'title' => $title, 'body' => $body, 'url' => route('platform.launch', $platform), 'action' => 'Open '.config('ecosystem.platforms.'.$platform.'.name', 'Dot.'.ucfirst($platform)),
                'done' => in_array($key, $ticked, true), 'manual' => true];
        }

        return $steps;
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> the Dot platform steps of this kit */
    public function platformSteps(BusinessPack $pack): array
    {
        $all = [
            'invoice' => ['finance', 'Make your invoice', 'In Dot.Finance, create an invoice with your business name and bank details, so you can bill your first customer.'],
            'form' => ['forms', 'Make an enquiry form', 'In Dot.Forms, make a short form people fill in to ask for your service, and share its link.'],
            'design' => ['design', 'Make your first design', 'In Dot.Design, make a price list or post to show your offer.'],
        ];
        $tools = (array) $pack->tools;

        return array_filter($all, fn (array $step, string $key) => $key !== 'design' || in_array('design', $tools, true) || in_array('pulse', $tools, true), ARRAY_FILTER_USE_BOTH);
    }

    public function tick(StarterKit $kit, BusinessPack $pack, string $key, bool $done): void
    {
        if (! array_key_exists($key, $this->platformSteps($pack))) {
            return;
        }

        $ticked = array_values(array_diff((array) $kit->ticked, [$key]));

        if ($done) {
            $ticked[] = $key;
        }

        $kit->forceFill(['ticked' => $ticked])->save();
    }
}
