<?php

use App\Support\Processes\TemplateDrafts;
use Illuminate\Database\Migrations\Migration;

/**
 * Business Operating System R3: the twelve processes the department audit found missing from the library. They arrive in the review queue
 * and are not published here: a moderator reads and publishes each one, and the three on retrenchment, employment equity and illness wait
 * for a labour lawyer first. A template that already exists is never touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The template tests load the files themselves.
        if (app()->environment('testing')) {
            return;
        }

        foreach ((array) glob(database_path('processes/templates_batch_13_*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
    }

    public function down(): void
    {
        // Drafts in the review queue are content: a reviewer withdraws them, a rollback never deletes them.
    }
};
