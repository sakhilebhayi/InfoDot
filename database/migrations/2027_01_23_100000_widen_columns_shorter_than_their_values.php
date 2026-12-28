<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Five text columns were made shorter than a value the code writes to them. SQLite ignores a column's length, so the tests passed; MariaDB (the
 * live site) refuses the value, or cuts it short where the row is written with insertOrIgnore:
 *
 *   business_reports.status              "investigating" (13) in 12: opening an investigation from a report failed
 *   seminar_registrations.status         "pending_payment" (15) in 12: buying a seminar ticket would fail
 *   seminar_registrations.payment_status "partially_refunded" (18) in 16: a part refund would fail
 *   reward_outbox.event_id               "infodot.user.closed:" and a uuid (56) in 36: cut short (the payload that is sent was whole)
 *   participation_outbox.kind            "solution_improvement" (20) in 16: cut short (the payload that is sent was whole)
 *
 * Nothing is removed and no row changes. There is no way back down: a value stored since would no longer fit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_reports', function (Blueprint $table) {
            $table->string('status', 24)->default('open')->change();
        });
        Schema::table('seminar_registrations', function (Blueprint $table) {
            $table->string('status', 24)->default('registered')->change();
            $table->string('payment_status', 24)->default('free')->change();
        });
        Schema::table('reward_outbox', function (Blueprint $table) {
            $table->string('event_id', 100)->change();
        });
        Schema::table('participation_outbox', function (Blueprint $table) {
            $table->string('kind', 32)->change();
        });
    }

    public function down(): void {}
};
