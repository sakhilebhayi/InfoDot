<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Owner, 2026-12-15: "all search boxes on infodot should look like the one in the navbar, all of them". Every search box is
 * the top bar's pill from dot-ui: <x-dot.search> (with :page="true" in a page) or an input with the .dsr-filter class.
 */
class SearchPillEverywhereTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array{file: string, line: int, tag: string}> */
    private function searchInputs(): array
    {
        $found = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            $path = str_replace(resource_path('views').'/', '', $file->getPathname());
            if (str_starts_with($path, 'components/dot/') || ! str_ends_with($path, '.blade.php')) {
                continue;
            }
            $source = $file->getContents();
            preg_match_all('/<input\b[^>]*>/s', $source, $matches, PREG_OFFSET_CAPTURE);
            foreach ($matches[0] as [$tag, $offset]) {
                $live = preg_match('/(x-model|wire:model[.\w]*)="(q|query|search)"/', $tag) === 1 && preg_match('/placeholder="[^"]*(Search|Filter|Find)/i', $tag) === 1;
                if (str_contains($tag, 'type="search"') || $live) {
                    $found[] = ['file' => $path, 'line' => substr_count($source, "\n", 0, $offset) + 1, 'tag' => $tag];
                }
            }
        }

        return $found;
    }

    public function test_every_search_input_written_in_a_view_is_the_pill(): void
    {
        $inputs = $this->searchInputs();
        $this->assertNotEmpty($inputs);

        $plain = array_filter($inputs, fn (array $input): bool => ! str_contains($input['tag'], 'dsr-filter'));

        $this->assertSame([], array_values(array_map(fn (array $input): string => "{$input['file']}:{$input['line']}", $plain)),
            'a search box that is not the pill: use <x-dot.search :page="true"> or the dsr-filter class');
    }

    public function test_the_old_search_boxes_are_gone(): void
    {
        foreach (File::allFiles(resource_path('views')) as $file) {
            $this->assertStringNotContainsString('lp-search', $file->getContents(), $file->getFilename());
            $this->assertStringNotContainsString('ix-yardsearch__row', $file->getContents(), $file->getFilename());
            $this->assertStringNotContainsString('ix-helpsearch__row', $file->getContents(), $file->getFilename());
        }
    }

    public function test_in_page_pills_render_as_the_top_bar_pill(): void
    {
        $help = $this->get(route('help', ['q' => 'password']))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<div class="dsr dsr--nohint dsr--page" data-dsr/', $help);
        $this->assertMatchesRegularExpression('/<input[^>]*id="help-q"[^>]*class="dsr-input"|<input[^>]*class="dsr-input"[^>]*id="help-q"/', $help);
        $this->assertStringContainsString('value="password"', $help);
        $this->assertStringContainsString('<button type="submit" class="dsr-go" aria-label="Search the help centre">', $help);
    }
}
