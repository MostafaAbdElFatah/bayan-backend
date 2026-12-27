<?php

declare(strict_types=1);

use App\Features\Users\Models\User;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\VersionStatus;
use App\Shared\Traits\HasTranslations;
use App\Shared\Traits\HasVersions;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

describe('User model Spatie RBAC and status extensions', function (): void {
    beforeEach(function (): void {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    });

    it('defaults is_active to true and casts is_active and anonymized_at properly', function (): void {
        $user = User::factory()->create();
        $user->refresh();

        expect($user->is_active)->toBeTrue()
            ->and($user->isActive())->toBeTrue()
            ->and($user->anonymized_at)->toBeNull()
            ->and($user->isAnonymized())->toBeFalse();

        $anonymizedAt = CarbonImmutable::parse('2026-12-27 08:00:00');
        $user->update([
            'is_active' => false,
            'anonymized_at' => $anonymizedAt,
        ]);
        $user->refresh();

        expect($user->is_active)->toBeFalse()
            ->and($user->isActive())->toBeFalse()
            ->and($user->anonymized_at)->toBeInstanceOf(CarbonInterface::class)
            ->and($user->anonymized_at?->toDateTimeString())->toBe($anonymizedAt->toDateTimeString())
            ->and($user->isAnonymized())->toBeTrue();
    });

    it('supports Spatie role and permission assignment using the web guard', function (): void {
        $permission = Permission::create([
            'name' => PermissionName::QuestionsSubmit->value,
            'guard_name' => 'web',
        ]);
        $role = Role::create([
            'name' => RoleName::User->value,
            'guard_name' => 'web',
        ]);
        $role->givePermissionTo($permission);

        $user = User::factory()->create();
        $user->assignRole($role);

        expect($user->hasRole(RoleName::User->value))->toBeTrue()
            ->and($user->hasPermissionTo(PermissionName::QuestionsSubmit->value))->toBeTrue()
            ->and($user->roles)->toHaveCount(1);
    });
});

describe('HasTranslations trait', function (): void {
    beforeEach(function (): void {
        Schema::create('trait_test_entities', function (Blueprint $table): void {
            $table->id();
            $table->string('slug');
        });

        Schema::create('trait_test_translations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('entity_id');
            $table->unsignedBigInteger('language_id');
            $table->string('title');
            $table->string('status', 20);
        });
    });

    it('resolves translations via query and eager-loaded relation without extra queries', function (): void {
        $translationModel = new class extends Model
        {
            protected $table = 'trait_test_translations';

            public $timestamps = false;

            protected $guarded = [];

            /** @return array<string, string> */
            protected function casts(): array
            {
                return [
                    'status' => ContentStatus::class,
                ];
            }
        };

        $entityClass = new class extends Model
        {
            use HasTranslations;

            protected $table = 'trait_test_entities';

            public $timestamps = false;

            protected $guarded = [];

            /** @var class-string<Model> */
            public static string $translationClass;

            /** @return class-string<Model> */
            protected function translationModel(): string
            {
                return self::$translationClass;
            }

            protected function translationForeignKey(): string
            {
                return 'entity_id';
            }
        };

        $entityClass::$translationClass = $translationModel::class;

        $firstId = DB::table('trait_test_entities')->insertGetId(['slug' => 'first']);
        $secondId = DB::table('trait_test_entities')->insertGetId(['slug' => 'second']);

        DB::table('trait_test_translations')->insert([
            ['entity_id' => $firstId, 'language_id' => 1, 'title' => 'Arabic approved', 'status' => ContentStatus::Approved->value],
            ['entity_id' => $firstId, 'language_id' => 2, 'title' => 'English pending', 'status' => ContentStatus::Pending->value],
            ['entity_id' => $secondId, 'language_id' => 1, 'title' => 'Arabic pending', 'status' => ContentStatus::Pending->value],
        ]);

        /** @var Model&object $first */
        $first = $entityClass::query()->findOrFail($firstId);

        expect($first->translationForLanguage(2)?->getAttribute('title'))->toBe('English pending')
            ->and($first->approvedTranslationForLanguage(1)?->getAttribute('title'))->toBe('Arabic approved')
            ->and($first->approvedTranslationForLanguage(2))->toBeNull();

        $matchingIds = $entityClass::query()
            ->withApprovedTranslationForLanguage(1)
            ->pluck('id')
            ->all();

        expect($matchingIds)->toBe([$firstId]);

        $loaded = $entityClass::query()->with('translations')->findOrFail($firstId);

        DB::enableQueryLog();
        DB::flushQueryLog();

        expect($loaded->translationForLanguage(2)?->getAttribute('title'))->toBe('English pending')
            ->and($loaded->approvedTranslationForLanguage(1)?->getAttribute('title'))->toBe('Arabic approved')
            ->and($loaded->approvedTranslationForLanguage(2))->toBeNull()
            ->and(DB::getQueryLog())->toBe([]);

        DB::disableQueryLog();
    });
});

describe('HasVersions trait', function (): void {
    beforeEach(function (): void {
        Schema::create('trait_test_versionables', function (Blueprint $table): void {
            $table->id();
            $table->string('label');
        });

        Schema::create('trait_test_versions', function (Blueprint $table): void {
            $table->id();
            $table->string('versionable_type');
            $table->unsignedBigInteger('versionable_id');
            $table->unsignedInteger('version_number');
            $table->string('status', 20);
        });
    });

    it('returns all versions, latest version, latest approved version, and pending versions', function (): void {
        $versionModel = new class extends Model
        {
            protected $table = 'trait_test_versions';

            public $timestamps = false;

            protected $guarded = [];
        };

        $versionable = new class extends Model
        {
            use HasVersions;

            protected $table = 'trait_test_versionables';

            public $timestamps = false;

            protected $guarded = [];

            /** @var class-string<Model> */
            public static string $versionClass;

            /** @return class-string<Model> */
            protected function versionModel(): string
            {
                return self::$versionClass;
            }
        };

        $versionable::$versionClass = $versionModel::class;
        $previousMorphMap = Relation::$morphMap;

        Relation::enforceMorphMap([
            ...$previousMorphMap,
            'trait_test_versionable' => $versionable::class,
        ]);

        try {
            $entityId = DB::table('trait_test_versionables')->insertGetId(['label' => 'sample']);
            $entity = $versionable::query()->findOrFail($entityId);

            $entity->versions()->createMany([
                ['version_number' => 1, 'status' => VersionStatus::Approved->value],
                ['version_number' => 2, 'status' => VersionStatus::Approved->value],
                ['version_number' => 3, 'status' => VersionStatus::Pending->value],
                ['version_number' => 4, 'status' => VersionStatus::Rejected->value],
            ]);

            expect($entity->versions)->toHaveCount(4)
                ->and($entity->latestVersion?->getAttribute('version_number'))->toBe(4)
                ->and($entity->latestApprovedVersion?->getAttribute('version_number'))->toBe(2)
                ->and($entity->pendingVersions()->pluck('version_number')->all())->toBe([3]);
        } finally {
            Relation::morphMap($previousMorphMap, merge: false);
        }
    });
});
