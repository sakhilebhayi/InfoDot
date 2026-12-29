<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\BusinessCategory;
use App\Models\BusinessCollection;
use App\Models\BusinessFeature;
use App\Models\BusinessProfileEvent;
use App\Models\CaptureRecord;
use App\Models\Questions;
use App\Models\Solutions;
use App\Models\Team;
use App\Models\TeamProfile;
use App\Models\User;
use App\Rules\DeliverableEmailDomain;
use App\Services\Attachments\TeamMediaService;
use App\Services\Booking\BookingFeature;
use App\Services\Booking\Bookings;
use App\Services\Directory\BusinessDirectory;
use App\Services\Directory\FeaturedPlacement;
use App\Services\Enquiries\AppointmentRequests;
use App\Services\Growth\OnboardingEvents;
use App\Services\Insights\BusinessInsights;
use App\Support\Capture\Capture;
use App\Support\Capture\Country;
use App\Support\Industry;
use App\Support\Processes\Rhythm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * A company's public identity inside InfoDot (R-29 Part A): the business page every signed-in
 * person may read, and the editing surfaces its owner and administrators use to shape it.
 * The verification badge and trust card show only what InfoDot actually verified (Phase 2).
 */
class BusinessProfileController extends Controller
{
    private const MAX_CATEGORIES = 3;

    /** The public business page. Personal workspaces have none. */
    public function show(Request $request, Team $team, BusinessDirectory $directory, BusinessInsights $insights)
    {
        $user = $request->user();

        // Private and members-only businesses answer 404 to those who may not see them, so a
        // hidden business cannot be discovered by guessing its address (R-33 §11).
        abort_unless($team->isVisibleTo($user), 404);
        $team->loadMissing(['standing', 'categories', 'services', 'projects', 'locations']);

        // "Preview as a visitor" (R-33 §6): the business's managers see the page exactly as
        // someone outside the business would — no member-only activity, no edit controls.
        $canEdit = Gate::allows('updateProfile', $team);
        $preview = $canEdit && $request->query('as') === 'visitor';
        $isMember = ! $preview && $user !== null && $user->belongsToTeam($team);

        // One view per visitor per day, never the business's own people, reviewers or previews (R-33 §9).
        if (! $preview && $insights->counts($team, $user, $request->userAgent())) {
            $insights->bump($team, 'view', true);
        }

        // Outsiders see the company's public contributions only; members see the company's own.
        $questions = Questions::query()
            ->where('team_id', $team->id)
            ->when(! $isMember, fn ($q) => $q->where('visibility', 'public'))
            ->latest()->limit(5)->get();

        $solutions = Solutions::query()
            ->where('team_id', $team->id)
            ->when(! $isMember, fn ($q) => $q->where('visibility', 'public'))
            ->latest()->limit(5)->get();

        return view('business.show', [
            'team' => $team,
            'profile' => $team->profile,
            // Only pictures whose file is still on the disk: a missing one falls back to the initial, or is left out.
            'logo' => Attachment::shown($team->currentMedia('logo')),
            'cover' => Attachment::shown($team->currentMedia('cover')),
            'gallery' => $team->gallery()->filter->onDisk()->values(),
            'questions' => $questions,
            'solutions' => $solutions,
            'isMember' => $isMember,
            'canEdit' => $canEdit && ! $preview,
            // R-63: a manager sees the way into the booking settings, but only while the `bookings` feature is open.
            'canManageBookings' => ! $preview && Gate::allows('manageBookings', $team) && app(BookingFeature::class)->available(),
            // R-63: a member who is a provider (and not a manager) gets the way into their own hours only.
            'ownScheduleUrl' => $this->ownScheduleUrl($team, $user, $preview),
            // R-63 phase 3: the public "Book an appointment" button, only when a customer could really book here.
            'bookable' => $this->bookable($team),
            // R-66 phase 3: with no published calendar, people outside the business can still ask for an appointment.
            'requestable' => app(AppointmentRequests::class)->offered($team),
            'preview' => $preview,
            'announcements' => $team->announcements()->showing()->limit(5)->get(),
            'offeringPictures' => $team->mediaByRef('offering')->map(fn ($pictures) => $pictures->filter->onDisk()->values()),
            'projectPictures' => $team->mediaByRef('project')->map(fn ($pictures) => $pictures->filter->onDisk()->values()),
            'brochures' => $team->media()->where('role', TeamMediaService::BROCHURE)->whereNull('superseded_at')->orderBy('id')->get()->filter->onDisk()->values(),
            'similar' => $directory->similar($team, $preview ? null : $user),
            'collections' => $user && ! $isMember ? BusinessCollection::where('user_id', $user->id)->orderBy('name')->get() : collect(),
            'savedIn' => $user ? BusinessCollection::where('user_id', $user->id)->whereHas('items', fn ($q) => $q->where('team_id', $team->id))->pluck('name') : collect(),
        ]);
    }

    private function bookable(Team $team): bool
    {
        return app(BookingFeature::class)->available()
            && app(Bookings::class)->whyNot(null, $team) === null
            && $team->appointmentTypes()->active()->exists();
    }

    private function ownScheduleUrl(Team $team, ?User $user, bool $preview): ?string
    {
        if ($preview || $user === null || ! $user->belongsToTeam($team) || Gate::allows('manageBookings', $team) || ! app(BookingFeature::class)->available()) {
            return null;
        }

        $provider = $team->bookingProviders()->where('user_id', $user->getKey())->first();

        return $provider === null ? null : route('business.booking.providers.hours', [$team, $provider]);
    }

    public function edit(Request $request, Team $team)
    {
        Gate::authorize('updateProfile', $team);

        return view('business.edit', [
            'team' => $team,
            'profile' => $team->profileOrNew(),
            'logo' => Attachment::shown($team->currentMedia('logo')),
            'cover' => Attachment::shown($team->currentMedia('cover')),
            'gallery' => $team->gallery()->filter->onDisk()->values(),
            'categories' => BusinessCategory::where('active', true)->orderBy('sort')->get(),
            'industries' => array_values(Industry::options()),
            'chosen' => $team->categories()->pluck('business_categories.id')->all(),
            'services' => $team->services()->get(),
            'projects' => $team->projects()->get(),
            'locations' => $team->locations()->get(),
            'announcements' => $team->announcements()->limit(20)->get(),
            'offeringPictures' => $team->mediaByRef('offering')->map(fn ($pictures) => $pictures->filter->onDisk()->values()),
            'projectPictures' => $team->mediaByRef('project')->map(fn ($pictures) => $pictures->filter->onDisk()->values()),
            'brochures' => $team->media()->where('role', TeamMediaService::BROCHURE)->whereNull('superseded_at')->orderBy('id')->get()->filter->onDisk()->values(),
            'events' => $team->profileEvents()->with('user:id,name')->limit(15)->get(),
            'featureUnmet' => app(FeaturedPlacement::class)->unmet($team),
            'feature' => app(FeaturedPlacement::class)->current($team),
            'lastFeature' => BusinessFeature::where('team_id', $team->id)->latest('id')->first(),
        ]);
    }

    /** Who can find the business, what kind of business it is, and where the directory files it (R-33 §2, §11). */
    public function updateDirectory(Request $request, Team $team)
    {
        Gate::authorize('updateProfile', $team);

        $data = $request->validate([
            'visibility' => ['required', Rule::in(array_keys(TeamProfile::VISIBILITY))],
            'description' => ['nullable', 'string', 'max:2000'],
            'business_type' => ['nullable', Rule::in(array_keys(TeamProfile::BUSINESS_TYPES))],
            'categories' => ['nullable', 'array', 'max:'.self::MAX_CATEGORIES],
            'categories.*' => ['integer', Rule::exists('business_categories', 'id')->where('active', true)],
            'accepts_enquiries' => ['nullable', 'boolean'],
        ], ['categories.max' => 'Choose up to '.self::MAX_CATEGORIES.' categories: the ones a customer would look under first.']);

        $profile = $team->profileOrNew();
        $before = $profile->visibility;
        $profile->fill(['visibility' => $data['visibility'], 'business_type' => $data['business_type'] ?? null]);
        // What the business does is saved with who can see it: the two together decide whether it is listed.
        if ($request->has('description')) {
            $profile->description = $data['description'] ?? null;
        }
        if ($request->has('accepts_enquiries')) {
            $profile->accepts_enquiries = (bool) $data['accepts_enquiries'];
        }
        $profile->save();
        $team->categories()->sync($data['categories'] ?? []);
        BusinessProfileEvent::record($team, $request->user(), 'listing_changed', $before !== $data['visibility'] ? $before.' → '.$data['visibility'] : 'type and categories');

        $events = app(OnboardingEvents::class);
        if (filled($profile->description)) {
            $events->record($request->user(), 'profile_established', $team);
        }
        if (! empty($data['categories'])) {
            $events->record($request->user(), 'category_selected', $team);
        }

        return redirect()->route('business.edit', $team)->withFragment('directory')->with('status', $team->fresh()->listingMessage());
    }

    public function update(Request $request, Team $team)
    {
        Gate::authorize('updateProfile', $team);

        // A website or a social profile is read into its standard form first, so a username or a bare domain is accepted.
        $links = Capture::profileLinks();
        $onRecord = $team->profile;
        $phoneCountry = Country::code($request->input('registration_country')) ?? $onRecord?->phoneCountry() ?? Country::HOME;
        // A VAT number follows the registration country's shape. The registration number is only tidied (a South African
        // company number written the standard way): the profile does not say whether the business is a company, a trust or a partnership.
        $numbersCountry = Country::code($request->input('registration_country'));
        $vat = $numbersCountry === null ? 'vat' : "vat:$numbersCountry";
        $captured = Capture::read($request, ['website' => 'web', 'contact_phone' => "phone:$phoneCountry", 'registration_country' => 'country', 'billing_country' => 'country', 'registration_number' => 'registration', 'vat_number' => $vat] + $links['fields']);

        $data = $request->validate($this->profileRules($request, $team, $phoneCountry, $vat, $links['rules']));

        // Only the link slots the form offers are stored, and empty ones fall away.
        $data['links'] = array_filter(array_intersect_key($data['links'] ?? [], array_flip(TeamProfile::LINK_KEYS)));

        // Which contact details show is the business's choice (R-33 §5B); the form sends every field.
        $public = array_map(fn ($key) => (bool) ($data['public_contact'][$key] ?? false), array_combine(array_keys(TeamProfile::CONTACT_FIELDS), array_keys(TeamProfile::CONTACT_FIELDS)));
        unset($data['public_contact']);

        // The description lives in the listing form now; a save here that does not send it must not blank it.
        if (! $request->has('description')) {
            unset($data['description']);
        }

        $profile = $team->profileOrNew();
        $contactChanged = $request->has('public_contact') && $public !== array_map(fn ($k) => $profile->shows($k), array_combine(array_keys($public), array_keys($public)));
        $profile->fill($data);
        if ($request->has('public_contact')) {
            $profile->public_contact = $public;
        }
        $profile->save();
        CaptureRecord::keep('business.profile', $team, $request->user(), $captured);

        BusinessProfileEvent::record($team, $request->user(), 'profile_saved');
        if ($contactChanged) {
            BusinessProfileEvent::record($team, $request->user(), 'contact_changed', collect($public)->filter()->keys()->implode(', ') ?: 'none public');
        }

        return redirect()->route('business.edit', $team)
            ->with('status', 'The business profile was saved.');
    }

    /**
     * The rules for a profile save. A value already on record stays valid even when the lists have moved on (an
     * industry, category or free-text size from before), and a changed contact email must reach a real mail domain.
     *
     * @param  array<string, mixed>  $linkRules
     * @return array<string, mixed>
     */
    private function profileRules(Request $request, Team $team, string $phoneCountry, string $vat, array $linkRules): array
    {
        $onRecord = $team->profile;

        return [
            'trading_name' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'industry' => ['nullable', 'string', 'max:80', Rule::in([...array_values(Industry::options()), ...array_filter([$onRecord?->industry])])],
            'category' => ['nullable', 'string', 'max:80', Rule::in([...BusinessCategory::where('active', true)->pluck('name')->all(), ...array_filter([$onRecord?->category])])],
            'products_services' => ['nullable', 'string', 'max:2000'],
            'location' => ['nullable', 'string', 'max:160'],
            'regions' => ['nullable', 'string', 'max:160'],
            'website' => Capture::website(),
            'contact_email' => array_filter(['bail', 'nullable', $request->input('contact_email') !== $team->profile?->contact_email ? new DeliverableEmailDomain : null, 'email', 'max:255']),
            'contact_phone' => Capture::phone($phoneCountry, $onRecord?->contact_phone),
            'registration_number' => Capture::rule('registration', 60, $onRecord?->registration_number),
            'registration_country' => Capture::country($onRecord?->registration_country),
            'billing_country' => Capture::country($onRecord?->billing_country),
            'vat_number' => Capture::rule($vat, 30, $onRecord?->vat_number),
            'established_on' => ['nullable', 'date', 'before_or_equal:'.Rhythm::today()->toDateString()],
            // An older free-text size may be kept as it is; any change is to one of the bands.
            'size' => ['nullable', 'string', 'max:40', Rule::in(array_filter([...TeamProfile::SIZE_BANDS, $team->profile?->size]))],
            'links' => ['nullable', 'array'],
            ...$linkRules,
            'industries_served' => ['nullable', 'string', 'max:300'],
            'public_contact' => ['nullable', 'array'],
            'public_contact.*' => ['boolean'],
        ];
    }

    public function storeMedia(Request $request, Team $team, TeamMediaService $media)
    {
        Gate::authorize('updateProfile', $team);

        $data = $request->validate([
            'role' => ['required', 'in:logo,cover,gallery'],
            'file' => ['required', 'file'],
            'caption' => ['nullable', 'string', 'max:500'],
            'crop' => ['nullable', 'array'],
            'crop.x' => ['required_with:crop', 'numeric', 'min:0', 'max:1'],
            'crop.y' => ['required_with:crop', 'numeric', 'min:0', 'max:1'],
            'crop.w' => ['required_with:crop', 'numeric', 'gt:0', 'max:1'],
            'crop.h' => ['required_with:crop', 'numeric', 'gt:0', 'max:1'],
        ]);

        $media->put(
            $request->user(),
            $team,
            $data['role'],
            $request->file('file'),
            $data['crop'] ?? null,
            $data['caption'] ?? null,
        );
        BusinessProfileEvent::record($team, $request->user(), 'media_added', $data['role']);

        return redirect()->route('business.edit', $team)->with('status', match ($data['role']) {
            'logo' => 'The logo is on the profile. The one it replaced stays on the record.',
            'cover' => 'The cover photograph is on the profile. The one it replaced stays on the record.',
            default => 'Added to the gallery.',
        });
    }

    public function removeMedia(Request $request, Team $team, Attachment $attachment, TeamMediaService $media)
    {
        Gate::authorize('updateProfile', $team);

        $media->remove($team, $attachment);
        BusinessProfileEvent::record($team, $request->user(), 'media_removed', $attachment->role);

        return redirect()->route('business.edit', $team)
            ->with('status', 'Taken off the profile. The image stays on the record.');
    }
}
