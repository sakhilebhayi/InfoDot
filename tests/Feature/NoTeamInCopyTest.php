<?php

namespace Tests\Feature;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Owner's writing rule: "team" is never used in customer copy. People belong to a company and work in a business; InfoDot's own
 * support desks are departments. "Team" stays only as the framework's name in code (variables, routes, classes, include arguments)
 * and in HTML comments, which nobody reads. This scans the text of every view for "team" used as a word.
 */
class NoTeamInCopyTest extends TestCase
{
    /**
     * The one exception (owner, 2026-12-27): the homepage slide "Building a team", where the word means the people a business employs.
     * The label and the whole sentence are listed, so the word cannot spread to any other line.
     */
    private const OWNER_WORDING = [
        "'says' => 'Building a team'",
        'define responsibilities and build a team that can help your business do more using the tools and connected business systems available on InfoDot.',
    ];

    public function test_no_view_says_team_in_its_text(): void
    {
        $found = [];

        foreach ((new Finder)->files()->in(resource_path('views'))->name('*.blade.php') as $file) {
            $text = (string) preg_replace(['/\{\{--.*?--\}\}/s', '/<!--.*?-->/s'], '', $file->getContents());

            foreach (preg_split('/\R/', $text) ?: [] as $line) {
                if (preg_match('/\b(?:your|a|the|different|small|same|our)\s+teams?\b|>\s*Teams?\s*<|\bTeams?:\s|Choose a team/i', $line)) {
                    $found[] = $file->getRelativePathname().': '.trim(mb_substr($line, 0, 140));
                }
            }
        }

        $this->assertSame([], $found, "\"Team\" in view text:\n".implode("\n", $found));
    }

    /** The same phrases in copy written in the code: flash messages, refusals, emails, journey steps and the tool catalogue. */
    public function test_no_message_in_the_code_says_team(): void
    {
        $found = [];

        foreach ((new Finder)->files()->in([app_path(), config_path()])->name('*.php') as $file) {
            $code = (string) preg_replace(['#/\*.*?\*/#s', '#^\s*//.*$#m'], '', $file->getContents());
            $code = str_replace(self::OWNER_WORDING, '', $code);

            foreach (preg_split('/\R/', $code) ?: [] as $line) {
                if (preg_match('/[\'"][^\'"]*\b(?:your|a|the|different|small|same|our)\s+teams?\b[^\'"]*[\'"]/i', $line)) {
                    $found[] = str_replace(base_path().'/', '', $file->getPathname()).': '.trim(mb_substr($line, 0, 140));
                }
            }
        }

        $this->assertSame([], $found, "\"Team\" in messages:\n".implode("\n", $found));
    }
}
