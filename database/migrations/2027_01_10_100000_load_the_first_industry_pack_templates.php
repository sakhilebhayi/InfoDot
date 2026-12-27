<?php

use App\Support\Processes\TemplateDrafts;
use Illuminate\Database\Migrations\Migration;

/**
 * Business Operating System R8: twelve processes for shops, restaurants and builders. They arrive in the review queue and are not published
 * here: a moderator reads and publishes each one, and the ones on food safety, site safety, wages and consumer law wait for a practitioner
 * first. A template that already exists is never touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The template tests load the files themselves.
        if (app()->environment('testing')) {
            return;
        }

        foreach ((array) glob(database_path('processes/templates_batch_14_*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
    }

    public function down(): void
    {
        // Drafts in the review queue are content: a reviewer withdraws them, a rollback never deletes them.
    }
};
