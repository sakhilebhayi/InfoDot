<?php

namespace Tests\Feature\Processes;

use App\Models\ProcessTemplate;
use App\Support\Departments;
use App\Support\Processes\IndustryLibrary;
use App\Support\Processes\ProcessShape;
use Illuminate\Support\Str;

/**
 * Skills to business (owner brief 2026-12-26): the same checks as every batch, plus the rules of its own. Every trade has a process
 * for starting the business and one for running the work, each in an industry; none is put on every business's desk.
 */
class ProcessTemplateTradeTest extends ProcessTemplateBatchTwoTest
{
    protected const BATCH = 'industry_trade_';

    protected const STAGES = ['start', 'manage'];

    protected const SLUGS = [
        'starting-an-electrical-contracting-business',
        'running-electrical-contracting-jobs',
        'starting-a-network-installation-business',
        'running-network-installation-jobs',
        'starting-a-cctv-and-access-control-business',
        'running-cctv-and-access-control-jobs',
        'starting-a-motor-repair-workshop',
        'running-motor-repair-workshop-jobs',
        'starting-a-furniture-making-business',
        'running-furniture-orders-from-design-to-delivery',
        'starting-a-plumbing-business',
        'running-plumbing-jobs',
        'starting-a-waterproofing-business',
        'running-waterproofing-jobs',
        'starting-a-small-building-business',
        'running-building-jobs',
        'starting-a-roofing-business',
        'running-roofing-jobs',
        'starting-a-painting-business',
        'running-painting-jobs',
        'starting-a-tiling-and-flooring-business',
        'running-tiling-and-flooring-jobs',
        'starting-a-ceiling-and-drywall-business',
        'running-ceiling-and-drywall-jobs',
        'starting-a-paving-and-landscaping-business',
        'running-paving-and-landscaping-jobs',
        'starting-a-welding-and-steelwork-business',
        'running-welding-and-steelwork-jobs',
        'starting-an-aluminium-and-glass-business',
        'running-aluminium-and-glass-jobs',
        'starting-a-solar-and-inverter-business',
        'running-solar-and-inverter-jobs',
        'starting-a-generator-service-business',
        'running-generator-jobs',
        'starting-an-air-conditioning-and-refrigeration-business',
        'running-air-conditioning-and-refrigeration-jobs',
        'starting-an-appliance-repair-business',
        'running-appliance-repair-jobs',
        'starting-an-electric-motor-and-pump-repair-business',
        'running-motor-and-pump-repair-jobs',
        'starting-an-automation-and-control-business',
        'running-automation-and-control-jobs',
        'starting-a-gas-installation-business',
        'running-gas-installation-jobs',
        'starting-a-phone-and-computer-repair-business',
        'running-phone-and-computer-repair-jobs',
        'starting-a-fibre-installation-business',
        'running-fibre-installation-jobs',
        'starting-an-electric-fence-and-gate-motor-business',
        'running-electric-fence-and-gate-motor-jobs',
    ];

    public function test_every_trade_has_a_start_and_a_running_process_in_one_industry_with_its_own_guide(): void
    {
        $this->load();
        $map = IndustryLibrary::map(IndustryLibrary::TRADE);

        $this->assertEqualsCanonicalizing(ProcessTemplate::pluck('slug')->all(), array_keys($map['processes']));
        foreach (ProcessTemplate::all() as $template) {
            $this->assertSame(IndustryLibrary::TRADE, $template->function, $template->slug);
            $this->assertArrayHasKey($map['processes'][$template->slug], $map['areas'], $template->slug);
            $this->assertSame(Str::startsWith($template->slug, 'starting-') ? 'start' : 'manage', $template->stage, $template->slug);
            $this->assertFileExists(database_path('knowledge/'.$template->based_on.'.md'), $template->slug);
        }
        foreach (ProcessTemplate::all()->groupBy('based_on') as $guide => $pair) {
            $this->assertEqualsCanonicalizing(['start', 'manage'], $pair->pluck('stage')->all(), (string) $guide);
            $this->assertCount(1, $pair->map(fn (ProcessTemplate $t) => $map['processes'][$t->slug])->unique(), (string) $guide);
        }
    }

    /** POPIA section 69: selling by message or phone needs consent first, so a trade finds its customers by a visit or an introduction. */
    public function test_nothing_tells_a_trade_to_message_people_who_did_not_agree(): void
    {
        $texts = [];
        foreach (glob(database_path('processes/industry_trade_*.php')) ?: [] as $file) {
            foreach (require $file as $slug => $process) {
                foreach ($process['steps'] as $step) {
                    $texts["{$slug}: {$step['title']}"] = $step['title'].' '.$step['instructions'];
                }
            }
        }
        $guides = glob(database_path('knowledge/trades/*.md')) ?: [];
        foreach ($guides as $file) {
            $texts[basename($file)] = $guide = (string) file_get_contents($file);
            $this->assertStringContainsString('only to people who agreed or are already your customers', $guide, $file);
            $this->assertStringContainsString('the date to register by is 31 January 2027', $guide, $file);
        }
        $this->assertCount(25, $guides);

        foreach ($texts as $where => $text) {
            $this->assertDoesNotMatchRegularExpression('/\bcontact (the |your )?(five|ten|forty|40)\b|before you phone or message strangers|\bfollow up once after\b|after December 2026/i', $text, $where);
        }
    }

    public function test_a_trade_process_has_no_journey_level_and_goes_to_a_department_only_once_adopted(): void
    {
        $this->load();
        $offered = collect(Departments::all())->pluck('processes')->flatten();

        foreach (ProcessTemplate::all() as $template) {
            $this->assertNull($template->journey_level, $template->slug);
            $this->assertArrayNotHasKey($template->slug, ProcessShape::journeyLevelsBySlug());
            $this->assertNotContains($template->slug, $offered, 'offered to every business');
            $this->assertSame($template->stage === 'start' ? 'executive' : 'operations', Departments::ofTemplate($template->slug), $template->slug);
        }
    }
}
