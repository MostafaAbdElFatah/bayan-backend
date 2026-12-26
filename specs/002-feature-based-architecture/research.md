# Phase 0 Research & Codebase Migration Audit: Business Feature-Based Architecture Refactoring (`002-feature-based-architecture`)

**Date**: 2026-12-26 | **Feature Spec**: [spec.md](./spec.md) | **Constitution**: [.specify/memory/constitution.md](../../.specify/memory/constitution.md) (`v2.0.0`, Principle I ratified)

---

## 1. Complete Existing Codebase Audit (Read-Only Inventory)

Every PHP file under `app/` and every referencing file across `bootstrap/`, `config/`, `database/`, `routes/`, `resources/js/`, and `tests/` was audited before designing the migration plan:

### 1.1 Existing `app/` Inventory (19 PHP Classes + 1 Empty Directory)

- **Authentication & Security Classes (5 files)**:
    - `app/Actions/Fortify/CreateNewUser.php` — registers new user (`CreatesNewUsers`), consumes `PasswordValidationRules`, `ProfileValidationRules`, and `User`.
    - `app/Actions/Fortify/ResetUserPassword.php` — resets forgotten password (`ResetsUserPasswords`), consumes `PasswordValidationRules` and `User`.
    - `app/Http/Controllers/Settings/SecurityController.php` — renders `settings/security` (2FA + passkeys) and updates password; consumes `Controller`, `TwoFactorAuthenticationRequest`, `PasswordUpdateRequest`.
    - `app/Http/Requests/Settings/PasswordUpdateRequest.php` — validates password update via `PasswordValidationRules`.
    - `app/Http/Requests/Settings/TwoFactorAuthenticationRequest.php` — validates 2FA settings state (`InteractsWithTwoFactorState`).
- **User Identity & Profile Classes (4 files)**:
    - `app/Models/User.php` — core `Authenticatable` model (`MustVerifyEmail`, `PasskeyUser`, `#[Fillable]`, `#[Hidden]`, `casts()`), typed against `Database\Factories\UserFactory`.
    - `app/Http/Controllers/Settings/ProfileController.php` — renders `settings/profile`, updates profile, deletes account; consumes `Controller`, `ProfileUpdateRequest`, `ProfileDeleteRequest`.
    - `app/Http/Requests/Settings/ProfileUpdateRequest.php` — normalizes lowercase email and validates via `ProfileValidationRules`.
    - `app/Http/Requests/Settings/ProfileDeleteRequest.php` — validates current password before deletion via `PasswordValidationRules::currentPasswordRules()`.
- **Validation Traits (2 files)**:
    - `app/Concerns/ProfileValidationRules.php` — validates `name` and unique `email` against `User::class`; used by `ProfileUpdateRequest` (`Users`) and `CreateNewUser` (`Auth`).
    - `app/Concerns/PasswordValidationRules.php` — pure password validation rules (`passwordRules()`, `currentPasswordRules()`) with zero domain model imports; used by `CreateNewUser`, `ResetUserPassword`, `PasswordUpdateRequest` (`Auth`) **and** `ProfileDeleteRequest` (`Users`).
- **Global & Cross-Feature Components (6 files)**:
    - `app/Http/Controllers/Controller.php` — abstract base controller extended by feature controllers.
    - `app/Http/Middleware/HandleAppearance.php` — global web middleware sharing `appearance` cookie state.
    - `app/Http/Middleware/HandleInertiaRequests.php` — global Inertia v3 shared-props middleware.
    - `app/Enums/RateLimiterType.php` — global HTTP rate-limiter catalog (`public-read`, `authenticated-write`, `auth`) with `middleware(): string`.
    - `app/Enums/RoleName.php` — protected 5-role baseline Spatie RBAC catalog (`super-admin`, `admin`, `reviewer`, `translator`, `user`).
    - `app/Enums/PermissionName.php` — 19 granular domain capability catalog (`001-bayan-qa-mvp` `T008`, baseline cross-feature RBAC catalog targeting `app/Shared/Enums/PermissionName.php`).
- **Top-Level Service Providers (2 files — retained in `app/Providers/` per `FR-011`)**:
    - `app/Providers/AppServiceProvider.php` — configures immutable dates, destructive DB guard, production password defaults, and rate limiters (`RateLimiterType`).
    - `app/Providers/FortifyServiceProvider.php` — binds `CreateNewUser`, `ResetUserPassword`, Inertia auth views, and Fortify login/2FA/passkey rate limiters.
- **Pre-Existing Empty Directory**:
    - `app/Console/Commands/` — empty directory from starter kit; MUST be removed so `0` empty directories remain under `app/` (`SC-002`).

### 1.2 External References Outside `app/`

- **Bootstrap & Config**:
    - `bootstrap/app.php` — imports `HandleAppearance` and `HandleInertiaRequests`.
    - `bootstrap/providers.php` — imports `AppServiceProvider` and `FortifyServiceProvider` (unchanged).
    - `config/auth.php` — imports `App\Models\User` for `'providers.users.model'`.
- **Database**:
    - `database/factories/UserFactory.php` — imports `App\Models\User`.
    - `database/seeders/DatabaseSeeder.php` — imports `App\Models\User`.
- **Routes**:
    - `routes/settings.php` — imports `ProfileController` and `SecurityController`.
- **Frontend Wayfinder TypeScript Imports (Critical Discovery)**:
    - `resources/js/components/delete-user.tsx` — imports `@/actions/App/Http/Controllers/Settings/ProfileController`.
    - `resources/js/pages/settings/profile.tsx` — imports `@/actions/App/Http/Controllers/Settings/ProfileController`.
    - `resources/js/pages/settings/security.tsx` — imports `@/actions/App/Http/Controllers/Settings/SecurityController`.
    - _(All other frontend files import named routes from `@/routes/*` or vendor passkey controller actions, which do not change.)_
- **Tests**:
    - `tests/Architecture/LayerArchitectureTest.php` — references flat `App\Models`, `App\Enums`, `App\Actions`, `App\Http\Controllers`, and calls `arch()->preset()->laravel()`.
    - `tests/Feature/RateLimitingTest.php` — imports `App\Enums\RateLimiterType` and `App\Models\User`.
    - `tests/Feature/DashboardTest.php`, `tests/Feature/Auth/*Test.php` (6 files), and `tests/Feature/Settings/{ProfileUpdateTest,SecurityTest}.php` (2 files) — import `App\Models\User`.

---

## 2. Resolved Technical & Architectural Decisions

### Decision 1: Keep Single Root `"App\\": "app/"` PSR-4 Mapping

- **Decision**: Retain Composer's single `"App\\": "app/"` PSR-4 mapping in `composer.json` so directory paths under `app/Features/{Feature}/{Layer}` map 1:1 to `App\Features\{Feature}\{Layer}` and `app/Shared/{Layer}` maps 1:1 to `App\Shared\{Layer}`.
- **Rationale**: Zero custom autoload entries are needed, static analysis (`phpstan.neon` scanning `app/`), IDE navigation, Laravel Pint, and Wayfinder namespace mirroring work out of the box (`FR-017`).
- **Alternatives Considered**:
    - _Multiple custom Composer PSR-4 roots per feature (`"Bayan\\Questions\\": "app/Features/Questions/"`)_: Rejected because it breaks standard `App\` conventions in Laravel tools and complicates adding new features (`FR-005`).

### Decision 2: Prevent Hidden `Auth <-> Users` Cycle on `PasswordValidationRules`

- **Decision**:
    - Place `ProfileValidationRules` in `App\Features\Users\Traits\ProfileValidationRules` (it directly references `App\Features\Users\Models\User` for email uniqueness and is consumed by `Users\Requests\ProfileUpdateRequest` and unidirectionally by `Auth\Actions\CreateNewUser` via `Auth -> Users`).
    - Place `PasswordValidationRules` in `App\Shared\Traits\PasswordValidationRules` because code inspection revealed `ProfileDeleteRequest` (in `Features/Users`) uses `PasswordValidationRules::currentPasswordRules()` alongside `CreateNewUser`, `ResetUserPassword`, and `PasswordUpdateRequest` (in `Features/Auth`), while `PasswordValidationRules` itself has zero domain imports (`Illuminate\Validation\Rules\Password` only).
- **Rationale**: If `PasswordValidationRules` were placed inside `Features/Auth` while `ProfileDeleteRequest` in `Features/Users` imported it and `CreateNewUser` in `Features/Auth` imported `Features/Users/Traits/ProfileValidationRules`, `Auth` and `Users` would form a circular dependency (`Auth <-> Users`), directly violating `FR-015` and `SC-003`. Because `PasswordValidationRules` is domain-agnostic and genuinely reused by two distinct features (`Auth` and `Users`), placing it in `Shared/Traits` satisfies `FR-003`, `FR-004`, and `FR-015` simultaneously without altering any validation behavior (`FR-016`).
- **Alternatives Considered**:
    - _Duplicating `currentPasswordRules()` inline in `ProfileDeleteRequest`_: Rejected under non-duplication constraints ("Avoid duplicate business logic").
    - _Allowing bidirectional imports between `Auth` and `Users`_: Rejected because it violates `FR-015` (`0` circular dependencies).

### Decision 3: Native Laravel 13 PHP 8 Attributes for Factory & Policy Resolution

- **Decision**:
    - Keep database migrations, factories, and seeders in `database/{migrations,factories,seeders}` (`FR-017`).
    - Bind relocated feature models (`App\Features\{Feature}\Models\{Model}`) to their factories in `database/factories/{Model}Factory.php` using Laravel 13's built-in PHP 8 attributes `#[UseFactory(UserFactory::class)]` on the model and `#[UseModel(User::class)]` on the factory (`Illuminate\Database\Eloquent\Attributes\{UseFactory,UseModel}`).
    - Rely on Laravel 13's native `Gate::guessPolicyName()` (verified in `Illuminate\Auth\Access\Gate:715–733`), which walks namespace ancestor segments and natively resolves `App\Features\{Feature}\Policies\{Model}Policy` for any model at `App\Features\{Feature}\Models\{Model}` without custom `Gate::guessPolicyNamesUsing` glue (using `#[UsePolicy(...)]` only when a policy targets an external vendor model such as Spatie `Role`).
- **Rationale**: Matches the existing PHP 8 attribute convention on `User` (`#[Fillable]`, `#[Hidden]`), avoids fragile regex callbacks in `AppServiceProvider`, and guarantees bidirectional `User::factory()` and `UserFactory::new()` resolution under Larastan Level 7.
- **Alternatives Considered**:
    - _Global `Factory::guessFactoryNamesUsing` string-replacement callback_: Rejected in favor of explicit `#[UseFactory]` / `#[UseModel]` attributes, which provide static IDE/PHPStan visibility and zero magic naming traps.
    - _Moving migrations and factories inside `app/Features/*`_: Rejected per stakeholder constraint ("Keep migrations, routes, configuration, bootstrap files, and other framework-specific files in their appropriate locations").

### Decision 4: Lockstep Wayfinder Regeneration & Frontend Action Import Updates

- **Decision**: Immediately after relocating `ProfileController` (`App\Features\Users\Controllers\ProfileController`) and `SecurityController` (`App\Features\Auth\Controllers\SecurityController`), run `php artisan wayfinder:generate --with-form --no-interaction` and update the three TypeScript controller-action imports in `resources/js/components/delete-user.tsx`, `resources/js/pages/settings/profile.tsx`, and `resources/js/pages/settings/security.tsx`, then verify with `npm run types:check` (`tsc --noEmit`).
- **Rationale**: Wayfinder mirrors PHP controller namespaces under `resources/js/actions/App/...`. Updating those three imports preserves identical generated route URLs, HTTP verbs, and Inertia form helpers (`FR-016`) while keeping TypeScript strict checks green (`SC-005`).
- **Alternatives Considered**:
    - _Switching those three React forms from `@/actions/...` to `@/routes/...`_: Rejected because `@/actions/...` controller imports are an established starter-kit pattern and updating the import path is a zero-behavior-change mechanical refactor (`FR-014`).

### Decision 5: Replace Opinionated Pest `preset()->laravel()` with Tailored Feature-Based `arch()` Rules

- **Decision**: In `tests/Architecture/LayerArchitectureTest.php`, retain `arch()->preset()->php()` while replacing `arch()->preset()->laravel()` with explicit BAYAN Feature-Based `arch()` rules enforcing:
    1. `declare(strict_types=1);` across `App` (shrinking or eliminating the legacy ignore list as touched files adopt strict types, or preserving strictly unmodified legacy exclusions if needed).
    2. No debug/unsafe globals (`dd`, `ddd`, `dump`, `env`, `exit`, `ray`).
    3. Top-level `App` namespace hygiene: all classes under `App` live strictly inside `App\Features\*`, `App\Shared\*`, or `App\Providers\*` (no stray classes recreated in legacy `App\Models`, `App\Http`, `App\Actions`, `App\Concerns`, or `App\Enums`).
    4. Thin controllers (`App\Features\*\Controllers` and `App\Shared\Controllers`): `*Controller` suffix, no direct `DB` facade usage.
    5. Layer rules inside features & shared: `Models` extend Eloquent `Model` and never depend on `Controllers`/`Requests`/`Resources`; `Enums` are backed enums and never depend on `Controllers`/`Models`/`Actions`/`Services`; `Requests` extend `FormRequest` with `Request` suffix; `Actions` never depend on `Controllers` or `Requests`; `Providers` live exclusively in `App\Providers` (`FR-011`, `FR-012`).
    6. Cross-feature `DAG` & isolation rules (`Clarification Q2`, `FR-015`): `App\Shared` never depends on `App\Features\*`; `App\Features\Users` never depends on `App\Features\Auth`; features never import another feature's `Controllers`, `Requests`, `Policies`, or `Resources`.
- **Rationale**: Inspection of `vendor/pestphp/pest/src/ArchPresets/Laravel.php` proved that `preset()->laravel()` hardcodes `expect('App\Features')->toHaveMethod('resolve')` (assuming Laravel Pennant) and forbids models, enums, requests, and controllers outside flat `App\Models`, `App\Enums`, `App\Http\Requests`, and `App\Http\Controllers`. Replacing that preset with explicit Feature-Based rules is mandatory for Pest `v5` compatibility.
- **Alternatives Considered**:
    - _Keeping `preset()->laravel()` with dozens of `->ignoring(...)` overrides_: Rejected because `PendingArchPreset` would neutralize almost every rule in the preset while remaining brittle.

### Decision 6: Incremental Slice-by-Slice Execution Order

- **Decision**: Execute the refactoring in six small, independently verifiable slices:
    1. **Slice 1 (Governance Gate — Completed)**: Constitution Principle I ratified as `v2.0.0` MAJOR (with `.specify/templates/{plan,tasks}-template.md` synchronized); verify clean pre-migration baseline before moving files.
    2. **Slice 2 (`Shared` Foundation)**: Migrate `Controller`, `HandleAppearance`, `HandleInertiaRequests`, `RateLimiterType`, `RoleName`, `PermissionName`, and `PasswordValidationRules` into `app/Shared/{Controllers,Middleware,Enums,Traits}`; update `bootstrap/app.php` and `AppServiceProvider.php`; remove empty `app/Console`, `app/Enums`, `app/Http/Middleware`; verify full test & static analysis suite.
    3. **Slice 3 (`Features/Users`)**: Migrate `User`, `ProfileController`, `ProfileUpdateRequest`, `ProfileDeleteRequest`, and `ProfileValidationRules` into `app/Features/Users/{Models,Controllers,Requests,Traits}`; add `#[UseFactory]` / `#[UseModel]`; update `config/auth.php`, `UserFactory`, `DatabaseSeeder`, `routes/settings.php`, `CreateNewUser`, `ResetUserPassword`, Wayfinder actions (`delete-user.tsx`, `profile.tsx`), and tests; remove empty `app/Models`; verify full suite.
    4. **Slice 4 (`Features/Auth`)**: Migrate `CreateNewUser`, `ResetUserPassword`, `SecurityController`, `PasswordUpdateRequest`, and `TwoFactorAuthenticationRequest` into `app/Features/Auth/{Actions,Controllers,Requests}`; update `FortifyServiceProvider.php`, `routes/settings.php`, and Wayfinder action import in `security.tsx`; remove empty `app/Actions`, `app/Concerns`, and `app/Http`; verify full suite.
    5. **Slice 5 (Test Suite Organization & Feature-Based `arch()` Guardrails)**: Reorganize `tests/Feature/{Settings,RateLimitingTest}` into `tests/Feature/{Users,Auth,Shared}` (`Clarification Q4`) and upgrade `tests/Architecture/LayerArchitectureTest.php` to enforce all Feature-Based `DAG` and `Shared` invariants.
    6. **Slice 6 (Architecture Documentation & `001-bayan-qa-mvp` Synchronization)**: Publish `docs/architecture/feature-based-architecture.md` (`FR-018`, `AC-012`) and synchronize `specs/001-bayan-qa-mvp/{plan.md,tasks.md}` (`Clarification Q5`) for migrated `T007`–`T008` and upcoming `T009+` so downstream work targets `app/Features/*` and `app/Shared/*` directly.
- **Rationale**: Each slice leaves the repository 100% bootable, type-checked (`phpstan` + `tsc`), and green in Pest (`US3`).
- **Alternatives Considered**:
    - _Single big-bang move of all 19 files at once_: Rejected by stakeholder migration strategy ("Migrate one Feature at a time. Validate each migrated Feature. Do not perform blind file moves.").
