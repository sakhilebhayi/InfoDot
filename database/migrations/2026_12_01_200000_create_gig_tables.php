<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R-76 P1: the gig board. An earner's own record (the 18+ declaration, the terms they accepted and where they are paid, of which InfoDot keeps
 * only Finance's recipient id and the last four digits), gigs, applications, an audit trail, ratings both ways, disputes, reports, blocks and the
 * payment events Dot.Finance sends. users.id is INT UNSIGNED (`increments`), so user references are too. Guarded so a re-run on a host that already has a table does nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('earner_profiles')) {
            Schema::create('earner_profiles', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id')->unique();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->timestamp('adult_confirmed_at');
                $table->string('terms_version', 16);
                $table->timestamp('terms_accepted_at');
                $table->unsignedBigInteger('payout_recipient_id')->nullable();
                $table->string('payout_last4', 4)->nullable();
                $table->string('payout_bank_code', 32)->nullable();
                $table->timestamp('payout_saved_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('gigs')) {
            Schema::create('gigs', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->foreignId('team_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('posted_by_user_id')->nullable();
                $table->foreign('posted_by_user_id')->references('id')->on('users')->nullOnDelete();
                $table->string('title', 120);
                $table->text('brief');
                $table->string('category', 32);
                $table->unsignedInteger('price_cents');
                $table->unsignedInteger('fee_cents');
                $table->string('currency', 3)->default('ZAR');
                $table->date('due_on');
                $table->string('status', 24)->index();
                $table->unsignedInteger('earner_user_id')->nullable();
                $table->foreign('earner_user_id')->references('id')->on('users')->nullOnDelete();
                $table->timestamp('chosen_at')->nullable();
                $table->string('payment_reference', 100)->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->text('delivery_note')->nullable();
                $table->string('delivery_link', 500)->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamp('auto_release_at')->nullable()->index();
                $table->text('change_request')->nullable();
                $table->unsignedTinyInteger('change_requests')->default(0);
                $table->timestamp('completed_at')->nullable();
                $table->string('completed_how', 16)->nullable();      // accepted, automatic, dispute
                $table->uuid('release_key')->nullable();
                $table->unsignedInteger('release_cents')->default(0);
                $table->timestamp('release_sent_at')->nullable();      // Finance took the release request
                $table->timestamp('release_failed_at')->nullable();    // Finance said the transfer failed (the earner updates their account)
                $table->timestamp('released_at')->nullable();          // Finance confirmed the transfer
                $table->uuid('refund_key')->nullable();
                $table->unsignedInteger('refund_cents')->default(0);
                $table->timestamp('refund_sent_at')->nullable();
                $table->timestamp('refunded_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamps();
                $table->index(['team_id', 'status']);
                $table->index(['earner_user_id', 'status']);
            });
        }

        if (! Schema::hasTable('gig_applications')) {
            Schema::create('gig_applications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('gig_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->text('pitch');
                $table->string('status', 16)->default('pending');      // pending, chosen, declined, withdrawn
                $table->timestamps();
                $table->unique(['gig_id', 'user_id']);
                $table->index(['user_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('gig_events')) {
            Schema::create('gig_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('gig_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('actor_user_id')->nullable();
                $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
                $table->string('type', 40);
                $table->json('detail')->nullable();
                $table->timestamp('created_at');
            });
        }

        if (! Schema::hasTable('gig_ratings')) {
            Schema::create('gig_ratings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('gig_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('rater_user_id')->nullable();
                $table->foreign('rater_user_id')->references('id')->on('users')->nullOnDelete();
                $table->string('direction', 24);                        // business_rates_earner, earner_rates_business
                $table->unsignedTinyInteger('score');
                $table->string('comment', 500)->nullable();
                $table->timestamps();
                $table->unique(['gig_id', 'direction']);
            });
        }

        if (! Schema::hasTable('gig_disputes')) {
            Schema::create('gig_disputes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('gig_id')->unique()->constrained()->cascadeOnDelete();
                $table->unsignedInteger('opened_by_user_id')->nullable();
                $table->foreign('opened_by_user_id')->references('id')->on('users')->nullOnDelete();
                $table->string('opened_by_side', 16);                   // business, earner
                $table->text('reason');
                $table->text('reply')->nullable();
                $table->string('status', 16)->default('open');          // open, decided
                $table->unsignedInteger('decided_by_user_id')->nullable();
                $table->foreign('decided_by_user_id')->references('id')->on('users')->nullOnDelete();
                $table->unsignedInteger('earner_cents')->nullable();
                $table->unsignedInteger('refund_cents')->nullable();
                $table->text('decision_note')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('gig_reports')) {
            Schema::create('gig_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('gig_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('reporter_user_id')->nullable();
                $table->foreign('reporter_user_id')->references('id')->on('users')->nullOnDelete();
                $table->string('about', 16);                            // gig, business, earner
                $table->text('reason');
                $table->string('status', 16)->default('open');          // open, actioned, dismissed
                $table->unsignedInteger('resolved_by_user_id')->nullable();
                $table->foreign('resolved_by_user_id')->references('id')->on('users')->nullOnDelete();
                $table->string('resolution_note', 500)->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('gig_blocks')) {
            Schema::create('gig_blocks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('team_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('blocked_by', 16);                       // business (the business blocked the earner), earner
                $table->timestamps();
                $table->unique(['team_id', 'user_id', 'blocked_by']);
            });
        }

        if (! Schema::hasTable('gig_payment_events')) {
            Schema::create('gig_payment_events', function (Blueprint $table) {
                $table->id();
                $table->uuid('event_id')->unique();
                $table->string('type', 32);
                $table->uuid('gig_ref');
                $table->unsignedInteger('amount_cents')->default(0);
                $table->string('key', 64)->nullable();
                $table->string('outcome', 32)->nullable();
                $table->timestamp('created_at');
            });
        }
    }

    public function down(): void
    {
        foreach (['gig_payment_events', 'gig_blocks', 'gig_reports', 'gig_disputes', 'gig_ratings', 'gig_events', 'gig_applications', 'gigs', 'earner_profiles'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
