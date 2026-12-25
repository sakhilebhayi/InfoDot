<?php

use App\Support\Processes\TemplateDrafts;
use Illuminate\Database\Migrations\Migration;

/**
 * Entertainment and creative industries library (owner brief, 2026-12-25), wave 1: one process for each kind of creative business. They
 * arrive in the review queue and are not published here. They carry no journey level on purpose: a level would put a film company's process
 * on every business's desk. A template that already exists is never touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The template tests load the files themselves.
        if (app()->environment('testing')) {
            return;
        }

        foreach ((array) glob(database_path('processes/industry_creative_*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
    }

    public function down(): void
    {
        // Drafts in the review queue are content: a reviewer withdraws them, a rollback never deletes them.
    }
};
