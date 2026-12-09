<?php

use App\Support\Processes\TemplateDrafts;
use Illuminate\Database\Migrations\Migration;

/**
 * Business journey, Phase B, batch B5: the first eleven Manage templates (money every month and every year), written in the full Phase A shape. They
 * arrive in the review queue and are not published here: a moderator reads and publishes each one. A template that already exists is
 * never touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The template tests load the files themselves.
        if (app()->environment('testing')) {
            return;
        }

        foreach ((array) glob(database_path('processes/templates_batch6_*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
    }

    public function down(): void
    {
        // Drafts in the review queue are content: a reviewer withdraws them, a rollback never deletes them.
    }
};
