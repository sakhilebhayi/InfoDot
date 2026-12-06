<?php

namespace App\Listeners\Connect;

use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\User;
use App\Services\Connect\EventOutbox;
use App\Support\TeamRoles;
use Illuminate\Support\Facades\DB;
use Laravel\Jetstream\Events\TeamCreated;
use Laravel\Jetstream\Events\TeamDeleted;
use Laravel\Jetstream\Events\TeamMemberAdded;
use Laravel\Jetstream\Events\TeamMemberRemoved;
use Laravel\Jetstream\Events\TeamMemberUpdated;
use Laravel\Jetstream\Events\TeamUpdated;

/**
 * Turns what happens to people and companies in InfoDot into Connect events for the platforms (R-81): someone joins
 * or leaves a company, a role changes, a company is created, renamed, has its profile changed or is closed, a person
 * switches the business they are working in. Does nothing until CONNECT_ENABLED; the older membership webhook is
 * left exactly as it is and keeps running beside this until every platform reads these events instead.
 */
class RecordConnectEvents
{
    /** The business profile fields the platforms are given (PersonContextController); a change to any other field is not their business. */
    private const SHARED_PROFILE_FIELDS = [
        'trading_name', 'business_type', 'industry', 'registration_number', 'registration_country', 'vat_number', 'billing_country',
        'location', 'website', 'contact_email', 'contact_phone',
    ];

    public function __construct(private EventOutbox $outbox) {}

    public function memberAdded(TeamMemberAdded $event): void
    {
        $this->member(EventOutbox::MEMBER_ADDED, $event->team, $event->user, true);
    }

    public function memberUpdated(TeamMemberUpdated $event): void
    {
        $this->member(EventOutbox::MEMBER_ROLE_CHANGED, $event->team, $event->user, true);
    }

    public function memberRemoved(TeamMemberRemoved $event): void
    {
        $this->member(EventOutbox::MEMBER_REMOVED, $event->team, $event->user, false);
    }

    public function companyCreated(TeamCreated $event): void
    {
        $this->company(EventOutbox::COMPANY_CREATED, $event->team, ['name' => (string) $event->team->name]);
    }

    public function companyUpdated(TeamUpdated $event): void
    {
        $team = $event->team;

        if (! (bool) config('connect.enabled')) {
            return;
        }

        if ($team->wasChanged('name')) {
            $this->company(EventOutbox::COMPANY_UPDATED, $team, ['name' => (string) $team->name, 'changed' => ['name']]);
        }

        // A change of owner: nobody joins or leaves, two people change role. Read once the change is complete, because the former
        // owner's new role is written after the owner is.
        if ($team->wasChanged('user_id')) {
            $former = $team->getOriginal('user_id');

            DB::afterCommit(function () use ($team, $former) {
                $fresh = $team->fresh();

                if ($fresh === null) {
                    return;
                }

                foreach (array_filter([$fresh->owner, $former ? User::find($former) : null]) as $person) {
                    $this->member(EventOutbox::MEMBER_ROLE_CHANGED, $fresh, $person, true);
                }
            });
        }
    }

    public function companyClosed(TeamDeleted $event): void
    {
        $this->company(EventOutbox::COMPANY_CLOSED, $event->team, [], true);
    }

    /** The business profile is filled in once in InfoDot; platforms that show it are told when it changes. */
    public function profileSaved(TeamProfile $profile): void
    {
        if (! (bool) config('connect.enabled')) {
            return;
        }

        $changed = array_values(array_intersect(array_keys($profile->getChanges()), self::SHARED_PROFILE_FIELDS));

        if ($changed !== [] && $profile->team instanceof Team) {
            $this->company(EventOutbox::COMPANY_UPDATED, $profile->team, ['name' => (string) $profile->team->name, 'changed' => $changed]);
        }
    }

    /** The business a person is working in follows them to every platform. */
    public function personUpdated(User $person): void
    {
        if (! (bool) config('connect.enabled') || ! $person->wasChanged('current_team_id') || blank($person->uuid)) {
            return;
        }

        $now = $person->current_team_id ? Team::find($person->current_team_id) : null;
        $before = $person->getOriginal('current_team_id') ? Team::find($person->getOriginal('current_team_id')) : null;

        // Told to every subscribed platform: the one the person is looking at may belong to the business they just left.
        if ($this->outbox->record(EventOutbox::ACTIVE_BUSINESS_CHANGED, null, $person, [
            'active_company_uuid' => $now?->uuid,
            'previous_company_uuid' => $before?->uuid,
        ]) !== null) {
            $this->outbox->flushAfterResponse();
        }
    }

    private function member(string $type, mixed $team, mixed $person, bool $withRole): void
    {
        if (! (bool) config('connect.enabled') || ! $team instanceof Team || ! $person instanceof User) {
            return;
        }

        // Read from the membership row itself: the team handed over by the event can carry a list of members loaded before the change.
        $data = $withRole
            ? TeamRoles::payload($person->ownsTeam($team) ? TeamRoles::OWNER : $team->users()->whereKey($person->getKey())->value('team_user.role'))
            : [];

        if ($this->outbox->record($type, $team, $person, $data) !== null) {
            $this->outbox->flushAfterResponse();
        }
    }

    /** @param  array<string, mixed>  $data */
    private function company(string $type, mixed $team, array $data, bool $toAll = false): void
    {
        if ((bool) config('connect.enabled') && $team instanceof Team && $this->outbox->record($type, $team, null, $data, $toAll) !== null) {
            $this->outbox->flushAfterResponse();
        }
    }
}
