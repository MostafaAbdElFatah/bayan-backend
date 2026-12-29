<?php

declare(strict_types=1);

use App\Features\Categories\Enums\CategoryType;
use App\Features\Users\Models\User;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\TextDirection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('creates RBAC, notifications, languages, and taxonomy tables and omits users.role', function (): void {
    $expectedTables = [
        'permissions',
        'roles',
        'model_has_permissions',
        'model_has_roles',
        'role_has_permissions',
        'notifications',
        'languages',
        'categories',
        'category_translations',
        'tags',
        'tag_translations',
    ];

    foreach ($expectedTables as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }

    expect(Schema::hasColumns('users', ['is_active', 'deleted_at']))->toBeTrue()
        ->and(Schema::hasColumn('users', 'role'))->toBeFalse();
});

it('defaults new users to active and non-deleted', function (): void {
    $user = User::factory()->create();

    $stored = DB::table('users')->where('id', $user->id)->first();

    expect((bool) $stored->is_active)->toBeTrue()
        ->and($stored->deleted_at)->toBeNull();
});

it('enforces unique name and guard_name on roles and permissions', function (string $table): void {
    DB::table($table)->insert([
        'name' => 'questions.moderate',
        'guard_name' => 'web',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table($table)->insert([
        'name' => 'questions.moderate',
        'guard_name' => 'web',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
})->with(['roles', 'permissions']);

it('enforces unique language codes and allows at most one default language', function (): void {
    $arabicId = DB::table('languages')->insertGetId([
        'code' => 'ar',
        'name' => 'Arabic',
        'is_active' => true,
        'is_default' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect((int) DB::table('languages')->where('id', $arabicId)->value('direction'))
        ->toBe(TextDirection::Rtl->value);

    expect(fn () => DB::table('languages')->insert([
        'code' => 'ar',
        'name' => 'Arabic Duplicate',
        'direction' => TextDirection::Rtl->value,
        'is_active' => true,
        'is_default' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    expect(fn () => DB::table('languages')->insert([
        'code' => 'en',
        'name' => 'English',
        'direction' => TextDirection::Ltr->value,
        'is_active' => true,
        'is_default' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    DB::table('languages')->insert([
        [
            'code' => 'en',
            'name' => 'English',
            'direction' => TextDirection::Ltr->value,
            'is_active' => true,
            'is_default' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'code' => 'fr',
            'name' => 'French',
            'direction' => TextDirection::Ltr->value,
            'is_active' => false,
            'is_default' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    expect(DB::table('languages')->count())->toBe(3);
});

it('enforces category slug uniqueness, child restrict, translation uniqueness, and cascade semantics', function (): void {
    $user = User::factory()->create();
    $languageId = DB::table('languages')->insertGetId([
        'code' => 'ar',
        'name' => 'Arabic',
        'direction' => TextDirection::Rtl->value,
        'is_active' => true,
        'is_default' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $parentId = DB::table('categories')->insertGetId([
        'parent_id' => null,
        'type' => CategoryType::Question->value,
        'slug' => 'aqeedah',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('categories')->insert([
        'parent_id' => null,
        'type' => CategoryType::Question->value,
        'slug' => 'aqeedah',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    $childId = DB::table('categories')->insertGetId([
        'parent_id' => $parentId,
        'type' => CategoryType::Question->value,
        'slug' => 'revelation',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('categories')->where('id', $parentId)->delete())
        ->toThrow(QueryException::class);

    $catTransId = DB::table('category_translations')->insertGetId([
        'category_id' => $childId,
        'language_id' => $languageId,
        'name' => 'Revelation',
        'description' => null,
        'translated_by' => $user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect((int) DB::table('category_translations')->where('id', $catTransId)->value('status'))
        ->toBe(ContentStatus::Approved->value);

    expect(fn () => DB::table('category_translations')->insert([
        'category_id' => $childId,
        'language_id' => $languageId,
        'name' => 'Duplicate',
        'description' => null,
        'status' => ContentStatus::Approved->value,
        'translated_by' => $user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    expect(fn () => DB::table('languages')->where('id', $languageId)->delete())
        ->toThrow(QueryException::class);

    expect(fn () => DB::table('users')->where('id', $user->id)->delete())
        ->toThrow(QueryException::class);

    DB::table('categories')->where('id', $childId)->delete();

    expect(DB::table('category_translations')->where('category_id', $childId)->count())->toBe(0);
});

it('enforces tag slug uniqueness, translation uniqueness, restrict, and cascade semantics', function (): void {
    $user = User::factory()->create();
    $languageId = DB::table('languages')->insertGetId([
        'code' => 'en',
        'name' => 'English',
        'direction' => TextDirection::Ltr->value,
        'is_active' => true,
        'is_default' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $tagId = DB::table('tags')->insertGetId([
        'slug' => 'epistemology',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('tags')->insert([
        'slug' => 'epistemology',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    $tagTransId = DB::table('tag_translations')->insertGetId([
        'tag_id' => $tagId,
        'language_id' => $languageId,
        'name' => 'Epistemology',
        'translated_by' => $user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect((int) DB::table('tag_translations')->where('id', $tagTransId)->value('status'))
        ->toBe(ContentStatus::Approved->value);

    expect(fn () => DB::table('tag_translations')->insert([
        'tag_id' => $tagId,
        'language_id' => $languageId,
        'name' => 'Epistemology Duplicate',
        'status' => ContentStatus::Approved->value,
        'translated_by' => $user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    expect(fn () => DB::table('languages')->where('id', $languageId)->delete())
        ->toThrow(QueryException::class);

    DB::table('tags')->where('id', $tagId)->delete();

    expect(DB::table('tag_translations')->where('tag_id', $tagId)->count())->toBe(0);
});

it('rolls back and reapplies Sub-Phase 2B migrations cleanly', function (): void {
    $migrationsToRollback = [
        'database/migrations/2026_12_26_000006_create_tags_tables.php',
        'database/migrations/2026_12_26_000005_create_categories_tables.php',
        'database/migrations/2026_12_26_000004_create_languages_table.php',
        'database/migrations/2026_12_26_000003_create_notifications_table.php',
        'database/migrations/2026_12_26_000001_create_permission_tables.php',
    ];

    foreach ($migrationsToRollback as $path) {
        $exitCode = Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]);
        expect($exitCode)->toBe(0);
    }

    expect(Schema::hasTable('permissions'))->toBeFalse()
        ->and(Schema::hasTable('roles'))->toBeFalse()
        ->and(Schema::hasTable('model_has_permissions'))->toBeFalse()
        ->and(Schema::hasTable('model_has_roles'))->toBeFalse()
        ->and(Schema::hasTable('role_has_permissions'))->toBeFalse()
        ->and(Schema::hasTable('notifications'))->toBeFalse()
        ->and(Schema::hasTable('languages'))->toBeFalse()
        ->and(Schema::hasTable('categories'))->toBeFalse()
        ->and(Schema::hasTable('category_translations'))->toBeFalse()
        ->and(Schema::hasTable('tags'))->toBeFalse()
        ->and(Schema::hasTable('tag_translations'))->toBeFalse();

    $migrateExitCode = Artisan::call('migrate', ['--force' => true]);

    expect($migrateExitCode)->toBe(0)
        ->and(Schema::hasTable('permissions'))->toBeTrue()
        ->and(Schema::hasTable('tags'))->toBeTrue()
        ->and(Schema::hasColumns('users', ['is_active', 'deleted_at']))->toBeTrue();
});
