<?php

use App\Support\Earn\PackDrafts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * R-76 P4: Become a Dot partner (partners, the businesses they set up, and the commission on those businesses' paid licences), the
 * Sell what you know and partner feature rows, and the remaining five business packs as drafts for review. users.id is INT UNSIGNED.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('partner_profiles')) {
            Schema::create('partner_profiles', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id')->unique();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('code', 16)->unique();
                $table->timestamp('adult_confirmed_at');
                $table->string('terms_version', 16);
                $table->timestamp('terms_accepted_at');
                $table->unsignedBigInteger('payout_recipient_id')->nullable();
                $table->string('payout_last4', 4)->nullable();
                $table->timestamp('suspended_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('partner_businesses')) {
            Schema::create('partner_businesses', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('partner_user_id');
                $table->foreign('partner_user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreignId('team_id')->unique()->constrained()->cascadeOnDelete();
                $table->string('how', 16);                         // link, claimed
                $table->timestamp('first_paid_at')->nullable();
                $table->timestamp('ends_at')->nullable();          // commission stops after this
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('partner_commissions')) {
            Schema::create('partner_commissions', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->unsignedInteger('partner_user_id');
                $table->foreign('partner_user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('licence_batch_id')->nullable()->constrained('licence_batches')->nullOnDelete();
                $table->string('event_id', 64)->unique();          // the licence payment it came from
                $table->unsignedInteger('payment_minor');
                $table->unsignedInteger('commission_minor');
                $table->string('status', 16)->default('held')->index();   // held, payable, paying, paid, reversed
                $table->timestamp('hold_until');
                $table->uuid('payout_ref')->nullable()->index();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();
            });
        }

        foreach ([
            ['sell_what_you_know', 'Sell what you know', 'A path from helpful answers to paid seminars and Dot.Tutor, with the level needed to charge.'],
            ['partners', 'Become a Dot partner', 'People who set up local businesses on InfoDot earn a share of those businesses\' paid licences.'],
        ] as [$key, $name, $description]) {
            DB::table('platform_features')->insertOrIgnore(['platform_key' => 'infodot', 'key' => $key, 'name' => $name, 'description' => $description,
                'kind' => 'free', 'state' => 'development', 'created_at' => now(), 'updated_at' => now()]);
        }

        PackDrafts::load(database_path('earn/packs_next_five.php'));
    }

    public function down(): void
    {
        foreach (['partner_commissions', 'partner_businesses', 'partner_profiles'] as $name) {
            Schema::dropIfExists($name);
        }
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', ['sell_what_you_know', 'partners'])->delete();
    }
};
