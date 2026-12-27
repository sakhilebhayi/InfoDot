<?php

use App\Support\Processes\TemplateDrafts;
use Illuminate\Database\Migrations\Migration;

/**
 * Skills to business (owner brief 2026-12-26), electrical and technical: loads the ten new trades' processes into the review queue. A template that already exists is never
 * touched, and nothing here is public until a moderator publishes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The template tests load the files themselves.
        if (app()->environment('testing')) {
            return;
        }

        foreach ((array) glob(database_path('processes/industry_trade_*.php')) as $path) {
            TemplateDrafts::load((string) $path);
        }
    }

    public function down(): void
    {
        // Drafts in the review queue are content: a reviewer withdraws them, a rollback never deletes them.
    }
};
