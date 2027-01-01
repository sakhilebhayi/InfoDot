<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Jetstream\HasProfilePhoto;
use Laravel\Jetstream\HasTeams;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Scout\Searchable;

/**
 * A person with an InfoDot account: their companies, sign-in, two-factor, roles on InfoDot itself (moderator, platform
 * administrator), suspension, and the uuid every Dot platform knows them by.
 */
class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens;
    use HasFactory;
    use HasProfilePhoto;
    use HasTeams;
    use Notifiable;
    use Searchable;
    use TwoFactorAuthenticatable;

    protected $fillable = [
        'name', 'email', 'password',
    ];

    protected $hidden = [
        'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at',
        'suspended_reason',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'suspended_at' => 'datetime',
        'getting_started_dismissed_at' => 'datetime',
        'platform_opened_at' => 'datetime',
        'last_active_at' => 'datetime',
        'journey_emails_off_at' => 'datetime',
        'digest_opted_in_at' => 'datetime',
        'digest_asked_at' => 'datetime',
        'digest_email' => 'boolean',
        'digest_in_app' => 'boolean',
        'points_expiry_emails' => 'boolean',
        'achievements_public' => 'boolean',
        'badges_visible' => 'boolean',
        'notices_in_app' => 'boolean',
        'notices_digest_sent_at' => 'datetime',
        'reputation_opt_out' => 'boolean',
        'topic_suggestions' => 'boolean',
        'share_expertise' => 'boolean',
    ];

    /** The summary emails a person can choose between. 'off' is the default: nobody is sent one unless they opt in. */
    public const POINTS_DIGEST_CHOICES = ['off', 'week', 'month'];

    /**
     * TNTSearch reads the primary key out of this array; without 'id' every save of the
     * model throws "Undefined array key id" (it broke registration on 2026-10-17).
     */
    protected static function booted(): void
    {
        static::creating(fn (self $user) => $user->uuid ??= (string) Str::uuid());
    }

    /** Whether the person wants an email before some of their Dot Points lapse. On unless they turned it off. */
    public function wantsPointsExpiryEmails(): bool
    {
        return $this->points_expiry_emails ?? true;
    }

    /** 'week' or 'month' when the person chose a Dot Points summary email; null (the default) when they did not. */
    public function pointsDigestPeriod(): ?string
    {
        return in_array($this->points_digest, ['week', 'month'], true) ? $this->points_digest : null;
    }

    /** Whether Dot.Memory may remember the topics this person helps with. Off until they switch it on. */
    public function sharesExpertise(): bool
    {
        return (bool) $this->share_expertise;
    }

    /** Whether the person asked to see "questions you might be able to answer" on their points page. Off until they switch it on. */
    public function wantsTopicSuggestions(): bool
    {
        return (bool) $this->topic_suggestions;
    }

    /**
     * Whether an administrator has switched this account off. A suspended person cannot sign in here or on any Dot
     * platform until the account is restored (see App\Services\Accounts\AccountSuspension).
     */
    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /**
     * The password reset email goes out after the answer has been sent (the host has no queue worker), so "forgot password" takes
     * as long for an address with an account as for one without, and says the same when the mail server is down. When the email
     * cannot be sent, the link that was never delivered is not kept, so the person can ask again without waiting.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $sent = false;

        // terminating(), not defer(): the HTTP kernel here does not run deferred callbacks, so a deferred email would never go.
        app()->terminating(function () use ($token, &$sent): void {
            if ($sent) {
                return; // the callback stays registered when one process answers more than one request
            }

            $sent = true;

            try {
                parent::sendPasswordResetNotification($token);
            } catch (\Throwable $e) {
                // The class only: the message can hold the address.
                Log::error('account.password_reset_mail_failed', [
                    'category' => 'mail',
                    'user_id' => $this->getAuthIdentifier(),
                    'exception' => $e::class,
                ]);

                Password::broker()->deleteToken($this);
            }
        });
    }

    /**
     * Moderators accept answers on others' questions, verify solutions and handle reports. Granted by an administrator.
     * R-72 (S-02): the powers only work while the person signs in with two-factor; the role alone is hasModeratorRole().
     */
    public function isModerator(): bool
    {
        return $this->hasModeratorRole() && $this->hasSecuredSignIn();
    }

    /** The moderator role as granted, whether or not two-factor is on yet: for granting, listing and asking them to turn it on. */
    public function hasModeratorRole(): bool
    {
        return (bool) $this->is_moderator;
    }

    /** Two-factor sign-in is on and confirmed (Fortify's own test: a secret and a confirmed code). Privileged roles need it. */
    public function hasSecuredSignIn(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /** The official InfoDot account that platform-curated library entries are published under (R-14). */
    /**
     * Whether this person administers the platform catalogue, prices and complimentary access (R-50). Separate from
     * moderation on purpose, and only ever set by `platform-admin:grant` on the host.
     */
    public function isPlatformAdmin(): bool
    {
        return $this->hasPlatformAdminRole() && $this->hasSecuredSignIn();
    }

    /** The platform administrator role as granted, whether or not two-factor is on yet (R-72). */
    public function hasPlatformAdminRole(): bool
    {
        return (bool) $this->is_platform_admin;
    }

    public function isOfficialAccount(): bool
    {
        $email = (string) config('knowledge.official.email');

        return $email !== '' && strcasecmp((string) $this->email, $email) === 0;
    }

    /** The id of the official account, for counts that are about members only. */
    public static function officialAccountId(): ?int
    {
        $id = self::query()->where('email', (string) config('knowledge.official.email'))->value('id');

        return $id === null ? null : (int) $id;
    }

    public function toSearchableArray(): array
    {
        return [
            'id' => $this->getKey(),
            'name' => $this->name,
            'email' => $this->email,
        ];
    }

    /**
     * The fallback avatar for a person with no profile photo: their initial, drawn inline. The old Gravatar URL put a hash of the
     * person's email address into every page that showed them (anyone could confirm an address by hashing a guess), and sent each
     * viewer's address and referer to a third party. Nothing leaves the page now.
     */
    public function avatar(): string
    {
        $initial = mb_strtoupper(mb_substr(trim($this->name) ?: '?', 0, 1));
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="32" fill="#31394d"/>'
            .'<text x="32" y="42" text-anchor="middle" font-family="sans-serif" font-size="28" fill="#dae2fd">'.e($initial).'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** The first letter of the person's name: what stands in for a picture wherever a person is shown. */
    public function initial(): string
    {
        return mb_strtoupper(mb_substr(trim((string) $this->name) ?: '?', 0, 1));
    }

    /**
     * The address of the person's profile picture, or null when there is none to show: no picture was saved, or the
     * saved file is no longer on the disk (a restore without the storage folder leaves the row behind). Callers
     * show the initial instead, so a page never carries a picture that cannot load.
     */
    public function photoUrl(): ?string
    {
        $path = $this->profile_photo_path;
        if (! $path) {
            return null;
        }
        // Asked once per request however many times the person appears on the page.
        $key = 'photo-present:'.$path;
        if (! request()->attributes->has($key)) {
            request()->attributes->set($key, Storage::disk($this->profilePhotoDisk())->exists($path));
        }

        return request()->attributes->get($key) ? (string) $this->getAttribute('profile_photo_url') : null;
    }

    /**
     * Whether the viewer may open this person's profile page: their own, or a person they share a company with.
     * The page answers 404 for anyone else, so a name is a link only where this is true.
     */
    public function profileOpenTo(?self $viewer): bool
    {
        if (! $viewer) {
            return false;
        }
        if ($viewer->id === $this->id) {
            return true;
        }
        // Asked once per request: the same author is often named several times on one page.
        $key = 'profile-open:'.$viewer->id.':'.$this->id;
        if (! request()->attributes->has($key)) {
            request()->attributes->set($key, $this->allTeams()->pluck('id')->intersect($viewer->allTeams()->pluck('id'))->isNotEmpty());
        }

        return (bool) request()->attributes->get($key);
    }

    public function likes()
    {
        return $this->hasMany(Like::class);
    }

    public function questions()
    {
        return $this->hasMany(Questions::class);
    }

    public function solutions()
    {
        return $this->hasMany(Solutions::class);
    }

    public function achievements()
    {
        return $this->hasMany(UserAchievement::class);
    }

    /** Whether the person switched the knowledge score off for themselves. Nothing is computed or kept for them while it is. */
    public function optedOutOfReputation(): bool
    {
        return (bool) ($this->reputation_opt_out ?? false);
    }

    /** Whether the person wants in-app notices about their own work. On unless they switched it off. */
    public function wantsInAppNotices(): bool
    {
        return (bool) ($this->notices_in_app ?? true);
    }

    /** Whether the person's specialist badges are shown (beside their answers and on their profile). On unless they hid them. */
    public function showsBadges(): bool
    {
        return (bool) ($this->badges_visible ?? true);
    }

    /** Whether the person lets others see their achievements and public contributions. Off unless they chose it. */
    public function sharesAchievements(): bool
    {
        return (bool) $this->achievements_public;
    }

    public function associates()
    {
        return $this->hasMany(Associates::class);
    }
}
