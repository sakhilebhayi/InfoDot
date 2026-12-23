<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Business Growth Digest D2 (owner brief and decisions 2026-12-15): consent. Nobody is enrolled: a person is a reader only after they
 * opt in (POPIA section 69). `digest_opted_in_at` is null for anyone who has not, or who unsubscribed. `digest_email` and
 * `digest_in_app` are how they chose to get it. `digest_asked_at` records that InfoDot asked once (at sign-up or by the invitation on
 * the business home), so it does not ask again. Every change is kept in `digest_consents` as the record of what was agreed, when and where.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('digest_opted_in_at')->nullable();
            $table->boolean('digest_email')->default(true);
            $table->boolean('digest_in_app')->default(true);
            $table->timestamp('digest_asked_at')->nullable();
        });

        Schema::create('digest_consents', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('action', 12);
            $table->string('source', 16);
            $table->boolean('email')->default(false);
            $table->boolean('in_app')->default(false);
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('digest_consents');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['digest_opted_in_at', 'digest_email', 'digest_in_app', 'digest_asked_at']);
        });
    }
};
