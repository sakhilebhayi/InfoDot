<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Business navigation N2: one record of how the library's questions, guides, business processes and Dot platforms connect. It uses the keys
 * the content already has, so new content joins by being published. `php artisan knowledge:links` fills it, and every deploy runs that.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_links', function (Blueprint $table) {
            $table->id();
            $table->string('from_type', 12);
            $table->string('from_key', 150);
            $table->string('relation', 12);
            $table->string('to_type', 12);
            $table->string('to_key', 150);
            // Who stated it: the library's files, or a moderator. A rebuild replaces only what the files stated.
            $table->string('basis', 12)->default('file');
            $table->string('requirement', 12)->default('practice');
            $table->string('why')->nullable();
            $table->string('source_url')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            // A link a moderator took away. The row stays, so the next rebuild does not bring it back.
            $table->dateTime('removed_at')->nullable();
            $table->timestamps();
            $table->unique(['from_type', 'from_key', 'relation', 'to_type', 'to_key'], 'content_links_once');
            $table->index(['to_type', 'to_key', 'relation'], 'content_links_back');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_links');
    }
};
