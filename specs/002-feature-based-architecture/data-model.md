# Architectural Domain & Migration Model: Business Feature-Based Architecture Refactoring (`002-feature-based-architecture`)

**Date**: 2026-12-26 | **Spec**: [spec.md](./spec.md) | **Research**: [research.md](./research.md)

> **Database Schema Invariant (`FR-016`, `SC-004`)**: This feature performs **zero** database schema, table, column, index, or migration changes. All existing and planned tables remain in `database/migrations/`, and polymorphic morph aliases (`'user'`, `'question'`, `'answer'`, etc.) remain decoupled from PHP class namespaces.

---

## 1. Nine-Domain Ownership Catalog (Active & Planned BAYAN Features)

Per Stakeholder Specification and Clarifications `Q1`–`Q5`, every business component in BAYAN belongs to exactly one authoritative boundary. **Directories are created on disk strictly when populated with real files (`SC-002`).**

| Boundary                  | Status Today      | Owned Responsibilities & Future `001-bayan-qa-mvp` Components                                                                                                                                                                                                                                                                                                                                                                                                                                                |
| :------------------------ | :---------------- | :----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `App\Shared`              | **Active now**    | Base abstract `Controller`; global web middleware (`HandleAppearance`, `HandleInertiaRequests`, and future `ResolveActiveLanguage` / `EnsureUserIsActive`); cross-cutting enums (`RateLimiterType`, `RoleName`, and future `PermissionName`, `TextDirection`, `ContentStatus`, `VersionStatus`); cross-feature traits (`PasswordValidationRules`, and future `HasTranslations`, `HasVersions`).                                                                                                              |
| `App\Providers`           | **Active now**    | Top-level application bootstrap providers only: `AppServiceProvider` (defaults, rate limiters, future morph map & `Gate::before`) and `FortifyServiceProvider` (`FR-011`, `FR-012`).                                                                                                                                                                                                                                                                                                                         |
| `App\Features\Users`      | **Active now**    | `User` model, `ProfileController`, `ProfileUpdateRequest`, `ProfileDeleteRequest`, `ProfileValidationRules`, and future `UpdateUserStatus`, `DeactivateOrAnonymizeUser`, `SyncUserAuthorization`, `UserPolicy`, `AdminUserResource`, `UserManagementController`.                                                                                                                                                                                                                                             |
| `App\Features\Auth`       | **Active now**    | `CreateNewUser`, `ResetUserPassword`, `SecurityController`, `PasswordUpdateRequest`, `TwoFactorAuthenticationRequest`, and future custom Spatie Role/Permission governance (`CreateCustomRole`, `UpdateRolePermissions`, `DeleteCustomRole`, `RolePolicy`, `RoleResource`, `PermissionResource`, `AdminRoleController`, `AdminPermissionController`, `RoleManagementController`, `SystemRoleProtectedException`, `LastSuperAdminProtectedException`).                                                        |
| `App\Features\Languages`  | _Planned (`001`)_ | `Language` model, `CreateLanguage`, `UpdateLanguage`, `SetDefaultLanguage`, `LanguagePolicy`, `LanguageResource`, `LanguageController`, `DefaultLanguageProtectedException`. _(No directory created until first file lands.)_                                                                                                                                                                                                                                                                                |
| `App\Features\Categories` | _Planned (`001`)_ | `Category`, `CategoryTranslation`, `CategoryAssignment` models, `CategoryType` enum, `CreateCategory`, `UpdateCategory`, `DeleteCategory`, `NoCategoryParentCycle`, `MatchingCategoryType`, `CategoryPolicy`, `CategoryResource`, `CategoryController`, `TaxonomyManagementController` category flows. _(No directory created until first file lands.)_                                                                                                                                                      |
| `App\Features\Tags`       | _Planned (`001`)_ | `Tag`, `TagTranslation`, `QuestionTag` models, `CreateTag`, `UpdateTag`, `DeleteTag`, `TagPolicy`, `TagResource`, `TagController`. _(No directory created until first file lands.)_                                                                                                                                                                                                                                                                                                                          |
| `App\Features\Questions`  | _Planned (`001`)_ | `Question`, `QuestionTranslation`, `RelatedQuestion` models, `SearchFilterData` DTO, `SearchKnowledgeBaseService`, `SubmitQuestion`, `ApproveQuestion`, `RejectQuestion`, `SoftDeleteQuestion`, `SyncRelatedQuestions`, `QuestionHasAnswersDeletionException`, `QuestionPolicy`, `QuestionSummaryResource`, `QuestionDetailResource`, `QuestionController`, `SearchController`, `PublicQuestionController`. _(No directory created until first file lands.)_                                                 |
| `App\Features\Answers`    | _Planned (`001`)_ | `Answer`, `AnswerTranslation`, `ResponseMethodologyStep`, `ResponseMethodologyStepTranslation` models, `MethodologyType` enum, `DistinctMethodologyStepOrder` rule, `EnsureAnswerPublishableService`, `UnpublishableAnswerException`, `SubmitAnswer`, `PublishOfficialAnswer`, `ApproveAnswer`, `RejectAnswer`, `SoftDeleteAnswer`, `AnswerPolicy`, `AnswerResource`, `MethodologyStepResource`, answer controllers. _(No directory created until first file lands.)_                                        |
| `App\Features\Comments`   | _Planned (`001`)_ | `Comment` model, `CreateComment`, `UpdateComment`, `SoftDeleteComment`, `CommentPolicy`, `CommentResource`, comment controllers/requests. _(No directory created until first file lands.)_                                                                                                                                                                                                                                                                                                                   |
| `App\Features\Versioning` | _Planned (`001`)_ | `Version`, `VersionComment` models, `VersionCommentType` enum, `VersionDiffData` & `VersionSnapshotSchema` DTOs, `VersionDiffService`, `StaleBaseVersionConflictException`, `ProposeVersionEdit`, `ApproveVersion`, `RejectVersion`, `MergeResolveVersionConflict`, `AddVersionComment`, `SubmissionQueuedForReviewNotification`, `SubmissionReviewedNotification`, `VersionPolicy`, version resources, `ModerationStudioController` & version controllers. _(No directory created until first file lands.)_ |

---

## 2. Directed Acyclic Dependency Graph (`DAG` — `FR-015`, Clarification Q2)

Dependencies MUST flow strictly downward/rightward in the hierarchy below, targeting **only** public `Models`, `Enums`, `Actions`, `Services`, `DTOs`, `Traits`, `Rules`, or `Exceptions` of lower layers—**never** `Controllers`, `Requests`, `Policies`, or `Resources` of another feature:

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
  └──► (Framework / vendor primitives only — ZERO imports from App\Features\*)
```

---

## 3. Complete 18-Class Migration Mapping (`AC-001`)

| #   | Current Path & FQN                                                                                                            | Target Path & FQN                                                                                                             | Owning Boundary  | Slice                   |
| :-- | :---------------------------------------------------------------------------------------------------------------------------- | :---------------------------------------------------------------------------------------------------------------------------- | :--------------- | :---------------------- |
| 1   | `app/Http/Controllers/Controller.php` (`App\Http\Controllers\Controller`)                                                     | `app/Shared/Controllers/Controller.php` (`App\Shared\Controllers\Controller`)                                                 | `Shared`         | Slice 2                 |
| 2   | `app/Http/Middleware/HandleAppearance.php` (`App\Http\Middleware\HandleAppearance`)                                           | `app/Shared/Middleware/HandleAppearance.php` (`App\Shared\Middleware\HandleAppearance`)                                       | `Shared`         | Slice 2                 |
| 3   | `app/Http/Middleware/HandleInertiaRequests.php` (`App\Http\Middleware\HandleInertiaRequests`)                                 | `app/Shared/Middleware/HandleInertiaRequests.php` (`App\Shared\Middleware\HandleInertiaRequests`)                             | `Shared`         | Slice 2                 |
| 4   | `app/Enums/RateLimiterType.php` (`App\Enums\RateLimiterType`)                                                                 | `app/Shared/Enums/RateLimiterType.php` (`App\Shared\Enums\RateLimiterType`)                                                   | `Shared`         | Slice 2                 |
| 5   | `app/Enums/RoleName.php` (`App\Enums\RoleName`)                                                                               | `app/Shared/Enums/RoleName.php` (`App\Shared\Enums\RoleName`)                                                                 | `Shared`         | Slice 2                 |
| 6   | `app/Concerns/PasswordValidationRules.php` (`App\Concerns\PasswordValidationRules`)                                           | `app/Shared/Traits/PasswordValidationRules.php` (`App\Shared\Traits\PasswordValidationRules`)                                 | `Shared`         | Slice 2                 |
| 7   | `app/Models/User.php` (`App\Models\User`)                                                                                     | `app/Features/Users/Models/User.php` (`App\Features\Users\Models\User`)                                                       | `Features\Users` | Slice 3                 |
| 8   | `app/Concerns/ProfileValidationRules.php` (`App\Concerns\ProfileValidationRules`)                                             | `app/Features/Users/Traits/ProfileValidationRules.php` (`App\Features\Users\Traits\ProfileValidationRules`)                   | `Features\Users` | Slice 3                 |
| 9   | `app/Http/Controllers/Settings/ProfileController.php` (`App\Http\Controllers\Settings\ProfileController`)                     | `app/Features/Users/Controllers/ProfileController.php` (`App\Features\Users\Controllers\ProfileController`)                   | `Features\Users` | Slice 3                 |
| 10  | `app/Http/Requests/Settings/ProfileUpdateRequest.php` (`App\Http\Requests\Settings\ProfileUpdateRequest`)                     | `app/Features/Users/Requests/ProfileUpdateRequest.php` (`App\Features\Users\Requests\ProfileUpdateRequest`)                   | `Features\Users` | Slice 3                 |
| 11  | `app/Http/Requests/Settings/ProfileDeleteRequest.php` (`App\Http\Requests\Settings\ProfileDeleteRequest`)                     | `app/Features/Users/Requests/ProfileDeleteRequest.php` (`App\Features\Users\Requests\ProfileDeleteRequest`)                   | `Features\Users` | Slice 3                 |
| 12  | `app/Actions/Fortify/CreateNewUser.php` (`App\Actions\Fortify\CreateNewUser`)                                                 | `app/Features/Auth/Actions/CreateNewUser.php` (`App\Features\Auth\Actions\CreateNewUser`)                                     | `Features\Auth`  | Slice 4                 |
| 13  | `app/Actions/Fortify/ResetUserPassword.php` (`App\Actions\Fortify\ResetUserPassword`)                                         | `app/Features/Auth/Actions/ResetUserPassword.php` (`App\Features\Auth\Actions\ResetUserPassword`)                             | `Features\Auth`  | Slice 4                 |
| 14  | `app/Http/Controllers/Settings/SecurityController.php` (`App\Http\Controllers\Settings\SecurityController`)                   | `app/Features/Auth/Controllers/SecurityController.php` (`App\Features\Auth\Controllers\SecurityController`)                   | `Features\Auth`  | Slice 4                 |
| 15  | `app/Http/Requests/Settings/PasswordUpdateRequest.php` (`App\Http\Requests\Settings\PasswordUpdateRequest`)                   | `app/Features/Auth/Requests/PasswordUpdateRequest.php` (`App\Features\Auth\Requests\PasswordUpdateRequest`)                   | `Features\Auth`  | Slice 4                 |
| 16  | `app/Http/Requests/Settings/TwoFactorAuthenticationRequest.php` (`App\Http\Requests\Settings\TwoFactorAuthenticationRequest`) | `app/Features/Auth/Requests/TwoFactorAuthenticationRequest.php` (`App\Features\Auth\Requests\TwoFactorAuthenticationRequest`) | `Features\Auth`  | Slice 4                 |
| 17  | `app/Providers/AppServiceProvider.php` (`App\Providers\AppServiceProvider`)                                                   | _Retained in place_ (`app/Providers/AppServiceProvider.php`)                                                                  | `Providers`      | Slice 2 (import update) |
| 18  | `app/Providers/FortifyServiceProvider.php` (`App\Providers\FortifyServiceProvider`)                                           | _Retained in place_ (`app/Providers/FortifyServiceProvider.php`)                                                              | `Providers`      | Slice 4 (import update) |

---

## 4. External Reference & Test Migration Mapping (`FR-014`, Clarification Q4)

| File                                                 | Required Update                                                                                                                                                                      | Slice           |
| :--------------------------------------------------- | :----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | :-------------- |
| `bootstrap/app.php`                                  | Update `HandleAppearance` & `HandleInertiaRequests` imports to `App\Shared\Middleware\*`.                                                                                            | Slice 2         |
| `config/auth.php`                                    | Update `User` import to `App\Features\Users\Models\User`.                                                                                                                            | Slice 3         |
| `database/factories/UserFactory.php`                 | Update `User` import to `App\Features\Users\Models\User` and add `#[UseModel(User::class)]`.                                                                                         | Slice 3         |
| `database/seeders/DatabaseSeeder.php`                | Update `User` import to `App\Features\Users\Models\User`.                                                                                                                            | Slice 3         |
| `routes/settings.php`                                | Update `ProfileController` (`App\Features\Users\Controllers\ProfileController`) in Slice 3 and `SecurityController` (`App\Features\Auth\Controllers\SecurityController`) in Slice 4. | Slices 3 & 4    |
| `resources/js/components/delete-user.tsx`            | Update Wayfinder import to `@/actions/App/Features/Users/Controllers/ProfileController`.                                                                                             | Slice 3         |
| `resources/js/pages/settings/profile.tsx`            | Update Wayfinder import to `@/actions/App/Features/Users/Controllers/ProfileController`.                                                                                             | Slice 3         |
| `resources/js/pages/settings/security.tsx`           | Update Wayfinder import to `@/actions/App/Features/Auth/Controllers/SecurityController`.                                                                                             | Slice 4         |
| `tests/Feature/Settings/ProfileUpdateTest.php`       | Move to `tests/Feature/Users/ProfileUpdateTest.php` and update `User` import.                                                                                                        | Slices 3 & 5    |
| `tests/Feature/Settings/SecurityTest.php`            | Move to `tests/Feature/Auth/SecurityTest.php` and update `User` import (delete empty `tests/Feature/Settings/`).                                                                     | Slices 3 & 5    |
| `tests/Feature/RateLimitingTest.php`                 | Move to `tests/Feature/Shared/RateLimitingTest.php` and update `RateLimiterType` + `User` imports.                                                                                   | Slices 2, 3 & 5 |
| `tests/Feature/Auth/*Test.php` & `DashboardTest.php` | Update `User` import to `App\Features\Users\Models\User`.                                                                                                                            | Slice 3         |
| `tests/Architecture/LayerArchitectureTest.php`       | Upgrade to enforce `App\Features\*` + `App\Shared\*` + `App\Providers\*` boundaries, `DAG` rules, and `Shared` purity.                                                               | Slices 2–5      |
