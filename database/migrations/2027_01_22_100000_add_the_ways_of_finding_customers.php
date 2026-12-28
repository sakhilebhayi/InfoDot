<?php

use App\Support\Processes\CustomerMethods;
use App\Support\Processes\TemplateDrafts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Customer acquisition C1 (owner brief 2026-12-27): four more sections on a process (examples, words to use, what to do when it is not
 * working, how to do it better), the first ways of finding customers in the review queue, and the switch for the page that lists them.
 * The columns are empty for every process there is, the page is off, and a way is public only once a moderator publishes it.
 */
return new class extends Migration
{
    private const TABLES = ['process_templates', 'business_process_versions'];

    private const COLUMNS = ['examples', 'scripts', 'troubleshooting', 'improvement'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                foreach (self::COLUMNS as $column) {
                    $table->text($column)->nullable();
                }
            });
        }

        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot', 'key' => 'find_customers', 'name' => 'Find your customers',
            'description' => 'A page with the ways a business can find customers. Each opens the process that says how to do it.',
            'kind' => 'free', 'state' => 'development', 'created_at' => now(), 'updated_at' => now(),
        ]);

        // The template tests load the files themselves.
        if (app()->environment('testing')) {
            return;
        }

        foreach ((array) glob(database_path(CustomerMethods::FILES)) as $path) {
            TemplateDrafts::load((string) $path);
        }
    }

    public function down(): void
    {
        // Drafts in the review queue are content: a reviewer withdraws them, a rollback never deletes them.
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'find_customers')->delete();

        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
        }
    }
};
