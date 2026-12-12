<?php

namespace Tests\Feature;

use App\Support\OptionalVite;
use Illuminate\Foundation\Vite;
use Illuminate\Support\HtmlString;
use Tests\TestCase;

/** Refactoring Phase 4f: the two paths of OptionalVite the other tests do not reach. */
class OptionalVitePinTest extends TestCase
{
    private function vite(string $url, string $tags): void
    {
        $this->swap(Vite::class, new class($url, $tags) extends Vite
        {
            public function __construct(private string $url, private string $tags) {}

            public function asset($asset, $buildDirectory = null)
            {
                return $this->url;
            }

            public function withEntryPoints($entryPoints)
            {
                return $this;
            }

            public function toHtml()
            {
                return $this->tags;
            }

            public function __invoke($entrypoints, $buildDirectory = null)
            {
                return new HtmlString($this->tags);
            }
        });
        \Illuminate\Support\Facades\Vite::clearResolvedInstance();
    }

    public function test_a_built_file_gives_its_address_and_an_empty_answer_gives_none(): void
    {
        $this->vite('/build/assets/logo-abc.png', '');
        $this->assertSame('/build/assets/logo-abc.png', OptionalVite::asset('resources/img/brand/logo_white.png'));

        $this->vite('', '');
        $this->assertNull(OptionalVite::asset('resources/img/brand/logo_white.png'));
    }

    public function test_an_entry_the_build_holds_gives_its_tags(): void
    {
        $this->vite('', '<script type="module" src="/build/assets/motion.js"></script>');

        $this->assertSame('<script type="module" src="/build/assets/motion.js"></script>', OptionalVite::tags('resources/js/motion.js'));
    }
}
