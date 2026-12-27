<?php

namespace Tests\Feature\Knowledge;

use App\Models\ContentLink;
use App\Models\ProcessTemplate;
use App\Models\User;
use App\Services\Knowledge\LinkRecord;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Knowledge\Concerns\MakesCommunity;
use Tests\TestCase;

/** Business navigation N2: the links file is sound, and the record follows it without undoing a moderator. */
class LinkRecordTest extends TestCase
{
    use MakesCommunity;
    use RefreshDatabase;

    private const OFFICIAL = ['gov.za', 'cipc.co.za', 'inforegulator.org.za', 'ccma.org.za', 'nhbrc.org.za', 'sacpcmp.org.za'];

    /** @return array<string, array<string, array<int|string, mixed>>> */
    private function file(): array
    {
        return require database_path('processes/links.php');
    }

    /** @return list<string> */
    private function slugs(): array
    {
        $slugs = [];
        foreach ([...(array) glob(database_path('processes/templates_*.php')), ...(array) glob(database_path('processes/industry_*.php'))] as $path) {
            $slugs = [...$slugs, ...array_keys(require $path)];
        }

        return $slugs;
    }

    public function test_every_link_names_two_different_processes_that_exist(): void
    {
        $known = $this->slugs();
        foreach ($this->file() as $slug => $relations) {
            $this->assertContains($slug, $known);
            $this->assertSame([], array_diff(array_keys($relations), ['before', 'next', 'instead_of', 'uses']), $slug);
            foreach ($relations as $relation => $links) {
                foreach ($relation === 'uses' ? $links : array_keys($links) as $to) {
                    $this->assertContains($to, $known, "$slug $relation");
                    $this->assertNotSame($slug, $to);
                }
            }
        }
    }

    public function test_every_process_has_a_next_one(): void
    {
        $file = $this->file();
        foreach ($this->slugs() as $slug) {
            $this->assertNotEmpty($file[$slug]['next'] ?? [], $slug.' leads nowhere');
        }
    }

    public function test_no_process_ends_up_before_itself(): void
    {
        $before = array_map(fn (array $r): array => array_keys($r['before'] ?? []), $this->file());
        foreach (array_keys($before) as $start) {
            $seen = [];
            $open = $before[$start];
            while ($open !== []) {
                $slug = array_pop($open);
                $this->assertNotSame($start, $slug, $start.' has to be done before itself');
                if (! isset($seen[$slug])) {
                    $seen[$slug] = true;
                    $open = [...$open, ...($before[$slug] ?? [])];
                }
            }
        }
    }

    public function test_a_link_marked_as_law_has_an_official_source_and_every_reason_is_plain(): void
    {
        $laws = 0;
        foreach ($this->file() as $slug => $relations) {
            foreach (['before', 'next', 'instead_of'] as $relation) {
                foreach ($relations[$relation] ?? [] as $to => $link) {
                    $where = "$slug $relation $to";
                    $why = $link['why'];
                    $this->assertNotSame('', trim($why), $where);
                    $this->assertLessThanOrEqual(255, mb_strlen($why), $where);
                    $this->assertDoesNotMatchRegularExpression('/[–—@]|\bfree\b|\bteams?\b|see the /iu', $why, $where);

                    $requirement = $link['requirement'] ?? 'practice';
                    $this->assertContains($requirement, ['law', 'practice', 'optional'], $where);
                    if ($requirement === 'law') {
                        $laws++;
                        $host = (string) parse_url($link['source'] ?? '', PHP_URL_HOST);
                        $this->assertTrue(collect(self::OFFICIAL)->contains(fn (string $o): bool => $host === $o || str_ends_with($host, '.'.$o)), $where.' needs an official source');
                    }
                }
            }
        }
        $this->assertGreaterThan(0, $laws);
    }

    public function test_the_record_holds_what_the_library_states_and_can_be_rebuilt(): void
    {
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        TemplateDrafts::load(database_path('processes/templates_batch1_a.php'));
        $question = $this->question($this->person(), 'public', 'How do I get late customers to pay?');
        $question->forceFill(['seed_key' => 'late-customers', 'library' => [
            'processes' => ['invoicing-and-following-up'], 'solutions' => ['getting-paid-on-time'], 'platforms' => ['Dot.Finance'], 'related' => ['tax-invoice'],
        ]])->save();

        $this->artisan('knowledge:links')->assertSuccessful();
        $first = ContentLink::count();
        $this->artisan('knowledge:links')->assertSuccessful();
        $this->assertSame($first, ContentLink::count());

        foreach ([['answers', 'process', 'invoicing-and-following-up'], ['answers', 'guide', 'getting-paid-on-time'], ['uses', 'platform', 'finance'], ['related', 'question', 'tax-invoice']] as [$relation, $type, $key]) {
            $this->assertDatabaseHas('content_links', ['from_type' => 'question', 'from_key' => 'late-customers', 'relation' => $relation, 'to_type' => $type, 'to_key' => $key]);
        }
        $this->assertDatabaseHas('content_links', ['from_type' => 'guide', 'from_key' => 'getting-paid-on-time', 'relation' => 'supports', 'to_key' => 'invoicing-and-following-up']);
        $this->assertDatabaseHas('content_links', ['from_key' => 'registering-the-business', 'relation' => 'next', 'to_key' => 'filing-the-company-annual-return', 'requirement' => 'law']);
    }

    public function test_a_rebuild_keeps_what_a_moderator_added_and_took_away(): void
    {
        $record = app(LinkRecord::class);
        $record->rebuild();
        $link = ['from_type' => 'process', 'from_key' => 'registering-the-business', 'relation' => 'next', 'to_type' => 'process'];
        ContentLink::where([...$link, 'to_key' => 'opening-the-business-bank-account'])->firstOrFail()->update(['basis' => 'moderator', 'removed_at' => now()]);
        ContentLink::create([...$link, 'to_key' => 'getting-business-insurance', 'basis' => 'moderator', 'why' => 'Cover the business from the start.']);

        $record->rebuild();

        $this->assertNotNull(ContentLink::where([...$link, 'to_key' => 'opening-the-business-bank-account'])->sole()->removed_at);
        $this->assertSame('moderator', ContentLink::where([...$link, 'to_key' => 'getting-business-insurance'])->sole()->basis);
    }

    public function test_only_published_processes_are_read_from_the_record_in_the_stated_order(): void
    {
        User::factory()->create(['email' => (string) config('knowledge.official.email')]);
        foreach ((array) glob(database_path('processes/templates_batch*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
        $record = app(LinkRecord::class);
        $record->rebuild();
        $this->assertCount(0, $record->processes('registering-the-business', ContentLink::NEXT));

        ProcessTemplate::whereIn('slug', ['registering-for-income-tax-and-provisional-tax', 'opening-the-business-bank-account'])->update(['status' => ProcessTemplate::PUBLISHED]);
        $next = $record->processes('registering-the-business', ContentLink::NEXT);

        $this->assertSame(['opening-the-business-bank-account', 'registering-for-income-tax-and-provisional-tax'], $next->pluck('slug')->all());
        $this->assertStringContainsString('apart from your own', $next->first()->getRelation('link')->why);
    }
}
