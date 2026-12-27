<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(
            "CREATE INDEX IF NOT EXISTS question_translations_search_gin_idx ON question_translations USING GIN (to_tsvector('simple', coalesce(title, '') || ' ' || coalesce(body, '')))",
        );

        DB::statement(
            "CREATE INDEX IF NOT EXISTS answer_translations_search_gin_idx ON answer_translations USING GIN (to_tsvector('simple', coalesce(short_answer, '') || ' ' || coalesce(detailed_answer, '')))",
        );

        DB::statement(
            "CREATE INDEX IF NOT EXISTS tag_translations_search_gin_idx ON tag_translations USING GIN (to_tsvector('simple', coalesce(name, '')))",
        );

        DB::statement(
            "CREATE INDEX IF NOT EXISTS category_translations_search_gin_idx ON category_translations USING GIN (to_tsvector('simple', coalesce(name, '') || ' ' || coalesce(description, '')))",
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS category_translations_search_gin_idx');
        DB::statement('DROP INDEX IF EXISTS tag_translations_search_gin_idx');
        DB::statement('DROP INDEX IF EXISTS answer_translations_search_gin_idx');
        DB::statement('DROP INDEX IF EXISTS question_translations_search_gin_idx');
    }
};
