<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Commercial readiness C6, the admin money view.
 *
 * `platform_payment_confirmations.test_mode`: true when the payment was confirmed while InfoDot was not in live mode (or Finance said it
 * was a test). Test payments are listed and marked, never counted as money received. Rows confirmed before this column existed stay
 * null ("not marked"); nothing is rewritten.
 *
 * `payment_event_refusals`: a signed event from Dot.Finance that InfoDot refused (malformed, unknown company or batch, or not matching what
 * was sold), so the webhook's health can be read in admin instead of only in the log. It holds the event id, kind, type and reason only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('platform_payment_confirmations', 'test_mode')) {
            Schema::table('platform_payment_confirmations', function (Blueprint $table) {
                $table->boolean('test_mode')->nullable();
            });
        }

        if (! Schema::hasTable('payment_event_refusals')) {
            Schema::create('payment_event_refusals', function (Blueprint $table) {
                $table->id();
                $table->string('event_id', 100)->nullable();
                $table->string('kind', 20);
                $table->string('type', 20)->nullable();
                $table->string('reason', 200);
                $table->timestamp('created_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_event_refusals');

        if (Schema::hasColumn('platform_payment_confirmations', 'test_mode')) {
            Schema::table('platform_payment_confirmations', function (Blueprint $table) {
                $table->dropColumn('test_mode');
            });
        }
    }
};
