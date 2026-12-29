<?php

declare(strict_types=1);

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Categories\Enums\CategoryType;
use App\Features\Users\Models\User;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\TextDirection;
use App\Shared\Enums\VersionStatus;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seed a minimal language row for constraint tests.
 */
function insertTestLanguage(string $code = 'ar', bool $isDefault = true): int
{
    return DB::table('languages')->insertGetId([
        'code' => $code,
        'name' => strtoupper($code),
        'direction' => ($code === 'ar' ? TextDirection::Rtl : TextDirection::Ltr)->value,
        'is_active' => true,
        'is_default' => $isDefault,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * Seed a minimal question row for constraint tests.
 */
function insertTestQuestion(int $userId): int
{
    return DB::table('questions')->insertGetId([
        'user_id' => $userId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('creates all Q&A, methodology, comment, pivot, and versioning tables', function (): void {
    $expectedTables = [
        'questions',
        'question_translations',
        'answers',
        'answer_translations',
        'response_methodology_steps',
        'response_methodology_step_translations',
        'comments',
        'categorizables',
        'question_tags',
        'related_questions',
        'versions',
        'version_comments',
    ];

    foreach ($expectedTables as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }

    expect(Schema::hasColumn('questions', 'deleted_at'))->toBeTrue()
        ->and(Schema::hasColumn('answers', 'deleted_at'))->toBeTrue()
        ->and(Schema::hasColumn('comments', 'deleted_at'))->toBeTrue()
        ->and(Schema::hasColumn('versions', 'updated_at'))->toBeFalse();
});

it('enforces question, answer, and methodology translation uniqueness and restrict foreign keys', function (): void {
    $user = User::factory()->create();
    $languageId = insertTestLanguage();
    $questionId = insertTestQuestion($user->id);

    $question = DB::table('questions')->where('id', $questionId)->first();
    expect((int) $question->status)->toBe(ContentStatus::Pending->value);

    DB::table('question_translations')->insert([
        'question_id' => $questionId,
        'language_id' => $languageId,
        'title' => 'First title',
        'body' => 'First body',
        'translated_by' => $user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('question_translations')->insert([
        'question_id' => $questionId,
        'language_id' => $languageId,
        'title' => 'Duplicate title',
        'body' => 'Duplicate body',
        'translated_by' => $user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    $answerId = DB::table('answers')->insertGetId([
        'question_id' => $questionId,
        'user_id' => $user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect((int) DB::table('answers')->where('id', $answerId)->value('status'))->toBe(ContentStatus::Pending->value);

    expect(fn () => DB::table('questions')->where('id', $questionId)->delete())
        ->toThrow(QueryException::class);

    DB::table('answer_translations')->insert([
        'answer_id' => $answerId,
        'language_id' => $languageId,
        'short_answer' => 'Short',
        'detailed_answer' => 'Detailed',
        'translated_by' => $user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('answer_translations')->insert([
        'answer_id' => $answerId,
        'language_id' => $languageId,
        'short_answer' => 'Short duplicate',
        'detailed_answer' => 'Detailed duplicate',
        'translated_by' => $user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    $stepId = DB::table('response_methodology_steps')->insertGetId([
        'answer_id' => $answerId,
        'methodology_type' => MethodologyType::Descriptive->value,
        'step_order' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('response_methodology_steps')->insert([
        'answer_id' => $answerId,
        'methodology_type' => MethodologyType::Experimental->value,
        'step_order' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    DB::table('response_methodology_step_translations')->insert([
        'step_id' => $stepId,
        'language_id' => $languageId,
        'name' => 'Step One',
        'description' => 'Step description',
        'translated_by' => $user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('response_methodology_step_translations')->insert([
        'step_id' => $stepId,
        'language_id' => $languageId,
        'name' => 'Duplicate step',
        'description' => 'Duplicate description',
        'translated_by' => $user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    expect(fn () => DB::table('answers')->where('id', $answerId)->delete())
        ->toThrow(QueryException::class);

    expect(fn () => DB::table('response_methodology_steps')->where('id', $stepId)->delete())
        ->toThrow(QueryException::class);
});

it('enforces comments.language_code foreign key restrict on delete and cascade on update', function (): void {
    $user = User::factory()->create();
    $languageId = insertTestLanguage('ar');
    $questionId = insertTestQuestion($user->id);

    $commentId = DB::table('comments')->insertGetId([
        'question_id' => $questionId,
        'user_id' => $user->id,
        'language_code' => 'ar',
        'body' => 'A thoughtful comment.',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('comments')->insert([
        'question_id' => $questionId,
        'user_id' => $user->id,
        'language_code' => 'zz',
        'body' => 'Invalid language.',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    expect(fn () => DB::table('languages')->where('id', $languageId)->delete())
        ->toThrow(QueryException::class);

    DB::table('languages')->where('id', $languageId)->update(['code' => 'ar-EG']);

    expect(DB::table('comments')->where('id', $commentId)->value('language_code'))->toBe('ar-EG');
});

it('enforces pivot composite keys, cascades, and related_questions ordered pair check', function (): void {
    $user = User::factory()->create();
    $firstQuestionId = insertTestQuestion($user->id);
    $secondQuestionId = insertTestQuestion($user->id);
    $lowerId = min($firstQuestionId, $secondQuestionId);
    $higherId = max($firstQuestionId, $secondQuestionId);

    $categoryId = DB::table('categories')->insertGetId([
        'parent_id' => null,
        'type' => CategoryType::Question->value,
        'slug' => 'philosophy',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('categorizables')->insert([
        'categorizable_type' => 'question',
        'categorizable_id' => $lowerId,
        'category_id' => $categoryId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('categorizables')->insert([
        'categorizable_type' => 'question',
        'categorizable_id' => $lowerId,
        'category_id' => $categoryId,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    DB::table('categories')->where('id', $categoryId)->delete();
    expect(DB::table('categorizables')->count())->toBe(0);

    $tagId = DB::table('tags')->insertGetId([
        'slug' => 'logic',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('question_tags')->insert([
        'question_id' => $lowerId,
        'tag_id' => $tagId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('tags')->where('id', $tagId)->delete();
    expect(DB::table('question_tags')->count())->toBe(0);

    expect(fn () => DB::table('related_questions')->insert([
        'question_id' => $lowerId,
        'related_question_id' => $lowerId,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    expect(fn () => DB::table('related_questions')->insert([
        'question_id' => $higherId,
        'related_question_id' => $lowerId,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    DB::table('related_questions')->insert([
        'question_id' => $lowerId,
        'related_question_id' => $higherId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('related_questions')->insert([
        'question_id' => $lowerId,
        'related_question_id' => $higherId,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    expect(DB::table('related_questions')->count())->toBe(1);
});

it('enforces version sequence uniqueness, self-FK restrict, and version_comments restrict', function (): void {
    $user = User::factory()->create();
    $questionId = insertTestQuestion($user->id);

    $versionOneId = DB::table('versions')->insertGetId([
        'versionable_type' => 'question',
        'versionable_id' => $questionId,
        'version_number' => 1,
        'base_version_id' => null,
        'snapshot' => json_encode(['category_ids' => [], 'tag_ids' => []]),
        'status' => VersionStatus::Approved->value,
        'submitted_by' => $user->id,
    ]);

    expect(fn () => DB::table('versions')->insert([
        'versionable_type' => 'question',
        'versionable_id' => $questionId,
        'version_number' => 1,
        'base_version_id' => null,
        'snapshot' => json_encode(['category_ids' => [1], 'tag_ids' => []]),
        'status' => VersionStatus::Pending->value,
        'submitted_by' => $user->id,
    ]))->toThrow(QueryException::class);

    $versionTwoId = DB::table('versions')->insertGetId([
        'versionable_type' => 'question',
        'versionable_id' => $questionId,
        'version_number' => 2,
        'base_version_id' => $versionOneId,
        'snapshot' => json_encode(['category_ids' => [1], 'tag_ids' => []]),
        'submitted_by' => $user->id,
    ]);

    expect((int) DB::table('versions')->where('id', $versionTwoId)->value('status'))->toBe(VersionStatus::Pending->value);

    expect(fn () => DB::table('versions')->where('id', $versionOneId)->delete())
        ->toThrow(QueryException::class);

    DB::table('version_comments')->insert([
        'version_id' => $versionTwoId,
        'user_id' => $user->id,
        'body' => 'Needs more sources.',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect((int) DB::table('version_comments')->value('comment_type'))->toBe(VersionCommentType::General->value);

    expect(fn () => DB::table('versions')->where('id', $versionTwoId)->delete())
        ->toThrow(QueryException::class);
});

it('rolls back and reapplies Sub-Phase 2C migrations cleanly', function (): void {
    $migrationsToRollback = [
        'database/migrations/2026_12_26_000013_add_postgresql_gin_search_indexes.php',
        'database/migrations/2026_12_26_000012_create_versions_tables.php',
        'database/migrations/2026_12_26_000011_create_taxonomy_and_related_pivots_tables.php',
        'database/migrations/2026_12_26_000010_create_comments_table.php',
        'database/migrations/2026_12_26_000009_create_response_methodology_steps_tables.php',
        'database/migrations/2026_12_26_000008_create_answers_tables.php',
        'database/migrations/2026_12_26_000007_create_questions_tables.php',
    ];

    foreach ($migrationsToRollback as $path) {
        $exitCode = Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]);
        expect($exitCode)->toBe(0);
    }

    expect(Schema::hasTable('questions'))->toBeFalse()
        ->and(Schema::hasTable('question_translations'))->toBeFalse()
        ->and(Schema::hasTable('answers'))->toBeFalse()
        ->and(Schema::hasTable('answer_translations'))->toBeFalse()
        ->and(Schema::hasTable('response_methodology_steps'))->toBeFalse()
        ->and(Schema::hasTable('response_methodology_step_translations'))->toBeFalse()
        ->and(Schema::hasTable('comments'))->toBeFalse()
        ->and(Schema::hasTable('categorizables'))->toBeFalse()
        ->and(Schema::hasTable('question_tags'))->toBeFalse()
        ->and(Schema::hasTable('related_questions'))->toBeFalse()
        ->and(Schema::hasTable('versions'))->toBeFalse()
        ->and(Schema::hasTable('version_comments'))->toBeFalse();

    $migrateExitCode = Artisan::call('migrate', ['--force' => true]);

    expect($migrateExitCode)->toBe(0)
        ->and(Schema::hasTable('questions'))->toBeTrue()
        ->and(Schema::hasTable('versions'))->toBeTrue()
        ->and(Schema::hasTable('version_comments'))->toBeTrue();
});
