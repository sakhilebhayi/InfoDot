<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Business Operating System R7, part 1: customer support requests in the enquiry inbox. A priority, the time to answer by, and what the customer
 * said when asked whether it was solved; and, for each business, how long it gives itself to answer. Registered in development, so nothing
 * changes until an administrator makes it available.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enquiries', function (Blueprint $table) {
            // high | normal | low. Never shown to the customer, and neither is answer_by.
            $table->string('priority', 8)->default('normal');
            $table->dateTime('answer_by')->nullable();
            // Asked when the business marks it resolved. solved: yes, no, or null while there is no answer.
            $table->dateTime('solved_asked_at')->nullable();
            $table->boolean('solved')->nullable();
            $table->index(['team_id', 'answer_by']);
        });

        Schema::create('enquiry_answer_times', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->unique()->constrained()->cascadeOnDelete();
            // Hours for each priority; null when the business set none.
            $table->unsignedSmallInteger('high')->nullable();
            $table->unsignedSmallInteger('normal')->nullable();
            $table->unsignedSmallInteger('low')->nullable();
            $table->boolean('weekends')->default(true);
            $table->timestamps();
        });

        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot',
            'key' => 'customer_support',
            'name' => 'Customer support requests',
            'description' => 'Help requests in a business inbox get a priority and an answer-by time the business sets, late ones are listed, and the customer is asked whether it was solved.',
            'kind' => 'free',
            'state' => 'development',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'customer_support')->delete();
        Schema::dropIfExists('enquiry_answer_times');
        Schema::table('enquiries', function (Blueprint $table) {
            // MySQL may be using this index for the team_id foreign key only if no other fits; (team_id, status) does.
            $table->dropIndex(['team_id', 'answer_by']);
        });
        Schema::table('enquiries', fn (Blueprint $table) => $table->dropColumn(['priority', 'answer_by', 'solved_asked_at', 'solved']));
    }
};
