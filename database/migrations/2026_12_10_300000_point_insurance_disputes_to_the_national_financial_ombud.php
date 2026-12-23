<?php

use App\Models\ProcessTemplate;
use App\Models\Steps;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The Ombudsman for Short-term Insurance (OSTI) was replaced by the National Financial Ombud Scheme South Africa (NFO) on
 * 1 March 2024 (NFO, About us), and osti.co.za no longer answers. This corrects the live copies of two process templates and
 * two library entries that still sent people to OSTI; the source files are corrected in the same change. Only the exact old
 * text is replaced, so anything a moderator has already reworded is left alone.
 */
return new class extends Migration
{
    /** @var array<string, list<array{0: string, 1: string}>> Template slug => [old, new] pairs, applied to the sources and every step's instructions. */
    public const TEMPLATES = [
        'keeping-the-business-running-through-a-power-cut-or-outage' => [
            0 => [
                0 => 'Disputes with your own insurer go to the Ombudsman for Short-term Insurance after you have complained to the insurer first.',
                1 => 'Disputes with your own insurer go to the National Financial Ombud Scheme South Africa (NFO), which replaced the Ombudsman for Short-term Insurance on 1 March 2024, after you have complained to the insurer first.',
            ],
            1 => [
                0 => 'Business interruption complaints and the Ombudsman for Short-term Insurance, FAnews: https://www.fanews.co.za/article/compliance-regulatory/2/short-term-ombudsman/1025/business-interruption-complaints-and-the-role-of-the-ombudsman-for-short-term-insurance/29248',
                1 => 'Business interruption complaints and the Ombudsman for Short-term Insurance, FAnews: https://www.fanews.co.za/article/compliance-regulatory/2/short-term-ombudsman/1025/business-interruption-complaints-and-the-role-of-the-ombudsman-for-short-term-insurance/29248
About us (OSTI replaced by the NFO on 1 March 2024), National Financial Ombud Scheme South Africa: https://nfosa.co.za/about-us/',
            ],
        ],
        'getting-business-insurance' => [
            0 => [
                0 => 'The Ombudsman for Short-term Insurance (OSTI) asks complainants to approach their insurer first. If you are unhappy with the insurer\'s final answer, the FSCA lists OSTI as a free dispute resolution route for short-term insurance matters. OSTI works within monetary limits and, for commercial complaints, does not deal with some covers, including loss of profits: check the current limits and excluded covers on osti.co.za. Complaints about how a broker gave advice go to the FAIS Ombud. The FSCA says it cannot help with claim disputes. For a large claim outside OSTI\'s reach, speak to an attorney.',
                1 => 'If you are unhappy with the insurer\'s final answer, take it to the National Financial Ombud Scheme South Africa (NFO), which replaced the Ombudsman for Short-term Insurance on 1 March 2024. Its Non-life Insurance Division handles short-term insurance complaints, including commercial insurance, free of charge, once you have followed the insurer\'s own complaints process. Its rules set monetary limits: check the current limits and what it cannot take on nfosa.co.za. Complaints about how a broker gave advice go to the FAIS Ombud. The FSCA says it cannot help with claim disputes. For a large claim outside the ombud\'s reach, speak to an attorney.',
            ],
            1 => [
                0 => 'Business interruption complaints and the role of the Ombudsman for Short-Term Insurance, FAnews (3 June 2020): https://www.fanews.co.za/article/compliance-regulatory/2/short-term-ombudsman/1025/business-interruption-complaints-and-the-role-of-the-ombudsman-for-short-term-insurance/29248',
                1 => 'Non-life Insurance Division, National Financial Ombud Scheme South Africa: https://nfosa.co.za/nfo-divisions/non-life-insurance/
About us (OSTI replaced by the NFO on 1 March 2024), National Financial Ombud Scheme South Africa: https://nfosa.co.za/about-us/',
            ],
        ],
    ];

    /** @var array<string, list<array{0: string, 1: string}>> Library seed_key => [old, new] pairs, applied to the description and every step body. */
    public const LIBRARY = [
        'business-insurance-for-small-firms' => [
            0 => [
                0 => 'the FSCA FAQ page, a 2020 article by the Ombudsman for Short-term Insurance CEO, and the Information Regulator fact sheet on security compromises, all read on 2 December 2026. The Ombudsman\'s own website returned a server error on the day, so its current monetary limits, time limits and commercial-cover exclusions are not confirmed here and must be checked on osti.co.za.',
                1 => 'the FSCA FAQ page and the Information Regulator fact sheet on security compromises, all read on 2 December 2026, and the National Financial Ombud Scheme\'s own pages, read on 9 December 2026.',
            ],
            1 => [
                0 => 'If you are unhappy with the final answer, the FSCA\'s FAQ page says the Short Term Ombudsman provides a dispute resolution mechanism for motor, household and other short-term insurance matters, and gives the ombud\'s contact as info@osti.co.za and +27 11 726 8900. A 2020 article by the ombudsman\'s CEO says complainants should approach the insurer first, that the office works within monetary limits (R3.5 million for most covers and R6.5 million for home owners cover at that date, which may have changed), and that it does not handle commercial complaints on some covers, including loss of profits, because they are complex. Check osti.co.za for current limits, time limits and the commercial cover exclusions before you rely on this route, and for anything the ombud cannot take, consider legal advice.',
                1 => 'If you are unhappy with the final answer, take the complaint to the National Financial Ombud Scheme South Africa (NFO). It replaced the Ombudsman for Short-term Insurance and three other ombuds on 1 March 2024. Its Non-life Insurance Division handles short-term insurance complaints, including commercial insurance, once you have followed the insurer\'s own complaints process, and no fee is charged. Its rules set monetary limits and time limits, so check the current rules on nfosa.co.za before you rely on this route, and for anything the ombud cannot take, consider legal advice.',
            ],
            2 => [
                0 => 'Business interruption complaints and the role of the Ombudsman for Short-Term Insurance (by the ombudsman\'s CEO, trade publication, 2020): FAnews: https://www.fanews.co.za/article/compliance-regulatory/2/short-term-ombudsman/1025/business-interruption-complaints-and-the-role-of-the-ombudsman-for-short-term-insurance/29248 (3 June 2020).',
                1 => 'Non-life Insurance Division: National Financial Ombud Scheme South Africa: https://nfosa.co.za/nfo-divisions/non-life-insurance/ (read 9 December 2026).
About us (the Ombudsman for Short-term Insurance replaced by the NFO on 1 March 2024): National Financial Ombud Scheme South Africa: https://nfosa.co.za/about-us/ (read 9 December 2026).',
            ],
        ],
        'business-continuity-basics' => [
            0 => [
                0 => 'Disputes with your own insurer go to the Ombudsman for Short-term Insurance (osti.co.za) — after you\'ve complained to the insurer first.',
                1 => 'Disputes with your own insurer go to the National Financial Ombud Scheme South Africa (nfosa.co.za), which replaced the Ombudsman for Short-term Insurance on 1 March 2024, after you\'ve complained to the insurer first.',
            ],
            1 => [
                0 => 'Business interruption complaints and the Ombudsman for Short-term Insurance — FAnews — https://www.fanews.co.za/article/compliance-regulatory/2/short-term-ombudsman/1025/business-interruption-complaints-and-the-role-of-the-ombudsman-for-short-term-insurance/29248 — 3 June 2020.',
                1 => 'Business interruption complaints and the Ombudsman for Short-term Insurance: FAnews: https://www.fanews.co.za/article/compliance-regulatory/2/short-term-ombudsman/1025/business-interruption-complaints-and-the-role-of-the-ombudsman-for-short-term-insurance/29248 (3 June 2020).
About us (the Ombudsman for Short-term Insurance replaced by the NFO on 1 March 2024): National Financial Ombud Scheme South Africa: https://nfosa.co.za/about-us/ (read 9 December 2026).',
            ],
        ],
    ];

    public function up(): void
    {
        foreach (self::TEMPLATES as $slug => $pairs) {
            $template = ProcessTemplate::query()->where('slug', $slug)->first();
            if ($template === null) {
                continue;
            }
            $sources = (string) $template->sources;
            $steps = (array) $template->steps;
            foreach ($pairs as [$old, $new]) {
                $sources = self::swap($old, $new, $sources);
                foreach ($steps as $i => $step) {
                    $steps[$i]['instructions'] = self::swap($old, $new, (string) ($step['instructions'] ?? ''));
                }
            }
            if ($sources !== (string) $template->sources || $steps !== (array) $template->steps) {
                $template->sources = $sources;
                $template->steps = $steps;
                $template->save();
            }
        }

        foreach (self::LIBRARY as $key => $pairs) {
            foreach (DB::table('solutions')->where('seed_key', $key)->get(['id', 'solution_description']) as $solution) {
                $description = (string) $solution->solution_description;
                foreach ($pairs as [$old, $new]) {
                    $description = self::swap($old, $new, $description);
                }
                if ($description !== (string) $solution->solution_description) {
                    DB::table('solutions')->where('id', $solution->id)->update(['solution_description' => $description]);
                }
                // Step bodies are stored JSON-encoded (the model casts them), so they are read and written through the model.
                foreach (Steps::query()->where('solution_id', $solution->id)->get() as $step) {
                    $body = (string) $step->solution_body;
                    foreach ($pairs as [$old, $new]) {
                        $body = self::swap($old, $new, $body);
                    }
                    if ($body !== (string) $step->solution_body) {
                        $step->solution_body = $body;
                        $step->save();
                    }
                }
            }
        }
    }

    /**
     * Replaces the old text with the new, unless the new text is already there: some pairs add a source line after an
     * old one, so a second run must not add it twice.
     */
    private static function swap(string $old, string $new, string $text): string
    {
        return str_contains($text, $new) ? $text : str_replace($old, $new, $text);
    }

    public function down(): void
    {
        // Putting the closed ombudsman back would send people to an office that no longer exists.
    }
};
