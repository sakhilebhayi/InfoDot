<?php

use App\Support\Processes\TemplateDrafts;
use Illuminate\Database\Migrations\Migration;

/**
 * Customer acquisition C6, first batch (owner brief 2026-12-27): eight more ways of finding customers in the review queue. Each is public only
 * once a moderator publishes it, and until then the page leaves it out.
 */
return new class extends Migration
{
    private const FILES = ['method_adverts_and_markets.php', 'method_larger_buyers_and_more.php'];

    public function up(): void
    {
        // The template tests load the files themselves.
        if (app()->environment('testing')) {
            return;
        }

        foreach (self::FILES as $file) {
            TemplateDrafts::load(database_path('processes/'.$file));
        }
    }

    public function down(): void
    {
        // Drafts in the review queue are content: a reviewer withdraws them, a rollback never deletes them.
    }
};
