<?php

namespace App\Support\Processes;

use App\Models\Team;
use App\Models\User;
use App\Services\Platforms\PlatformAccess;

/**
 * Business journey, Phase C3: the register of things a process step can open on a Dot platform. Each entry is a page that exists on the
 * live platform today and that a signed-in person can open with no further choice (checked against each platform's code on its main
 * branch before it was listed; see docs/programme/business-journey/PLATFORM_ACTIONS.md). A step names one entry by key; the link goes
 * through InfoDot's launch page, so the person arrives signed in and in the company they are working for. Opening it never ticks the step.
 */
final class PlatformActions
{
    /** @var array<string, array{platform: string, label: string, path: string}> key => platform key, what the person does, in-platform path */
    public const ACTIONS = [
        'finance.new_customer' => ['platform' => 'finance', 'label' => 'Add the customer', 'path' => '/parties/create'],
        'finance.new_invoice' => ['platform' => 'finance', 'label' => 'Create the invoice', 'path' => '/sales/invoices/create'],
        'finance.new_quote' => ['platform' => 'finance', 'label' => 'Write the quote', 'path' => '/sales/quotes/create'],
        'docs.new_document' => ['platform' => 'docs', 'label' => 'Write a new document', 'path' => '/documents?new=1'],
        'files.upload' => ['platform' => 'files', 'label' => 'Upload and file the documents', 'path' => '/files'],
        'forms.new_form' => ['platform' => 'forms', 'label' => 'Create a form', 'path' => '/dashboard'],
        'hr.add_employee' => ['platform' => 'hr', 'label' => 'Add the employee', 'path' => '/employees/create'],
        'hr.new_leave_request' => ['platform' => 'hr', 'label' => 'Ask for leave', 'path' => '/leave-requests/create'],
        'hr.new_vacancy' => ['platform' => 'hr', 'label' => 'Open a vacancy', 'path' => '/hiring/roles/new'],
        'projects.new_project' => ['platform' => 'projects', 'label' => 'Start a project', 'path' => '/projects/create'],
        'sheet.new_spreadsheet' => ['platform' => 'sheet', 'label' => 'Start a spreadsheet', 'path' => '/spreadsheets/create'],
        'tasks.new_list' => ['platform' => 'tasks', 'label' => 'Create a task list', 'path' => '/lists/create'],
        'tasks.add_task' => ['platform' => 'tasks', 'label' => 'Add the tasks', 'path' => '/inbox'],
        // Actionable workflows W1: a page that opens with one named template offered first. Nothing is made until the person
        // presses the platform's own button. Docs names a built-in template by its name as a slug, Sheet a blueprint key,
        // Forms a built-in template slug, Projects a starter key (checked against each platform's main, December 2026).
        'docs.meeting_notes' => ['platform' => 'docs', 'label' => 'Start from the meeting notes template', 'path' => '/documents?gallery=1&template=meeting-notes'],
        'docs.board_memorandum' => ['platform' => 'docs', 'label' => 'Start from the board memorandum template', 'path' => '/documents?gallery=1&template=board-memorandum'],
        'docs.safety_incident_report' => ['platform' => 'docs', 'label' => 'Start from the safety incident report template', 'path' => '/documents?gallery=1&template=safety-incident-report'],
        'sheet.cash_flow' => ['platform' => 'sheet', 'label' => 'Start from the cash flow forecast template', 'path' => '/spreadsheets/create?template=cash-flow'],
        'sheet.expense_tracker' => ['platform' => 'sheet', 'label' => 'Start from the expense tracker template', 'path' => '/spreadsheets/create?template=expense-tracker'],
        'sheet.incident_register' => ['platform' => 'sheet', 'label' => 'Start from the incident register template', 'path' => '/spreadsheets/create?template=incident-register'],
        'sheet.leave_tracker' => ['platform' => 'sheet', 'label' => 'Start from the leave tracker template', 'path' => '/spreadsheets/create?template=leave-tracker'],
        'sheet.maintenance_schedule' => ['platform' => 'sheet', 'label' => 'Start from the maintenance schedule template', 'path' => '/spreadsheets/create?template=maintenance-schedule'],
        'sheet.project_budget' => ['platform' => 'sheet', 'label' => 'Start from the project budget template', 'path' => '/spreadsheets/create?template=project-budget'],
        'sheet.sales_tracker' => ['platform' => 'sheet', 'label' => 'Start from the sales tracker template', 'path' => '/spreadsheets/create?template=sales-tracker'],
        'forms.customer_enquiry' => ['platform' => 'forms', 'label' => 'Start from the customer enquiry form', 'path' => '/templates?template=customer-enquiry'],
        'forms.client_satisfaction_survey' => ['platform' => 'forms', 'label' => 'Start from the customer satisfaction survey', 'path' => '/templates?template=client-satisfaction'],
        'forms.exit_interview' => ['platform' => 'forms', 'label' => 'Start from the exit interview form', 'path' => '/templates?template=exit-interview'],
        'forms.expense_claim' => ['platform' => 'forms', 'label' => 'Start from the expense claim form', 'path' => '/templates?template=expense-claim'],
        'forms.job_application' => ['platform' => 'forms', 'label' => 'Start from the job application form', 'path' => '/templates?template=job-application'],
        'forms.training_evaluation' => ['platform' => 'forms', 'label' => 'Start from the training evaluation form', 'path' => '/templates?template=training-evaluation'],
        'forms.customer_complaint' => ['platform' => 'forms', 'label' => 'Start from the customer complaint form', 'path' => '/templates?template=customer-complaint'],
        'forms.returns_refund_request' => ['platform' => 'forms', 'label' => 'Start from the returns and refunds request form', 'path' => '/templates?template=returns-refund-request'],
        // Connected template library: Dot.Design's template browser opens a named template and makes nothing until the person acts (Dot.Design #79).
        'design.recruitment_poster' => ['platform' => 'design', 'label' => 'Start from the We are hiring poster', 'path' => '/design/templates?template=recruitment-poster-tabs'],
        // Connected template library: Dot.Press's library opens its New sheet on a named deck and makes nothing until the person acts (Dot.Press #513).
        'press.company_announcement' => ['platform' => 'press', 'label' => 'Start from the company announcement deck', 'path' => '/dashboard?template=company-announcement'],
        // Dot.Files #169: the business records folder tree, offered with every folder listed; nothing is made until the person presses its button.
        'files.business_records' => ['platform' => 'files', 'label' => 'Start from the business records folders', 'path' => '/files?template=business-records'],
        'projects.marketing_campaign' => ['platform' => 'projects', 'label' => 'Start from the marketing campaign plan', 'path' => '/projects/create?template=starter:marketing-campaign'],
        'projects.product_launch' => ['platform' => 'projects', 'label' => 'Start from the product launch plan', 'path' => '/projects/create?template=starter:product-launch'],
        // Actionable workflows T3: the templates added in Dot.docs #265 and Dot.Sheet #490 (December 2026).
        'docs.one_page_business_plan' => ['platform' => 'docs', 'label' => 'Start from the one-page business plan template', 'path' => '/documents?gallery=1&template=one-page-business-plan'],
        'docs.standard_operating_procedure' => ['platform' => 'docs', 'label' => 'Start from the standard operating procedure template', 'path' => '/documents?gallery=1&template=standard-operating-procedure'],
        'docs.company_policy_pack' => ['platform' => 'docs', 'label' => 'Start from the company policy pack template', 'path' => '/documents?gallery=1&template=company-policy-pack'],
        'docs.job_description' => ['platform' => 'docs', 'label' => 'Start from the job description template', 'path' => '/documents?gallery=1&template=job-description'],
        'docs.customer_service_procedure' => ['platform' => 'docs', 'label' => 'Start from the customer service procedure template', 'path' => '/documents?gallery=1&template=customer-service-procedure'],
        'docs.business_continuity_plan' => ['platform' => 'docs', 'label' => 'Start from the business continuity plan template', 'path' => '/documents?gallery=1&template=business-continuity-plan'],
        'docs.company_profile' => ['platform' => 'docs', 'label' => 'Start from the company profile template', 'path' => '/documents?gallery=1&template=company-profile'],
        'docs.sales_proposal' => ['platform' => 'docs', 'label' => 'Start from the sales proposal template', 'path' => '/documents?gallery=1&template=sales-proposal'],
        'docs.business_letter' => ['platform' => 'docs', 'label' => 'Start from the business letter template', 'path' => '/documents?gallery=1&template=business-letter'],
        'docs.customer_terms_and_conditions' => ['platform' => 'docs', 'label' => 'Start from the customer terms and conditions template', 'path' => '/documents?gallery=1&template=customer-terms-and-conditions'],
        'sheet.customer_register' => ['platform' => 'sheet', 'label' => 'Start from the customer register template', 'path' => '/spreadsheets/create?template=customer-register'],
        'sheet.supplier_register' => ['platform' => 'sheet', 'label' => 'Start from the supplier register template', 'path' => '/spreadsheets/create?template=supplier-register'],
        'sheet.procurement_tracker' => ['platform' => 'sheet', 'label' => 'Start from the procurement tracker template', 'path' => '/spreadsheets/create?template=procurement-tracker'],
        'sheet.performance_dashboard' => ['platform' => 'sheet', 'label' => 'Start from the monthly performance dashboard template', 'path' => '/spreadsheets/create?template=performance-dashboard'],
        'sheet.risk_register' => ['platform' => 'sheet', 'label' => 'Start from the risk register template', 'path' => '/spreadsheets/create?template=risk-register'],
        'sheet.fixed_asset_register' => ['platform' => 'sheet', 'label' => 'Start from the fixed asset register template', 'path' => '/spreadsheets/create?template=fixed-asset-register'],
        'sheet.start_up_costs' => ['platform' => 'sheet', 'label' => 'Start from the start-up costs and first budget template', 'path' => '/spreadsheets/create?template=start-up-costs'],
        'sheet.monthly_budget' => ['platform' => 'sheet', 'label' => 'Start from the monthly business budget template', 'path' => '/spreadsheets/create?template=monthly-budget'],
        'sheet.employee_register' => ['platform' => 'sheet', 'label' => 'Start from the employee register template', 'path' => '/spreadsheets/create?template=employee-register'],
        // Customer acquisition C5: the words and pages for winning customers (December 2026).
        'docs.marketing_permission_request' => ['platform' => 'docs', 'label' => 'Start from the marketing permission request template', 'path' => '/documents?gallery=1&template=marketing-permission-request'],
        'docs.sales_call_guide' => ['platform' => 'docs', 'label' => 'Start from the sales call guide template', 'path' => '/documents?gallery=1&template=sales-call-guide'],
        'docs.introduction_request' => ['platform' => 'docs', 'label' => 'Start from the introduction request template', 'path' => '/documents?gallery=1&template=introduction-request'],
        'docs.referral_partner_agreement' => ['platform' => 'docs', 'label' => 'Start from the referral partner agreement template', 'path' => '/documents?gallery=1&template=referral-partner-agreement'],
        'sheet.lead_sheet' => ['platform' => 'sheet', 'label' => 'Start from the lead sheet template', 'path' => '/spreadsheets/create?template=lead-sheet'],
        'sheet.new_customer_cost_calculator' => ['platform' => 'sheet', 'label' => 'Start from the new customer cost calculator', 'path' => '/spreadsheets/create?template=new-customer-cost-calculator'],
        'forms.marketing_permission' => ['platform' => 'forms', 'label' => 'Start from the marketing permission form', 'path' => '/templates?template=marketing-permission'],
    ];

    /**
     * The library steps' pages from the actions file, applied to one template's steps: a step gets its page only while its title still
     * matches the file and it names none yet, or (T3) still names the blank page the entry says it upgrades.
     *
     * @param  list<array<string, mixed>>  $steps
     * @return list<array<string, mixed>>
     */
    public static function applyLibrary(string $slug, array $steps): array
    {
        static $file = null;
        $file ??= (array) require database_path('processes/journey_actions.php');

        foreach ($file[$slug] ?? [] as $entry) {
            [$position, $title, $key] = $entry;
            // T3: an entry may name the page it upgrades (a blank document or spreadsheet the file gave the step before). The step moves
            // to the template only while it still shows exactly that page; any other page is a moderator's choice and stays.
            $replaces = $entry[3] ?? null;
            $current = $steps[$position]['action'] ?? null;

            if (isset($steps[$position]) && ($steps[$position]['title'] ?? null) === $title && ($current === null || ($replaces !== null && $current === $replaces))
                && self::key($key) !== null) {
                $steps[$position]['action'] = $key;
            }
        }

        return $steps;
    }

    /** @return array<string, string> key => "Label (Dot.Platform)", for an editor's choice */
    public static function choices(): array
    {
        $choices = [];
        foreach (self::ACTIONS as $key => $action) {
            $choices[$key] = $action['label'].' in '.self::platformName($action['platform']);
        }

        return $choices;
    }

    /** The key when it is in the register, otherwise null (an unknown or retired key is dropped, never shown). */
    public static function key(mixed $key): ?string
    {
        return is_string($key) && isset(self::ACTIONS[$key]) ? $key : null;
    }

    public static function platformName(string $platform): string
    {
        return (string) config("ecosystem.platforms.$platform.name", 'Dot.'.ucfirst($platform));
    }

    /**
     * What a step shows for its action, for this person and company: the link and its words, or null when the step names none.
     * A platform the company may not use links to its page in the catalogue, which says how to switch it on.
     *
     * @return array{url: string, text: string, held: bool}|null
     */
    public static function link(?string $key, User $user, Team $team): ?array
    {
        $action = $key !== null ? (self::ACTIONS[$key] ?? null) : null;

        if ($action === null) {
            return null;
        }

        $platform = $action['platform'];
        $name = self::platformName($platform);
        // A platform that is down or not on a trusted address is explained by the launch page itself.
        $held = ! app(PlatformAccess::class)->decideFor($user, $team, $platform)->refused();

        if (! $held) {
            return ['url' => route('platforms.show', $platform), 'text' => $name.' is not switched on for '.$team->name.'. See how to switch it on', 'held' => false];
        }

        return [
            'url' => route('platform.launch', ['platform' => $platform, 'redirect' => $action['path'], 'company' => $team->uuid]),
            'text' => $action['label'].' in '.$name,
            'held' => true,
        ];
    }
}
