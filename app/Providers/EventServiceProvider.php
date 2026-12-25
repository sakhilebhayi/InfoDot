<?php

namespace App\Providers;

use App\Listeners\Connect\RecordConnectEvents;
use App\Listeners\DeactivateBookingProvider;
use App\Listeners\LeaveDepartments;
use App\Listeners\RecordSeatReleased;
use App\Listeners\SendMembershipChange;
use App\Listeners\SendVerificationEmailSafely;
use App\Listeners\Sso\PropagateCentralLogout;
use App\Listeners\Sso\RecordPlatformSession;
use App\Listeners\SyncCompanyToFinance;
use App\Models\TeamProfile;
use App\Models\User;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Event;
use Laravel\Jetstream\Events\TeamCreated;
use Laravel\Jetstream\Events\TeamDeleted;
use Laravel\Jetstream\Events\TeamMemberAdded;
use Laravel\Jetstream\Events\TeamMemberRemoved;
use Laravel\Jetstream\Events\TeamMemberUpdated;
use Laravel\Jetstream\Events\TeamUpdated;
use Laravel\Passport\Events\AccessTokenCreated;

/**
 * Wires events to their listeners: verification email, membership and company changes sent to the platforms and Dot.Finance, Connect events, and the single sign-on session and sign-out listeners.
 */
class EventServiceProvider extends ServiceProvider
{
    /**
     * The event listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Registered::class => [
            SendVerificationEmailSafely::class,
        ],
        // Platforms that copy a company's membership are told at once (see MembershipWebhook).
        TeamMemberRemoved::class => [[SendMembershipChange::class, 'handleRemoved'], RecordSeatReleased::class, DeactivateBookingProvider::class, LeaveDepartments::class, [RecordConnectEvents::class, 'memberRemoved']],
        TeamMemberUpdated::class => [[SendMembershipChange::class, 'handleUpdated'], [RecordConnectEvents::class, 'memberUpdated']],
        // R-81 Dot Connect: the same changes, and the ones the webhook never carried, as events for every platform (off until CONNECT_ENABLED).
        TeamMemberAdded::class => [[RecordConnectEvents::class, 'memberAdded']],
        TeamUpdated::class => [[SyncCompanyToFinance::class, 'updated'], [RecordConnectEvents::class, 'companyUpdated']],
        TeamDeleted::class => [[SendMembershipChange::class, 'handleDeleted'], [SyncCompanyToFinance::class, 'deleted'], [RecordConnectEvents::class, 'companyClosed']],
        TeamCreated::class => [[SyncCompanyToFinance::class, 'created'], [RecordConnectEvents::class, 'companyCreated']],
        // R-20: ecosystem single sign-on — session registry and central-logout propagation.
        AccessTokenCreated::class => [RecordPlatformSession::class],
        Logout::class => [[PropagateCentralLogout::class, 'handleLogout']],
        PasswordReset::class => [[PropagateCentralLogout::class, 'handlePasswordReset']],
    ];

    /**
     * Register any events for your application.
     *
     * @return void
     */
    public function boot()
    {
        // R-81 Dot Connect: a changed business profile and a switched business are model changes, not Jetstream events.
        TeamProfile::saved(fn (TeamProfile $profile) => app(RecordConnectEvents::class)->profileSaved($profile));
        User::updated(fn (User $person) => app(RecordConnectEvents::class)->personUpdated($person));
    }

    /**
     * The framework adds its own verification-mail listener whenever its class is not in $listen. That listener lets
     * a mail failure fail the sign-up request, and would send a second copy beside SendVerificationEmailSafely.
     */
    protected function configureEmailVerification()
    {
        //
    }
}
