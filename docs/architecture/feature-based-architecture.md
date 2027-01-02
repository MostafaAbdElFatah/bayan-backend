# Feature-Based Architecture Reference Guide

**Status**: Active (`002-feature-based-architecture`, Constitution `v2.0.0` Principle I)

This guide defines the structural layout, ownership boundaries, dependency rules, and day-to-day workflows for `bayan-backend`.

## 1. Directory Layout

Composer retains a single `"App\\": "app/"` PSR-4 root. Every PHP class under `app/` lives in exactly one of three top-level namespaces, and standard Laravel roots remain in their conventional locations.

```text
app/
├── Features/
│   ├── Answers/          # Answer, AnswerTranslation, ResponseMethodologyStep, MethodologyType, actions, rules, policies, resources, controllers
│   ├── Auth/             # Fortify actions, SecurityController, Spatie Role & Permission governance actions, policies, requests, resources, controllers
│   ├── Categories/       # Category, CategoryTranslation, Categorizable, CategoryType, observers, rules, actions, policies, resources, controllers
│   ├── Comments/         # Comment, actions, policy, requests, resource, controllers
│   ├── Dbml/             # Local-only DBML schema inspection studio (EnsureLocalDbmlEnvironment, DbmlStudioController, DatabaseSchemaToDbmlService)
│   ├── Languages/        # Language, observer, single-default governance actions, exceptions, policy, requests, resources, controllers
│   ├── Questions/        # Question, QuestionTranslation, RelatedQuestion, 4-vector SearchKnowledgeBaseService, actions, policies, resources, controllers
│   ├── Tags/             # Tag, TagTranslation, QuestionTag, observers, actions, policy, requests, resources, controllers
│   ├── Users/            # User (HasRoles, SoftDeletes, isActive, isAnonymized), ProfileController, user governance actions, policy, requests, resources
│   └── Versioning/       # Version, VersionComment, VersionSnapshotSchema, VersionDiffService, PromoteVersionSnapshotService, moderation controllers & notifications
├── Providers/
│   ├── AppServiceProvider.php
│   ├── FortifyServiceProvider.php
│   └── TelescopeServiceProvider.php
└── Shared/
    ├── Authorization/    # AuthorizableUser & OwnedResource contracts + reusable policy authorization concerns
    ├── Controllers/      # Controller (abstract base)
    ├── Data/             # UserSharedDataResolver (shared Inertia auth & RBAC user payload)
    ├── Enums/            # ContentStatus, PermissionName, RateLimiterType, RoleName, TextDirection, VersionStatus
    ├── Exceptions/       # DomainHttpException (base domain conflict/validation HTTP exception)
    ├── Localization/     # ActiveLanguageResolver, AvailableLanguageProvider, TranslationService
    ├── Middleware/       # EnsureUserIsActive, HandleAppearance, HandleInertiaRequests, ResolveActiveLanguage
    ├── Resources/        # LocalizedJsonResource & ResolvesApprovedTranslations concern
    ├── Services/         # ActiveLanguageResolver (request attribute reader), FeaturePageViewFinder, PaginationResolver
    └── Traits/           # HasLocalizedEnum, HasTranslations, HasVersions, PasswordValidationRules
```

Standard framework roots retained unchanged:

- `bootstrap/`, `config/`, `database/{factories,migrations,seeders}/`, `lang/{en,ar}/`, `routes/`, `resources/js/`, `tests/{Architecture,Feature,Unit}/`
- See [Frontend Feature-Based Architecture Guide](frontend-architecture.md) for `resources/js/` `features/` & `shared/` boundaries, import rules, and Inertia page resolution.
- See [Application Localization Guide](localization.md) for domain translation file conventions, locale resolution precedence, and fallback rules.

**Zero empty directories**: Do not create placeholder feature folders or unused sub-layer directories. Create a directory only when adding its first concrete class. `tests/Architecture/LayerArchitectureTest.php` enforces this invariant under `app/`.

## 2. Domain Ownership Catalog

Every business component belongs to exactly one authoritative boundary:

| Boundary                  | Status | Owned Responsibilities & Active Components                                                                                                                                                                                                                                                                                                                                                                                                                 |
| :------------------------ | :----- | :--------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `App\Shared`              | Active | Abstract base `Controller`, global middleware (`HandleAppearance`, `HandleInertiaRequests`, `ResolveActiveLanguage`, `EnsureUserIsActive`), cross-cutting enums (`RateLimiterType`, `RoleName`, `PermissionName`, `TextDirection`, `ContentStatus`, `VersionStatus`), authorization contracts/concerns, `DomainHttpException`, localization services, `LocalizedJsonResource`, `FeaturePageViewFinder`, `PaginationResolver`, and shared traits.           |
| `App\Providers`           | Active | Top-level bootstrap providers: `AppServiceProvider`, `FortifyServiceProvider`, and local/testing `TelescopeServiceProvider`.                                                                                                                                                                                                                                                                                                                               |
| `App\Features\Users`      | Active | `User` model (`isActive()`, `isAnonymized()`), `ProfileController`, `ProfileUpdateRequest`, `ProfileDeleteRequest`, `ProfileValidationRules`, `UpdateUserStatus`, `DeactivateOrAnonymizeUser`, `SyncUserAuthorization`, `UserPolicy`, `AdminUserResource`, `UserGovernanceQueryService`, `UserManagementController`, and `AdminUserController`.                                                                                                            |
| `App\Features\Auth`       | Active | `CreateNewUser`, `ResetUserPassword`, `SecurityController`, `PasswordUpdateRequest`, `TwoFactorAuthenticationRequest`, `CreateCustomRole`, `UpdateRolePermissions`, `DeleteCustomRole`, `RolePolicy`, `RoleResource`, `PermissionResource`, `RoleGovernanceQueryService`, `AdminRoleController`, `AdminPermissionController`, `RoleManagementController`, `SystemRoleProtectedException`, and `LastSuperAdminProtectedException`.                          |
| `App\Features\Languages`  | Active | `Language`, `LanguageObserver`, `CreateLanguage`, `UpdateLanguage`, `SetDefaultLanguage`, `DeleteLanguage`, `LanguagePolicy`, `LanguageResource`, `AdminLanguageResource`, `LanguageController`, `AdminLanguageController`, `DefaultLanguageProtectedException`, and `LanguageInUseConflictException`.                                                                                                                                                     |
| `App\Features\Categories` | Active | `Category`, `CategoryTranslation`, `Categorizable`, `CategoryType`, `CategoryObserver`, `CategoryTranslationObserver`, `CreateCategory`, `UpdateCategory`, `DeleteCategory`, `NoCategoryParentCycle`, `MatchingCategoryType`, `CategoryHasChildrenConflictException`, `CategoryPolicy`, `CategoryResource`, `AdminCategoryResource`, `TaxonomyGovernanceOverviewService`, `CategoryController`, `AdminCategoryController`, `TaxonomyManagementController`. |
| `App\Features\Tags`       | Active | `Tag`, `TagTranslation`, `QuestionTag`, `TagObserver`, `TagTranslationObserver`, `CreateTag`, `UpdateTag`, `DeleteTag`, `TagPolicy`, `TagResource`, `AdminTagResource`, `TagController`, and `AdminTagController`.                                                                                                                                                                                                                                         |
| `App\Features\Questions`  | Active | `Question`, `QuestionTranslation`, `RelatedQuestion`, `SearchFilterData`, `SearchKnowledgeBaseService`, `PublishedQuestionDetailService`, `QuestionLanguageDetectorService`, `SubmitQuestion`, `ApproveQuestion`, `RejectQuestion`, `SoftDeleteQuestion`, `SyncRelatedQuestions`, `QuestionHasAnswersDeletionException`, `QuestionPolicy`, `QuestionSummaryResource`, `QuestionDetailResource`, and question/search controllers.                           |
| `App\Features\Answers`    | Active | `Answer`, `AnswerTranslation`, `ResponseMethodologyStep`, `ResponseMethodologyStepTranslation`, `MethodologyType`, `DistinctMethodologyStepOrder`, `EnsureAnswerPublishableService`, `UnpublishableAnswerException`, `SubmitAnswer`, `PublishOfficialAnswer`, `ApproveAnswer`, `RejectAnswer`, `SoftDeleteAnswer`, `AnswerPolicy`, `AnswerResource`, `MethodologyStepResource`, `StoreAnswerRequest`, and answer controllers.                              |
| `App\Features\Comments`   | Active | `Comment`, `CreateComment`, `UpdateComment`, `SoftDeleteComment`, `CommentPolicy`, `CommentResource`, `StoreCommentRequest`, `UpdateCommentRequest`, `CommentController`, and `ContributorCommentController`.                                                                                                                                                                                                                                              |
| `App\Features\Versioning` | Active | `Version`, `VersionComment`, `VersionCommentType`, `VersionDiffData`, `VersionSnapshotSchema`, `VersionDiffService`, `PromoteVersionSnapshotService`, `VersionModerationQueueService`, `VersionHistoryService`, `ContributorSubmissionsService`, conflict exceptions, version/moderation actions, queued review notifications, `VersionPolicy`, version resources, `ModerationStudioController`, and version controllers.                                  |
| `App\Features\Dbml`       | Active | Local-environment-only DBML schema studio (`EnsureLocalDbmlEnvironment`, `DbmlStudioController`, `GenerateDbmlRequest`, `DatabaseSchemaToDbmlService`).                                                                                                                                                                                                                                                                                                    |

### Permitted Sub-Directories Inside a Feature

Create only when populated:

`Actions/`, `Controllers/`, `DTOs/`, `Enums/`, `Events/`, `Exceptions/`, `Jobs/`, `Listeners/`, `Middleware/`, `Models/`, `Notifications/`, `Policies/`, `Requests/`, `Resources/`, `Rules/`, `Services/`, `Traits/`.

Keep controllers thin (~20–40 lines per method, zero direct `DB` facade usage), keep models lean, and do not introduce speculative repository interfaces or extra service providers.

## 3. `Shared` Admission Gate

A class belongs in `App\Shared` **only** when:

1. It is consumed by **two or more distinct features** (or the global HTTP/bootstrap pipeline) and contains zero single-feature business workflow logic, **or**
2. Placing it in one consuming feature would create a circular dependency or invert the `DAG` (for example, `PasswordValidationRules` is used by both `Auth` and `Users` with zero domain imports).

`App\Shared` **must never** import any class from `App\Features\*`.

`RoleName` and `PermissionName` live in `App\Shared\Enums` as ratified baseline RBAC catalogs consumed across multiple features and seeders.

## 4. Directed Acyclic Graph (`DAG`) & Cross-Feature Isolation

Dependencies must flow strictly downward through this acyclic hierarchy:

```text
Versioning
  └──► Answers, Comments, Questions, Categories, Tags, Languages, Users, Shared
Answers & Comments
  └──► Questions, Categories, Languages, Users, Shared
Questions
  └──► Categories, Tags, Languages, Users, Shared
Categories & Tags
  └──► Languages, Users, Shared
Languages
  └──► Users, Shared
Auth
  └──► Users, Shared
Users
  └──► Shared
Shared
  └──► Framework and vendor primitives only (zero App\Features\* imports)
```

Cross-feature import rules:

- **Allowed**: Unidirectional imports from a higher-level feature to a lower-level feature's `Models`, `Enums`, `DTOs`, `Actions`, `Services`, `Traits`, `Rules`, or `Exceptions`.
- **Forbidden**:
    - Any circular dependency between features (`FeatureA -> ... -> FeatureA`).
    - Importing another feature's `Controllers`, `Requests`, `Policies`, or `Resources`.
    - Any import from `App\Shared\*` into `App\Features\*`.

## 5. Factory & Policy Resolution (`#[UseFactory]` / `#[UseModel]`)

Keep factories in `database/factories/`. Bind relocated models and factories explicitly using Laravel 13 PHP 8 attributes (note the two distinct namespaces):

```php
// app/Features/Users/Models/User.php
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;

#[UseFactory(UserFactory::class)]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    // ...
}
```

```php
// database/factories/UserFactory.php
use App\Features\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;

#[UseModel(User::class)]
class UserFactory extends Factory
{
    // ...
}
```

For policies, rely on Laravel 13's built-in `Gate::guessPolicyName()`, which resolves `App\Features\{Feature}\Policies\{Model}Policy` for `App\Features\{Feature}\Models\{Model}` without custom callbacks in `AppServiceProvider`. Attach `#[UsePolicy(...)]` only when a policy targets an external vendor model (such as Spatie's `Role`).

## 6. Wayfinder Synchronization Rule

Wayfinder mirrors PHP controller namespaces under `resources/js/actions/App/...`. Whenever you create, rename, or move a controller:

1. Update route imports in `routes/*.php`.
2. Regenerate TypeScript actions and routes:

    ```sh
    php artisan wayfinder:generate --with-form --no-interaction
    ```

3. Update React controller imports (for example, `@/actions/App/Features/Users/Controllers/ProfileController`).
4. Verify strict TypeScript compilation with `npm run types:check`.

## 7. Testing Layout & Architecture Guardrails

Feature tests mirror the active architectural boundaries:

```text
tests/
├── Architecture/
│   └── LayerArchitectureTest.php
├── Feature/
│   ├── Auth/          # Authentication, registration, password, 2FA, SecurityTest
│   ├── Shared/        # RateLimitingTest and cross-cutting pipeline tests
│   ├── Users/         # ProfileUpdateTest and user lifecycle tests
│   ├── DashboardTest.php
│   └── ExampleTest.php
└── Unit/
    └── ExampleTest.php
```

`tests/Architecture/LayerArchitectureTest.php` dynamically discovers every directory under `app/Features/` and enforces:

- Allowed top-level `app/` directories only (`Features`, `Providers`, `Shared`).
- Zero empty directories under `app/`.
- `declare(strict_types=1);` across all `App` classes (`App\Features`, `App\Providers`, and `App\Shared`).
- No debug or unsafe globals (`dd`, `ddd`, `dump`, `env`, `exit`, `ray`).
- `Shared` purity (`App\Shared` never uses `App\Features`).
- Unidirectional `DAG` (`App\Features\Users` never uses `App\Features\Auth` outside pure leaf exceptions).
- Cross-feature isolation blocking imports of another feature's `Controllers`, `Requests`, `Policies`, or `Resources`.
- Thin controllers (`*Controller` suffix, `<= 200` lines, no `Illuminate\Support\Facades\DB`).
- Layer invariants for `Models`, `Enums` (`BackedEnum` + `HasLocalizedEnum` + `TitleCase` cases), `DTOs` (`final readonly`), `Policies` (`final *Policy`), `Resources`, `Rules`, `Exceptions` (`final` extending `DomainHttpException`), `Requests`, `Actions`, and `Providers`.

## 8. Adding a New Feature (Step-by-Step)

1. Confirm ownership against Section 2 (or update this guide if introducing a new domain).
2. Create `app/Features/{FeatureName}/` with only the sub-layers needed by your first task (every new PHP file starts with `declare(strict_types=1);`).
3. If the feature adds an Eloquent model, keep the migration and factory in `database/`, and bind both sides with `#[UseFactory(...)]` and `#[UseModel(...)]`.
4. Register routes in `routes/api.php` or `routes/web.php` using the new controller FQCN; run `php artisan wayfinder:generate --with-form --no-interaction` if frontend code consumes the controller action.
5. Add tests under `tests/Feature/{FeatureName}/` (and `tests/Unit/` for pure logic).
6. Add any new feature-level `DAG` prohibition to `tests/Architecture/LayerArchitectureTest.php`.
7. Run the full verification suite:

    ```sh
    composer dump-autoload
    vendor/bin/pint --dirty --format agent
    vendor/bin/phpstan analyse --memory-limit=512M
    npm run types:check
    vendor/bin/pest --group=architecture --compact
    php artisan test --compact
    ```
