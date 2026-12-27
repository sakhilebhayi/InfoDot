<?php

use App\Support\Processes\TemplateDrafts;
use Illuminate\Database\Migrations\Migration;

/**
 * Business journey, Phase A: the first twelve templates get the sections and step levels they were written without. Only a template still
 * waiting for its first review is filled, and only its empty sections: a template a reviewer has corrected, published or withdrawn is
 * left as it is, and its reviewer adds the new sections in the review editor. Nothing is published here.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The template tests load the files themselves.
        if (app()->environment('testing')) {
            return;
        }

        foreach ((array) glob(database_path('processes/templates_batch1_*.php')) as $path) {
            TemplateDrafts::fill((string) $path);
        }
    }

    public function down(): void
    {
        // The filled sections are content in the review queue: a reviewer changes them, a rollback never does.
    }
};
