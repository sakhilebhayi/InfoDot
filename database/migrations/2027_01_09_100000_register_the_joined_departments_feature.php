<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Business Operating System R6: work passed from one department to the next, registered in development, so nothing changes until an administrator makes it available. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot',
            'key' => 'joined_departments',
            'name' => 'Joined departments',
            'description' => 'A process can be started from a customer enquiry, a supplier bill waits for the approval before it, and work sent to a Dot platform names its department.',
            'kind' => 'free',
            'state' => 'development',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'joined_departments')->delete();
    }
};
