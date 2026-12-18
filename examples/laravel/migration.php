<?php

/*
 * Laravel migration example: creates the chatbot tables.
 *
 * Copy to database/migrations/2026_01_01_000000_create_chatbot_tables.php.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Juksgraphic\ChatBot\Storage\PdoSchema;

return new class extends Migration
{
    /**
     * Create the tables.
     *
     * @return void
     */
    public function up(): void
    {
        (new PdoSchema(DB::connection()->getPdo()))->create();
    }

    /**
     * Drop the tables.
     *
     * @return void
     */
    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS chatbot_answers');
        DB::statement('DROP TABLE IF EXISTS chatbot_conversations');
    }
};
