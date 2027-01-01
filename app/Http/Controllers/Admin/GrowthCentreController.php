<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\HomepageEventController;
use App\Models\DigestEdition;
use App\Models\GrowthTarget;
use App\Models\PilotBusiness;
use App\Models\ProcessTemplate;
use App\Models\ReferralEvent;
use App\Models\ReferralTier;
use App\Models\Team;
use App\Services\Growth\GrowthMetrics;
use App\Services\Growth\OnboardingFunnel;
use App\Services\Growth\OnboardingInsights;
use App\Services\Growth\PilotProgress;
use App\Services\Growth\WeeklyNumbers;
use App\Services\Journey\JourneyMailReport;
use App\Services\Journey\JourneyMailSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** R-59 Phase 1D: the Growth Centre. Platform administrators only; every figure is counted from real records. */
class GrowthCentreController extends Controller
{
    private const TABS = ['overview' => 'Overview', 'funnel' => 'Funnel', 'channels' => 'Channels', 'geography' => 'Geography', 'platforms' => 'Platforms', 'referrals' => 'Referrals', 'emails' => 'Journey emails', 'targets' => 'Targets', 'pilot' => 'Pilot', 'digest' => 'Digest'];

    public function show(Request $request, GrowthMetrics $metrics, OnboardingInsights $insights, string $tab = 'overview'): View
    {
        abort_unless(isset(self::TABS[$tab]), 404);

        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $from = isset($data['from']) ? Carbon::parse($data['from'])->startOfDay() : null;
        $to = isset($data['to']) ? Carbon::parse($data['to'])->endOfDay() : null;

        return view('admin.growth', [
            'tab' => $tab,
            'tabs' => self::TABS,
            'from' => $data['from'] ?? null,
            'to' => $data['to'] ?? null,
            'overview' => $tab === 'overview' ? $metrics->overview($from, $to) : null,
            'weekly' => $tab === 'overview' ? app(WeeklyNumbers::class)->report() : null,
            'unmeasured' => $metrics->unmeasured(),
            'funnel' => $tab === 'funnel' ? $metrics->funnel($from, $to) : null,
            'dropOffs' => $tab === 'funnel' ? app(OnboardingFunnel::class)->biggestDropOffs($metrics->funnel($from, $to)) : null,
            'capture' => $tab === 'funnel' ? $metrics->captureMethods($from, $to) : null,
            'sources' => $tab === 'funnel' ? $metrics->signupSources($from, $to) : null,
            'homepage' => $tab === 'funnel' ? HomepageEventController::totals($from, $to) : null,
            'homepages' => $tab === 'funnel' ? array_replace_recursive(HomepageEventController::byVersion($from, $to), app(OnboardingFunnel::class)->byHomepage($from, $to)) : null,
            'insights' => $tab === 'funnel' ? [
                'website' => $insights->websiteFields($from, $to),
                'time' => $insights->timeToFirstCompany($from, $to),
                'stopped' => $insights->stoppedAt($from, $to),
                'retention' => $insights->retention(),
            ] : null,
            'channels' => $tab === 'channels' ? $metrics->channels($from, $to) : null,
            'geography' => $tab === 'geography' ? $metrics->geography() : null,
            'platforms' => $tab === 'platforms' ? $metrics->platforms() : null,
            'referrals' => $tab === 'referrals' ? $metrics->referrals() : null,
            'journeyMail' => $tab === 'emails' ? JourneyMailReport::summary($from, $to) : null,
            'mailForms' => $tab === 'emails' ? $this->mailForms() : null,
            'targets' => $tab === 'targets' ? $metrics->targets() : null,
            'pilot' => $tab === 'pilot' ? app(PilotProgress::class)->rows() : null,
            'pilotTemplates' => $tab === 'pilot' ? ProcessTemplate::published()->orderBy('title')->pluck('title', 'slug') : null,
            'digest' => $tab === 'digest' ? DigestEdition::query()->orderByDesc('send_at')->limit(60)->get() : null,
            'digestThemes' => $tab === 'digest' ? (array) config('digest.themes') : null,
        ]);
    }

    /** Every journey email staff can change, with the values in force now. @return list<array{key: string, label: string, enabled: bool, steps: list<array{step: string, form: array<string, mixed>, hours: bool}>}> */
    private function mailForms(): array
    {
        $out = [];
        foreach ((array) config('journey_mail.sequences') as $key => $sequence) {
            $out[] = [
                'key' => $key, 'label' => (string) $sequence['label'], 'transactional' => (bool) $sequence['transactional'],
                'enabled' => JourneyMailSettings::sequenceEnabled($key),
                'steps' => collect((array) $sequence['steps'])->map(fn ($copy, $step) => ['step' => (string) $step, 'form' => JourneyMailSettings::form($key, (string) $step, $copy), 'hours' => isset($copy['after_hours'])])->values()->all(),
            ];
        }

        return $out;
    }

    /** Saves staff changes to the journey emails: on or off, how long after the trigger, and the words. Plain text only, and no links (the button carries the one link). */
    public function updateEmails(Request $request): RedirectResponse
    {
        $request->validate([
            'sequences' => ['nullable', 'array'],
            'steps' => ['nullable', 'array'],
            'steps.*.*.after_hours' => ['nullable', 'integer', 'min:1', 'max:2160'],
            'steps.*.*.subject' => ['nullable', 'string', 'max:120', 'not_regex:/https?:|www\./i'],
            'steps.*.*.heading' => ['nullable', 'string', 'max:120', 'not_regex:/https?:|www\./i'],
            'steps.*.*.body' => ['nullable', 'string', 'max:2000', 'not_regex:/https?:|www\./i'],
        ], [
            'steps.*.*.subject.not_regex' => 'Leave links out of the subject. The button carries the link.',
            'steps.*.*.heading.not_regex' => 'Leave links out of the heading. The button carries the link.',
            'steps.*.*.body.not_regex' => 'Leave links out of the text. The button carries the link.',
        ]);

        foreach ((array) config('journey_mail.sequences') as $key => $sequence) {
            DB::table('journey_mail_settings')->updateOrInsert(['sequence' => $key, 'step' => '*'], ['enabled' => (bool) $request->input("sequences.$key.enabled"), 'updated_by' => $request->user()->id, 'updated_at' => now(), 'created_at' => now()]);

            foreach (array_keys((array) $sequence['steps']) as $step) {
                $in = (array) $request->input("steps.$key.$step", []);
                $copy = $sequence['steps'][$step];
                // A browser sends line breaks as CR LF; without this, text nobody touched would be kept as staff's own words.
                $clean = function (?string $v, mixed $built): ?string {
                    $v = str_replace("\r\n", "\n", trim(strip_tags((string) $v)));

                    return $v !== '' && $v !== trim((string) $built) ? $v : null;
                };

                DB::table('journey_mail_settings')->updateOrInsert(['sequence' => $key, 'step' => $step], [
                    'enabled' => (bool) ($in['enabled'] ?? false),
                    'after_hours' => isset($copy['after_hours']) && filled($in['after_hours'] ?? null) && (int) $in['after_hours'] !== (int) $copy['after_hours'] ? (int) $in['after_hours'] : null,
                    'subject' => $clean($in['subject'] ?? null, $copy['subject'] ?? ''),
                    'heading' => $clean($in['heading'] ?? null, $copy['heading'] ?? ''),
                    'body' => $clean($in['body'] ?? null, implode("\n\n", (array) ($copy['lines'] ?? []))),
                    'updated_by' => $request->user()->id, 'updated_at' => now(), 'created_at' => now(),
                ]);
            }
        }

        JourneyMailSettings::flush();

        return redirect()->route('admin.growth', ['tab' => 'emails'])->with('status', 'Journey email settings saved.');
    }

    /** Adds a business to the pilot by its owner code (for example PURA), with the process chosen for it or the one its stage suggests. */
    public function addPilot(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:12'],
            'template' => ['nullable', 'string', 'exists:process_templates,slug'],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['template.exists' => 'Choose a process from the list.']);

        $team = Team::query()->where('personal_team', false)->where('code', strtoupper(trim($data['code'])))->first();
        if ($team === null) {
            return back()->withInput()->withErrors(['code' => 'No business has the code '.strtoupper(trim($data['code'])).'. The code is on the business page, beside its name.']);
        }
        if (PilotBusiness::query()->where('team_id', $team->id)->exists()) {
            return back()->withInput()->withErrors(['code' => $team->name.' is already in the pilot.']);
        }

        PilotBusiness::query()->create(['team_id' => $team->id, 'template_slug' => $data['template'] ?? null, 'note' => $data['note'] ?? null, 'added_by' => $request->user()->id]);

        return redirect()->route('admin.growth', ['tab' => 'pilot'])->with('status', $team->name.' is in the pilot.');
    }

    public function removePilot(PilotBusiness $pilot): RedirectResponse
    {
        $name = $pilot->team?->name;
        $pilot->delete();

        return redirect()->route('admin.growth', ['tab' => 'pilot'])->with('status', ($name ?? 'The business').' is no longer in the pilot. Its own processes are unchanged.');
    }

    public function updateTargets(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'targets' => ['required', 'array'],
            'targets.*.value' => ['nullable', 'integer', 'min:1', 'max:1000000000'],
            // A day picked in the date box; a typed phrase such as "next friday" is not a target date.
            'targets.*.date' => ['nullable', 'date_format:Y-m-d', 'before:'.now()->addYears(10)->toDateString()],
        ], [
            'targets.*.date.date_format' => 'Choose the target date from the calendar.',
            'targets.*.date.before' => 'Choose a target date within the next ten years.',
        ]);

        foreach (GrowthTarget::METRICS as $metric => $label) {
            $row = $data['targets'][$metric] ?? [];
            if (empty($row['value'])) {
                GrowthTarget::where('metric', $metric)->delete();

                continue;
            }
            GrowthTarget::updateOrCreate(['metric' => $metric], ['value' => (int) $row['value'], 'target_date' => $row['date'] ?? null, 'set_by' => $request->user()->id]);
        }

        return redirect()->route('admin.growth', ['tab' => 'targets'])->with('status', 'Targets saved. They are plans, not results.');
    }

    public function updateTiers(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tiers' => ['required', 'array'],
            'tiers.*.points' => ['required', 'integer', 'min:1', 'max:1000000'],
            'tiers.*.active' => ['nullable', 'boolean'],
        ]);

        foreach (ReferralTier::all() as $tier) {
            $row = $data['tiers'][$tier->id] ?? null;
            if ($row === null) {
                continue;
            }
            $tier->forceFill(['points' => (int) $row['points'], 'active' => (bool) ($row['active'] ?? false)])->save();
            ReferralEvent::create(['type' => 'tier_changed', 'reason' => $tier->referrals_required.' referrals: '.$tier->points.' points, '.($tier->active ? 'on' : 'off'), 'actor_id' => $request->user()->id]);
        }

        // Rewards already earned keep the amount they were created with; a changed table affects rewards created from now on.
        return redirect()->route('admin.growth', ['tab' => 'referrals'])->with('status', 'Reward tiers saved. Rewards already earned keep their amount.');
    }
}
