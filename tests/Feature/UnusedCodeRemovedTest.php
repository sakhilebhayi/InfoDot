<?php

namespace Tests\Feature;

use App\Models\Associates;
use App\Models\File;
use App\Models\Like;
use App\Models\Obj;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Owner request: remove the unused code the Phase 4 and 5 reviews reported. Each piece here had no caller in the
 * application and was either broken or meant nothing for its model, so it was removed rather than kept.
 */
class UnusedCodeRemovedTest extends TestCase
{
    public function test_the_unused_model_methods_are_gone(): void
    {
        // belongsToMany on a link table that does not exist: calling it threw.
        $this->assertFalse(method_exists(Associates::class, 'user'));
        // Never called; labelled petabytes "pd".
        $this->assertFalse(method_exists(File::class, 'sizeForHumans'));
        // Likes are not threaded: these were copied from comments.
        $this->assertFalse(method_exists(Like::class, 'scopeParent'));
        $this->assertFalse(method_exists(Like::class, 'children'));
        // The trait's only scope was never called and threw when nobody was signed in.
        $this->assertFalse(trait_exists('App\Models\Traits\RelatesToTeams'));
        $this->assertNotContains('App\Models\Traits\RelatesToTeams', class_uses(Obj::class));
    }

    public function test_the_unused_class_command_and_views_are_gone(): void
    {
        $this->assertFalse(class_exists('App\Support\Broadcasting\WebsocketStrategy'));
        $this->assertArrayNotHasKey('inspire', Artisan::all());

        foreach (['form/file', 'form/password', 'form/time', 'ix/skeleton', 'progress/ring', 'progress/steps'] as $component) {
            $this->assertFileDoesNotExist(resource_path("views/components/$component.blade.php"));
        }
        $this->assertFileDoesNotExist(resource_path('views/vendor/jetstream/components/welcome.blade.php'));
    }
}
