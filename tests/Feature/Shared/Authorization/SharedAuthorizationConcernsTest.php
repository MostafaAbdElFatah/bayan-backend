<?php

declare(strict_types=1);

use App\Features\Answers\Models\Answer;
use App\Features\Categories\Models\Category;
use App\Features\Tags\Models\Tag;
use App\Features\Users\Models\User;
use App\Shared\Authorization\Concerns\ChecksResourceAvailability;
use App\Shared\Authorization\Concerns\ChecksResourceOwnership;
use App\Shared\Authorization\Concerns\ChecksUserPermissions;
use App\Shared\Authorization\Contracts\AuthorizableUser;
use App\Shared\Authorization\Contracts\OwnedResource;
use App\Shared\Enums\PermissionName;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

describe('ChecksUserPermissions', function (): void {
    it('handles guests, inactive users, empty permission lists, and unseeded permissions safely', function (): void {
        $harness = new class
        {
            use ChecksUserPermissions;

            public function active(?AuthorizableUser $user): bool
            {
                return $this->isActiveUser($user);
            }

            public function can(?AuthorizableUser $user, PermissionName $permission): bool
            {
                return $this->hasPermission($user, $permission);
            }

            /**
             * @param  array<int, PermissionName>  $permissions
             */
            public function canAny(?AuthorizableUser $user, array $permissions): bool
            {
                return $this->hasAnyPermission($user, $permissions);
            }
        };

        $unseededActiveUser = User::factory()->create();

        expect($harness->active(null))->toBeFalse();
        expect($harness->can(null, PermissionName::AnswersSubmit))->toBeFalse();
        expect($harness->canAny(null, [PermissionName::AnswersSubmit]))->toBeFalse();
        expect($harness->can($unseededActiveUser, PermissionName::AnswersSubmit))->toBeFalse();
        expect($harness->canAny($unseededActiveUser, []))->toBeFalse();

        $this->seed(RoleAndPermissionSeeder::class);

        $activeUser = User::factory()->create();
        $activeUser->givePermissionTo(PermissionName::AnswersPublish->value);

        $inactiveUser = User::factory()->inactive()->create();
        $inactiveUser->givePermissionTo(PermissionName::AnswersPublish->value);

        $softDeletedUser = User::factory()->create();
        $softDeletedUser->givePermissionTo(PermissionName::AnswersPublish->value);
        $softDeletedUser->delete();

        expect($harness->active($activeUser))->toBeTrue();
        expect($harness->active($inactiveUser))->toBeFalse();
        expect($harness->active($softDeletedUser))->toBeFalse();

        expect($harness->canAny($activeUser, [PermissionName::AnswersSubmit, PermissionName::AnswersPublish]))->toBeTrue();
        expect($harness->canAny($activeUser, [PermissionName::AnswersSubmit, PermissionName::AnswersModerate]))->toBeFalse();
        expect($harness->canAny($inactiveUser, [PermissionName::AnswersPublish]))->toBeFalse();
        expect($harness->canAny($softDeletedUser, [PermissionName::AnswersPublish]))->toBeFalse();
    });
});

describe('ChecksResourceOwnership', function (): void {
    it('prevents null-equals-null ownership matches on unpersisted models and matches persisted owners accurately', function (): void {
        $harness = new class
        {
            use ChecksResourceOwnership;

            public function owns(OwnedResource $resource, ?AuthorizableUser $user): bool
            {
                return $this->isOwnedBy($resource, $user);
            }
        };

        $unpersistedUser = User::factory()->make();
        $unpersistedAnswer = Answer::factory()->make(['user_id' => null]);

        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $answer = Answer::factory()->create(['user_id' => $owner->id]);

        expect($harness->owns($unpersistedAnswer, $unpersistedUser))->toBeFalse();
        expect($harness->owns($answer, null))->toBeFalse();
        expect($harness->owns($answer, $otherUser))->toBeFalse();
        expect($harness->owns($answer, $owner))->toBeTrue();
    });
});

describe('ChecksResourceAvailability', function (): void {
    it('distinguishes soft-deletable models, non-soft-deletable models, and null resources accurately', function (): void {
        $harness = new class
        {
            use ChecksResourceAvailability;

            public function deleted(Model $resource): bool
            {
                return $this->isSoftDeleted($resource);
            }

            public function available(?Model $resource): bool
            {
                return $this->isResourceAvailable($resource);
            }
        };

        $category = Category::factory()->create();
        $tag = Tag::factory()->create();
        $activeAnswer = Answer::factory()->create();
        $trashedAnswer = Answer::factory()->create();
        $trashedAnswer->delete();

        expect($harness->deleted($category))->toBeFalse();
        expect($harness->available($category))->toBeTrue();
        expect($harness->deleted($tag))->toBeFalse();
        expect($harness->available($tag))->toBeTrue();
        expect($harness->deleted($activeAnswer))->toBeFalse();
        expect($harness->available($activeAnswer))->toBeTrue();
        expect($harness->deleted($trashedAnswer))->toBeTrue();
        expect($harness->available($trashedAnswer))->toBeFalse();
        expect($harness->available(null))->toBeFalse();
    });
});
