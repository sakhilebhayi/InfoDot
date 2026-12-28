<?php

namespace Tests\Feature\Processes;

use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\JourneyDeskFeature;
use App\Services\Processes\ProcessService;
use App\Support\EcosystemHandoff;
use App\Support\Processes\CustomerMethods;
use App\Support\Processes\PlatformActions;
use App\Support\Processes\ProcessShape;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Platforms\PlatformTestCase;
use Tests\Support\ActivatesPlatforms;

/**
 * Business journey, Phase C3: a step names one page from the platform action register. The name travels from the template to the
 * company's copy and into its runs; the step links to the page through the launch page for the company, or to the catalogue when the
 * company does not hold the platform. Behind the journey desk switch; opening the link never ticks the step.
 */
class PlatformActionsTest extends PlatformTestCase
{
    use ActivatesPlatforms;

    private Team $team;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        $this->team = $this->company();
        $this->owner = $this->team->owner;

        foreach ([...(array) glob(database_path('processes/templates_*.php')), ...(array) glob(database_path(CustomerMethods::FILES))] as $file) {
            TemplateDrafts::load((string) $file);
        }
    }

    private function openDesk(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_desk')->update(['state' => 'available']);
        app()->forgetInstance(JourneyDeskFeature::class);
    }

    /** A published template whose first step opens a new spreadsheet, and a run of the company's copy of it. One the business should have, so the desk is at its level. */
    private function runWithAction(string $action = 'sheet.new_spreadsheet'): ProcessRun
    {
        $template = ProcessTemplate::where('slug', 'writing-and-sending-a-quote')->firstOrFail();
        $steps = $template->steps;
        $steps[0]['action'] = $action;
        $steps[0]['approval'] = false;
        $template->forceFill(['steps' => $steps, 'status' => ProcessTemplate::PUBLISHED])->save();

        $service = app(ProcessService::class);
        $process = $service->createFromTemplate($this->team, $this->owner, $template);
        $this->assertSame($action, $process->draft->steps[0]['action'] ?? null, 'the company copy keeps the action');
        $process = $service->approve($process->draft, $this->owner);

        return $service->startRun($process, $this->owner, null, []);
    }

    public function test_every_entry_names_a_live_platform_and_a_path_the_handoff_passes_on(): void
    {
        foreach (PlatformActions::ACTIONS as $key => $action) {
            $this->assertNotNull(config("ecosystem.platforms.{$action['platform']}"), "$key names an unknown platform");
            $this->assertSame($action['path'], EcosystemHandoff::safeRedirect($action['path']), "$key path is refused by the handoff");
            $this->assertStringStartsWith($action['platform'].'.', $key);
        }
        $this->assertNull(PlatformActions::key('finance.pay_salaries'), 'a page nobody checked is not in the register');
    }

    public function test_every_template_link_opens_a_platforms_own_template_page_with_one_template_named(): void
    {
        // Each platform offers the named template first and makes nothing until the person presses its button (Docs gallery,
        // Sheet create page, Forms templates page, Projects create page, Design template browser, Press New sheet, Files folder tree panel); these are the seven entry points that take a name.
        $pages = ['docs' => '/documents?gallery=1&template=', 'sheet' => '/spreadsheets/create?template=', 'forms' => '/templates?template=', 'projects' => '/projects/create?template=starter:', 'design' => '/design/templates?template=', 'press' => '/dashboard?template=', 'files' => '/files?template='];
        $links = array_filter(PlatformActions::ACTIONS, fn (array $action) => str_contains($action['path'], 'template='));

        // W1's 18 links, T3's 10 Docs templates and 9 Sheet blueprints, the 2 Forms Priority 1 forms, the Design poster, the Press announcement deck, the Files records folder tree and C5's 7 for winning customers.
        $this->assertCount(49, $links);
        foreach ($links as $key => $action) {
            $this->assertStringStartsWith($pages[$action['platform']], $action['path'], $key);
            $this->assertMatchesRegularExpression('/template=(starter:)?[a-z]+(-[a-z]+)*$/', $action['path'], $key);
            $this->assertStringStartsWith('Start from the ', $action['label'], $key);
        }
    }

    /**
     * T7: every template a step links to is one the platform's own lookup accepts. A wrong key fails quietly on the
     * platform (the page opens with nothing suggested), so it is caught here, against the keys each platform's main
     * branch held when the fixture was last read.
     */
    public function test_every_template_link_names_a_template_the_platform_offers(): void
    {
        $offered = json_decode((string) file_get_contents(base_path('tests/Fixtures/platform-template-keys.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach (PlatformActions::ACTIONS as $key => $action) {
            if (! preg_match('/template=(?:starter:)?([a-z]+(?:-[a-z]+)*)$/', $action['path'], $named)) {
                continue;
            }
            $this->assertArrayHasKey($action['platform'], $offered, "$key: no template keys recorded for {$action['platform']}");
            $this->assertContains($named[1], $offered[$action['platform']], "$key: {$action['platform']} offers no template called {$named[1]}");
        }
    }

    public function test_the_run_step_carries_the_action_and_links_through_the_launch_page_for_the_company(): void
    {
        $this->activatePlatforms($this->team, 'sheet');
        $run = $this->runWithAction();
        $step = $run->steps()->orderBy('position')->firstOrFail();
        $this->assertSame('sheet.new_spreadsheet', $step->platform_action);

        // Switch off: no link.
        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertOk()->assertDontSee('Start a spreadsheet in');

        $this->openDesk();
        $launch = route('platform.launch', ['platform' => 'sheet', 'redirect' => '/spreadsheets/create', 'company' => $this->team->uuid]);
        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertOk()
            ->assertSee('Start a spreadsheet in Dot.Sheet')->assertSee($launch);
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertSee($launch);

        // Opening it never ticks the step.
        $this->assertNull($step->fresh()->done_at);

        // A finished step shows no link.
        app(ProcessService::class)->tick($step, $this->owner, null);
        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertDontSee('Start a spreadsheet in Dot.Sheet');
    }

    public function test_a_platform_the_company_does_not_hold_links_to_the_catalogue(): void
    {
        $this->openDesk();
        $run = $this->runWithAction('projects.new_project');

        $this->actingAs($this->owner)->get(route('business.processes.run', [$this->team, $run]))->assertOk()
            ->assertSee('Dot.Projects is not switched on for '.$this->team->name.'. See how to switch it on')
            ->assertSee(route('platforms.show', 'projects'), false)
            ->assertDontSee('/projects/create', false);
    }

    public function test_the_template_editor_keeps_a_known_action_and_refuses_an_unknown_one(): void
    {
        $moderator = $this->administrator();
        $template = ProcessTemplate::firstOrFail();
        $form = $this->editForm($template);

        $form['steps'][0]['action'] = 'forms.new_form';
        $this->actingAs($moderator)->post(route('process-templates.review.update', $template), $form)->assertRedirect();
        $this->assertSame('forms.new_form', $template->fresh()->steps[0]['action'] ?? null);

        $form['steps'][0]['action'] = 'finance.pay_salaries';
        $this->actingAs($moderator)->post(route('process-templates.review.update', $template), $form)->assertSessionHasErrors('steps.0.action');
    }

    public function test_every_library_page_in_the_actions_file_lands_on_the_step_it_names(): void
    {
        $file = (array) require database_path('processes/journey_actions.php');
        $total = 0;
        $finance = [];

        foreach ($file as $slug => $entries) {
            $template = ProcessTemplate::where('slug', $slug)->first();
            $this->assertNotNull($template, "$slug is not a library template");

            foreach ($entries as [$position, $title, $key]) {
                $this->assertNotNull(PlatformActions::key($key), "$slug: $key is not in the register");
                $this->assertSame($title, $template->steps[$position]['title'] ?? null, "$slug step $position has another title");
                $this->assertSame($key, $template->steps[$position]['action'] ?? null);
                $finance[] = str_starts_with($key, 'finance.') ? $key : null;
                $total++;
            }
        }

        $this->assertGreaterThanOrEqual(30, $total);
        // Dot.Finance pages are listed now that a launch for a company opens that company's books there.
        $this->assertSame(['finance.new_customer', 'finance.new_invoice', 'finance.new_quote'], collect($finance)->filter()->unique()->sort()->values()->all());
    }

    public function test_a_t3_entry_upgrades_the_blank_page_it_names_and_leaves_any_other_choice(): void
    {
        $steps = [
            ['title' => 'List the one-time start-up costs', 'action' => 'sheet.new_spreadsheet'],
        ];
        $this->assertSame('sheet.start_up_costs', PlatformActions::applyLibrary('working-out-start-up-costs-and-a-first-budget', $steps)[0]['action']);

        // A moderator picked another page: it stays.
        $steps[0]['action'] = 'sheet.cash_flow';
        $this->assertSame('sheet.cash_flow', PlatformActions::applyLibrary('working-out-start-up-costs-and-a-first-budget', $steps)[0]['action']);

        // A moderator reworded the step: nothing changes.
        $reworded = [['title' => 'List what it costs to open', 'action' => 'sheet.new_spreadsheet']];
        $this->assertSame('sheet.new_spreadsheet', PlatformActions::applyLibrary('working-out-start-up-costs-and-a-first-budget', $reworded)[0]['action']);

        // An entry without a fourth element never replaces a page already there.
        $chosen = [1 => ['title' => 'Write the job description', 'action' => 'docs.new_document']];
        $this->assertSame('docs.new_document', PlatformActions::applyLibrary('writing-a-job-description-and-advert', $chosen)[1]['action']);
    }

    public function test_the_actions_file_names_each_process_once(): void
    {
        // A second entry for the same process would silently replace the first when PHP builds the array.
        preg_match_all("/^    '([a-z0-9-]+)' => /m", (string) file_get_contents(database_path('processes/journey_actions.php')), $matches);

        $this->assertSame([], array_values(array_unique(array_diff_assoc($matches[1], array_unique($matches[1])))));
    }

    public function test_the_t3_migration_moves_steps_from_the_blank_page_to_the_template(): void
    {
        $template = ProcessTemplate::where('slug', 'keeping-the-business-running-through-a-power-cut-or-outage')->firstOrFail();
        $steps = $template->steps;
        $steps[7]['action'] = 'docs.new_document';
        DB::table('process_templates')->where('id', $template->id)->update(['steps' => json_encode($steps)]);

        $migration = require database_path('migrations/2026_12_19_100000_link_library_steps_to_the_new_templates.php');
        $migration->up();
        $migration->up();

        $this->assertSame('docs.business_continuity_plan', $template->fresh()->steps[7]['action']);
    }

    public function test_the_forms_migration_links_the_complaint_and_returns_steps_and_keeps_a_moderators_choice(): void
    {
        $complaint = ProcessTemplate::where('slug', 'handling-a-customer-complaint')->firstOrFail();
        $returns = ProcessTemplate::where('slug', 'handling-returns-and-refunds')->firstOrFail();

        $clear = function (ProcessTemplate $template, int $position, ?string $action): void {
            $steps = $template->steps;
            $steps[$position]['action'] = $action;
            DB::table('process_templates')->where('id', $template->id)->update(['steps' => json_encode($steps)]);
        };
        $clear($complaint, 0, null);
        $clear($returns, 1, 'sheet.new_spreadsheet');

        $migration = require database_path('migrations/2026_12_21_100000_link_library_steps_to_the_new_forms.php');
        $migration->up();
        $migration->up();

        $this->assertSame('forms.customer_complaint', $complaint->fresh()->steps[0]['action']);
        $this->assertSame('sheet.new_spreadsheet', $returns->fresh()->steps[1]['action']);
        $this->assertSame('docs.new_document', $returns->fresh()->steps[0]['action']);
    }

    public function test_the_design_migration_links_the_advert_step_to_the_poster_and_design_is_not_a_work_kind(): void
    {
        $template = ProcessTemplate::where('slug', 'writing-a-job-description-and-advert')->firstOrFail();
        $steps = $template->steps;
        $steps[3]['action'] = null;
        DB::table('process_templates')->where('id', $template->id)->update(['steps' => json_encode($steps)]);

        $migration = require database_path('migrations/2026_12_22_100000_link_the_advert_step_to_the_design_poster.php');
        $migration->up();
        $migration->up();

        $steps = $template->fresh()->steps;
        $this->assertSame('design.recruitment_poster', $steps[3]['action']);
        $this->assertSame('docs.job_description', $steps[1]['action']);
        $this->assertSame('hr.new_vacancy', $steps[4]['action']);
        // Dot.Design has no work receiver: the poster is a link, never a work order.
        $this->assertNull(config('connect.work_kinds.design'));
    }

    public function test_the_files_migration_moves_the_folders_step_from_upload_to_the_folder_tree_and_files_is_not_a_work_kind(): void
    {
        $template = ProcessTemplate::where('slug', 'setting-up-business-records-and-a-filing-system')->firstOrFail();
        $steps = $template->steps;
        $steps[3]['action'] = 'files.upload';
        DB::table('process_templates')->where('id', $template->id)->update(['steps' => json_encode($steps)]);

        $migration = require database_path('migrations/2026_12_24_100000_link_the_records_step_to_the_files_folder_tree.php');
        $migration->up();
        $migration->up();

        $steps = $template->fresh()->steps;
        $this->assertSame('Set up folders and a naming rule', $steps[3]['title']);
        $this->assertSame('files.business_records', $steps[3]['action'], 'plain upload, the page the file gave the step, moves to the folder tree');

        // A moderator's own choice on that step stays.
        $chosen = [3 => ['title' => 'Set up folders and a naming rule', 'action' => 'docs.new_document']];
        $this->assertSame('docs.new_document', PlatformActions::applyLibrary('setting-up-business-records-and-a-filing-system', $chosen)[3]['action']);

        // Other steps that file documents keep plain upload.
        $this->assertSame('files.upload', PlatformActions::applyLibrary('taking-on-a-new-customer', [7 => ['title' => 'Keep a customer file and a credit register', 'action' => null]])[7]['action']);

        // The folder tree is a link, never a work order: Dot.Files makes nothing until the person presses its button.
        $this->assertNull(config('connect.work_kinds.files'));
    }

    public function test_the_press_migration_links_the_appointment_announcement_to_the_deck_and_press_is_not_a_work_kind(): void
    {
        $template = ProcessTemplate::where('slug', 'appointing-a-manager-or-supervisor')->firstOrFail();
        $steps = $template->steps;
        $steps[5]['action'] = null;
        DB::table('process_templates')->where('id', $template->id)->update(['steps' => json_encode($steps)]);

        $migration = require database_path('migrations/2026_12_23_100000_link_the_appointment_step_to_the_press_deck.php');
        $migration->up();
        $migration->up();

        $steps = $template->fresh()->steps;
        $this->assertSame('Announce the appointment and hand over in stages', $steps[5]['title']);
        $this->assertSame('press.company_announcement', $steps[5]['action']);
        $this->assertNull($steps[4]['action'] ?? null, 'only the announcing step is linked');
        // Dot.Press has no work receiver: the deck is a link, never a work order.
        $this->assertNull(config('connect.work_kinds.press'));
    }

    public function test_the_new_forms_are_work_kinds_with_their_own_words(): void
    {
        foreach (['customer-complaint', 'returns-refund-request'] as $kind) {
            $this->assertContains($kind, config('connect.work_kinds.forms'));
            $this->assertSame('form', config("connect.work_kind_words.{$kind}.noun"));
        }
    }

    public function test_the_customer_migration_links_the_scripts_and_worksheets_and_keeps_a_moderators_choice(): void
    {
        $permission = ProcessTemplate::where('slug', 'asking-permission-to-send-marketing-messages')->firstOrFail();
        $steps = array_map(fn (array $step): array => array_diff_key($step, ['action' => null]), $permission->steps);
        $steps[5]['action'] = 'sheet.customer_register';
        DB::table('process_templates')->where('id', $permission->id)->update(['steps' => json_encode($steps)]);

        $migration = require database_path('migrations/2027_01_24_100000_link_customer_steps_to_their_scripts.php');
        $migration->up();
        $migration->up();

        $after = $permission->fresh()->steps;
        $this->assertSame('docs.marketing_permission_request', $after[3]['action']);
        $this->assertSame('sheet.customer_register', $after[5]['action']);
        $this->assertSame('sheet.new_customer_cost_calculator', $after[9]['action']);
        $this->assertSame('forms.marketing_permission', ProcessTemplate::where('slug', 'winning-customers-on-whatsapp')->firstOrFail()->steps[6]['action']);
    }

    public function test_the_customer_scripts_are_work_kinds_with_their_own_words(): void
    {
        foreach (['docs' => ['marketing-permission-request', 'sales-call-guide', 'introduction-request', 'referral-partner-agreement'], 'sheet' => ['lead-sheet', 'new-customer-cost-calculator'], 'forms' => ['marketing-permission']] as $platform => $kinds) {
            foreach ($kinds as $kind) {
                $this->assertContains($kind, config("connect.work_kinds.{$platform}"));
                $this->assertNotEmpty(config("connect.work_kind_words.{$kind}.record"), $kind);
            }
        }
    }

    /** @return array<string, mixed> the template as the editor posts it */
    private function editForm(ProcessTemplate $template): array
    {
        $form = $template->only(['title', 'function', 'stage', 'summary', 'dot_tools', 'review_months', 'journey_level', ...array_keys(ProcessShape::SECTIONS)]);
        $form['sources'] = is_array($template->sources) ? implode("\n", $template->sources) : (string) $template->sources;
        $form['steps'] = array_map(fn ($s) => [...$s, 'approval' => $s['approval'] ? '1' : '0'], $template->steps);

        return $form;
    }
}
