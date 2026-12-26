---
description: 'Incremental, slice-gated task list for refactoring BAYAN backend into Feature-Based Architecture'
---

# Tasks: Business Feature-Based Architecture Refactoring

**Input**: Design documents from `specs/002-feature-based-architecture/` (`spec.md`, `plan.md`, `research.md`, `data-model.md`, `contracts/architecture-boundaries.md`, `quickstart.md`)

**Prerequisites**: `plan.md` (required), `spec.md` (required), `research.md`, `data-model.md`, `contracts/`, `quickstart.md`

**Tests**: MANDATORY per Constitution Principle V. Every migration slice re-runs the full Pest `v5` suite (`Unit`, `Feature`, `Architecture`), Pint, Larastan Level 7, and TypeScript strict checks (`tsc --noEmit`), and Phase 5 upgrades `tests/Architecture/LayerArchitectureTest.php` to enforce Feature-Based `DAG` and `Shared` purity rules.

**Language**: All repository artifacts, code, comments, PHPDoc, tests, and documentation MUST be authored in English (`en`).

**Phase Gate**: Per Constitution Principle VII, obtain explicit user approval before starting each phase/slice (present the 9-point Pre-Phase Approval Request and STOP; after completing an approved slice, deliver the checkpoint verification output and Phase Completion Report before advancing).

## Format: `[ID] [P?] [Story?] Description`

- **[P]**: Can run in parallel within the approved phase (distinct files, no incomplete task dependencies)
- **[Story]**: Maps user-story tasks to `spec.md` stories (`[US1]` through `[US4]`)
- Every task includes exact repository-relative file path(s)

## Path Conventions

- **Feature-Based Laravel 13 backend (`bayan-backend`)**: `app/Features/{FeatureName}/{Layer}/`, `app/Shared/{Layer}/`, `app/Providers/`
- **Standard framework roots retained**: `bootstrap/`, `config/`, `database/`, `routes/`, `resources/js/`, `tests/{Unit,Feature,Architecture}/`
- **Zero empty directories (`SC-002`)**: Only create directories containing concrete migrated files.

---

## Phase 1: Setup & Constitution Governance Gate (2 Tasks)

**Purpose**: Formally authorize the Feature-Based Architecture amendment to Constitution Principle I (`Clarification Q5`) and verify the clean pre-migration baseline before relocating any files.

- [X] T001 Amend Constitution Principle I (`v1.0.0` → `v2.0.0` MAJOR) with an updated Sync Impact Report comment in `.specify/memory/constitution.md` to codify `app/Features/*` + `app/Shared/*` + `app/Providers/*` while preserving all SOLID, anti-bloat, thin-controller, and no-speculative-repository invariants *(ratified on 2026-12-26 via `/speckit-constitution`)*
- [X] T002 Verify clean pre-migration baseline (`composer lint:check`, `composer types:check`, `npm run types:check`, `php artisan test --compact`) across `composer.json` and `package.json`, recording any pre-existing unrelated issues (such as `vp check` Markdown formatting warnings) separately *(passed on 2026-12-26: Pint passed, PHPStan 0 errors, `tsc` passed, Pest 61/61 tests / 542 assertions in 1935ms; pre-existing env warning: PHP `Module "herd" is already loaded`)*

**Checkpoint**: Governance amendment ratified and green baseline confirmed before any file moves.

---

## Phase 2: Foundational — Migrate `App\Shared` Boundary (8 Tasks)

**Purpose**: Establish the minimal, domain-agnostic `app/Shared/` foundation (`FR-003`, `FR-004`, `FR-010`, `FR-013`) that `Features/Users` and `Features/Auth` both depend on.

**⚠️ CRITICAL**: Complete and verify `T003`–`T010` before starting `Features/Users` or `Features/Auth` migrations.

- [ ] T003 [P] Migrate abstract base controller from `app/Http/Controllers/Controller.php` to `app/Shared/Controllers/Controller.php` updating namespace to `App\Shared\Controllers`
- [ ] T004 [P] Migrate global web middleware from `app/Http/Middleware/HandleAppearance.php` and `app/Http/Middleware/HandleInertiaRequests.php` to `app/Shared/Middleware/HandleAppearance.php` and `app/Shared/Middleware/HandleInertiaRequests.php` updating namespaces to `App\Shared\Middleware`
- [ ] T005 [P] Migrate cross-cutting enums from `app/Enums/RateLimiterType.php`, `app/Enums/RoleName.php`, and `app/Enums/PermissionName.php` to `app/Shared/Enums/RateLimiterType.php`, `app/Shared/Enums/RoleName.php`, and `app/Shared/Enums/PermissionName.php` updating namespaces to `App\Shared\Enums`
- [ ] T006 [P] Migrate domain-agnostic validation trait from `app/Concerns/PasswordValidationRules.php` to `app/Shared/Traits/PasswordValidationRules.php` updating namespace to `App\Shared\Traits` (prevents `Auth <-> Users` cycle per `research.md` Decision 2)
- [ ] T007 Update all imports referencing the 7 relocated `Shared` classes in `bootstrap/app.php`, `app/Providers/AppServiceProvider.php`, `app/Http/Controllers/Settings/ProfileController.php`, `app/Http/Controllers/Settings/SecurityController.php`, `app/Actions/Fortify/CreateNewUser.php`, `app/Actions/Fortify/ResetUserPassword.php`, `app/Http/Requests/Settings/PasswordUpdateRequest.php`, `app/Http/Requests/Settings/ProfileDeleteRequest.php`, and `tests/Feature/RateLimitingTest.php`
- [ ] T008 Remove emptied legacy directories `app/Console/Commands`, `app/Console`, `app/Enums`, and `app/Http/Middleware` so zero empty directories remain from Slice 2
- [ ] T009 Update intermediate rules in `tests/Architecture/LayerArchitectureTest.php` so `App\Shared\Enums\RateLimiterType` stays tracked under its new namespace in the strict-types legacy baseline (noting `RoleName` and `PermissionName` as ratified baseline RBAC catalogs pending `001-bayan-qa-mvp` `T042+` consumers) and add the `App\Shared` `not->toUse('App\Features')` purity assertion
- [ ] T010 Run Slice 2 checkpoint (`composer dump-autoload`, `php artisan config:clear`, `vendor/bin/pint --dirty --format agent`, `composer types:check`, `php artisan test --compact`)

**Checkpoint**: `app/Shared/` is active, zero `Features` imports leak into `Shared`, and all baseline tests recorded in `T002` pass green.

---

## Phase 3: User Story 1 & 2 — Migrate `Features/Users` Boundary (7 Tasks) 🎯 MVP

**Goal**: Relocate the `User` identity model, profile lifecycle controller/requests, and `ProfileValidationRules` into `app/Features/Users/` with native Laravel 13 `#[UseFactory]` / `#[UseModel]` attributes and lockstep Wayfinder + external reference updates (`FR-001`, `FR-002`, `FR-008`, `FR-014`, `FR-016`, `FR-017`).

**Independent Test**: After Slice 3, all `Users` components reside strictly inside `app/Features/Users/{Controllers,Models,Requests,Traits}`, `Features/Users` has zero imports from `Features/Auth`, Wayfinder TypeScript checks pass, and all profile, auth, dashboard, and rate-limiting Pest tests pass identically.

- [ ] T011 [P] [US1] Migrate `User` model from `app/Models/User.php` to `app/Features/Users/Models/User.php` (`App\Features\Users\Models\User`) and attach `#[UseFactory(UserFactory::class)]`
- [ ] T012 [P] [US1] Migrate `ProfileValidationRules` from `app/Concerns/ProfileValidationRules.php` to `app/Features/Users/Traits/ProfileValidationRules.php` (`App\Features\Users\Traits\ProfileValidationRules`) referencing `App\Features\Users\Models\User`
- [ ] T013 [P] [US1] Migrate `ProfileUpdateRequest` and `ProfileDeleteRequest` from `app/Http/Requests/Settings/` to `app/Features/Users/Requests/ProfileUpdateRequest.php` and `app/Features/Users/Requests/ProfileDeleteRequest.php` (`App\Features\Users\Requests\*`) using `App\Features\Users\Traits\ProfileValidationRules` and `App\Shared\Traits\PasswordValidationRules`
- [ ] T014 [US1] Migrate `ProfileController` from `app/Http/Controllers/Settings/ProfileController.php` to `app/Features/Users/Controllers/ProfileController.php` (`App\Features\Users\Controllers\ProfileController`) extending `App\Shared\Controllers\Controller`
- [ ] T015 [US1] Update all `User` and `ProfileController` imports across `config/auth.php`, `database/factories/UserFactory.php` (adding `#[UseModel(User::class)]`), `database/seeders/DatabaseSeeder.php`, `routes/settings.php`, `app/Actions/Fortify/CreateNewUser.php`, `app/Actions/Fortify/ResetUserPassword.php`, `tests/Feature/Auth/*Test.php`, `tests/Feature/DashboardTest.php`, `tests/Feature/RateLimitingTest.php`, `tests/Feature/Settings/ProfileUpdateTest.php`, and `tests/Feature/Settings/SecurityTest.php`
- [ ] T016 [US1] Regenerate Wayfinder actions (`php artisan wayfinder:generate --with-form --no-interaction`) and update `ProfileController` imports to `@/actions/App/Features/Users/Controllers/ProfileController` in `resources/js/components/delete-user.tsx` and `resources/js/pages/settings/profile.tsx`
- [ ] T017 [US2] Remove empty `app/Models/` directory, update `App\Features\Users` strict-types baseline references in `tests/Architecture/LayerArchitectureTest.php`, and run Slice 3 checkpoint (`composer dump-autoload`, `php artisan config:clear`, `vendor/bin/pint --dirty --format agent`, `composer types:check`, `npm run types:check`, `php artisan test --compact`)

**Checkpoint**: `Features/Users` migration is complete, independently verified, and strictly unidirectional (`Users -> Shared`).

---

## Phase 4: User Story 1 & 2 — Migrate `Features/Auth` Boundary (6 Tasks)

**Goal**: Relocate Fortify registration/password-reset actions, `SecurityController`, and password/2FA form requests into `app/Features/Auth/`, update `FortifyServiceProvider`, `routes/settings.php`, and `security.tsx`, and remove all remaining legacy `app/` directories (`FR-001`, `FR-002`, `FR-008`, `FR-014`, `FR-016`).

**Independent Test**: After Slice 4, zero legacy directories (`app/Actions`, `app/Concerns`, `app/Http`, `app/Models`, `app/Enums`, `app/Console`) exist under `app/`, `Auth` imports `Users` strictly unidirectionally (`Auth -> Users -> Shared`), and all baseline tests recorded in `T002` + `tsc --noEmit` + `phpstan` pass green.

- [ ] T018 [P] [US1] Migrate `CreateNewUser` and `ResetUserPassword` from `app/Actions/Fortify/` to `app/Features/Auth/Actions/CreateNewUser.php` and `app/Features/Auth/Actions/ResetUserPassword.php` (`App\Features\Auth\Actions\*`) importing `App\Features\Users\Models\User`, `App\Features\Users\Traits\ProfileValidationRules`, and `App\Shared\Traits\PasswordValidationRules`
- [ ] T019 [P] [US1] Migrate `PasswordUpdateRequest` and `TwoFactorAuthenticationRequest` from `app/Http/Requests/Settings/` to `app/Features/Auth/Requests/PasswordUpdateRequest.php` and `app/Features/Auth/Requests/TwoFactorAuthenticationRequest.php` (`App\Features\Auth\Requests\*`)
- [ ] T020 [US1] Migrate `SecurityController` from `app/Http/Controllers/Settings/SecurityController.php` to `app/Features/Auth/Controllers/SecurityController.php` (`App\Features\Auth\Controllers\SecurityController`) extending `App\Shared\Controllers\Controller`
- [ ] T021 [US1] Update `Auth` action and controller imports in `app/Providers/FortifyServiceProvider.php` and `routes/settings.php`
- [ ] T022 [US1] Regenerate Wayfinder actions (`php artisan wayfinder:generate --with-form --no-interaction`) and update `SecurityController` import to `@/actions/App/Features/Auth/Controllers/SecurityController` in `resources/js/pages/settings/security.tsx`
- [ ] T023 [US2] Remove empty legacy directories (`app/Actions/Fortify`, `app/Actions`, `app/Concerns`, `app/Http/Controllers/Settings`, `app/Http/Controllers`, `app/Http/Requests/Settings`, `app/Http/Requests`, `app/Http`) and run Slice 4 checkpoint (`composer dump-autoload`, `php artisan config:clear`, `vendor/bin/pint --dirty --format agent`, `composer types:check`, `npm run types:check`, `php artisan test --compact`)

**Checkpoint**: All 19 `app/` classes reside in `app/Features/{Auth,Users}`, `app/Shared`, or `app/Providers` with zero legacy directories remaining.

---

## Phase 5: User Story 2 & 3 — Align Test Layout & Upgrade Feature-Based `arch()` Guardrails (4 Tasks)

**Goal**: Align `tests/Feature/` subdirectories with the active Feature-Based structure (`Clarification Q4`) and replace Pest's flat `preset()->laravel()` with explicit Feature-Based `DAG`, `Shared` purity, and zero-empty-directory architecture guardrails (`FR-015`, `FR-017`, `SC-002`, `SC-003`).

**Independent Test**: `vendor/bin/pest --group=architecture --compact` and `php artisan test --compact` both pass green while actively blocking any future `Shared -> Features` import, `Users -> Auth` cycle, cross-feature HTTP import, legacy namespace, or empty directory under `app/`.

- [ ] T024 [P] [US3] Move `tests/Feature/Settings/ProfileUpdateTest.php` to `tests/Feature/Users/ProfileUpdateTest.php`, `tests/Feature/Settings/SecurityTest.php` to `tests/Feature/Auth/SecurityTest.php`, and `tests/Feature/RateLimitingTest.php` to `tests/Feature/Shared/RateLimitingTest.php`, removing empty `tests/Feature/Settings/`
- [ ] T025 [US2] Upgrade `tests/Architecture/LayerArchitectureTest.php` to replace `preset()->laravel()` with explicit Feature-Based rules: top-level `App` namespace restriction (`App\Features`, `App\Shared`, `App\Providers`), `Shared` purity (`not->toUse('App\Features')`, documenting `RoleName` and `PermissionName` as baseline cross-feature RBAC catalogs), unidirectional `DAG` (`App\Features\Users` `not->toUse('App\Features\Auth')`), prohibition of cross-feature `Controllers`/`Requests`/`Policies`/`Resources` imports, thin controllers (`not->toUse('Illuminate\Support\Facades\DB')`), no debug/unsafe globals (`dd`, `ddd`, `dump`, `env`, `exit`, `ray`), and strict types enforcement for all new files
- [ ] T026 [US2] Add an architecture assertion in `tests/Architecture/LayerArchitectureTest.php` verifying zero empty directories exist under `app/` (`SC-002`)
- [ ] T027 [US3] Run Slice 5 checkpoint (`vendor/bin/pint --dirty --format agent`, `composer types:check`, `vendor/bin/pest --group=architecture --compact`, `php artisan test --compact`)

**Checkpoint**: Test directories mirror active features (`Auth`, `Users`, `Shared`) and automated `arch()` guardrails protect all Feature-Based invariants.

---

## Phase 6: User Story 4 — Architecture Documentation & `001-bayan-qa-mvp` Synchronization (4 Tasks)

**Goal**: Publish the English architecture guide (`FR-018`, `AC-012`, `SC-007`) and synchronize active `001-bayan-qa-mvp` planning/task artifacts (`Clarification Q5`) for migrated `T007`–`T008` and upcoming `T009+` work so downstream tasks build directly into `app/Features/*` and `app/Shared/*`.

**Independent Test**: `docs/architecture/feature-based-architecture.md` cleanly passes Markdown formatting and enables placing any of the 9 cataloged domains without ambiguity; `specs/001-bayan-qa-mvp/{plan.md,tasks.md}` and `.specify/templates/*` contain zero contradictory flat-only instructions.

- [ ] T028 [P] [US4] Author English architecture reference guide in `docs/architecture/feature-based-architecture.md` covering directory layout, 9-domain ownership catalog (`Auth`, `Users`, `Languages`, `Questions`, `Answers`, `Comments`, `Categories`, `Tags`, `Versioning`), `Shared` admission gate, `DAG` rules, `#[UseFactory]`/`#[UseModel]` pattern, Wayfinder sync rule, testing layout, and step-by-step guide for adding a new feature
- [ ] T029 [P] [US4] Synchronize source-tree paths in `specs/001-bayan-qa-mvp/plan.md` to reference `app/Features/*`, `app/Shared/*`, and `app/Providers/*` per Clarification Q5
- [ ] T030 [US4] Synchronize target paths for migrated `T007` (`app/Shared/Enums/RoleName.php`), `T008` (`app/Shared/Enums/PermissionName.php`), and upcoming uncompleted tasks (`T009+`) in `specs/001-bayan-qa-mvp/tasks.md` so Phases 2A–10 create files directly inside `app/Features/{Languages,Auth,Users,Categories,Tags,Questions,Answers,Comments,Versioning}/` and `app/Shared/`
- [X] T031 [US4] Synchronize architecture path conventions in `.specify/templates/plan-template.md` and `.specify/templates/tasks-template.md` to match Constitution `v2.0.0` Principle I *(completed on 2026-12-26 via `/speckit-constitution`)*

**Checkpoint**: Governance, architecture docs, Spec Kit templates, and active `001-bayan-qa-mvp` paths are 100% aligned.

---

## Phase 7: Final Verification & Completion Report (3 Tasks)

**Purpose**: Run every `quickstart.md` structural and non-regression assertion and deliver the final Phase Completion Report confirming `AC-001`–`AC-012` and `SC-001`–`SC-007`.

- [ ] T032 Execute `quickstart.md` structural checks (`find app tests -type d -empty`, legacy namespace `grep`, `@/actions/App/Http/` `grep`, `php artisan route:list --except-vendor`) confirming zero empty folders, zero stale references, and 100% route/middleware parity (`FR-016`)
- [ ] T033 Execute full verification pipeline (`composer dump-autoload`, `composer lint:check`, `composer types:check`, `php artisan wayfinder:generate --with-form --no-interaction`, `npm run types:check`, `vendor/bin/pest --group=architecture --compact`, `php artisan test --compact`, and `./node_modules/.bin/vp check docs/architecture/feature-based-architecture.md`)
- [ ] T034 Deliver the 11-point Phase Completion Report verifying `AC-001`–`AC-012` and `SC-001`–`SC-007` with exact command outputs (separately documenting any pre-existing unrelated issues) and STOP for user review

---

## Dependencies & Execution Order

### Phase Dependencies

- **Phase 1 (Setup / Governance Gate)**: No dependencies — MUST be approved and executed first.
- **Phase 2 (Foundational — `Shared`)**: Depends on Phase 1 — BLOCKS Phases 3 and 4.
- **Phase 3 (`Features/Users` — MVP Slice)**: Depends on Phase 2 — establishes the `User` model & `ProfileValidationRules` that `Features/Auth` consumes unidirectionally.
- **Phase 4 (`Features/Auth`)**: Depends on Phase 3 (`Auth -> Users -> Shared` `DAG` ordering).
- **Phase 5 (Tests & `arch()` Guardrails)**: Depends on Phase 4 (finalizes test directories and removes last legacy allowances).
- **Phase 6 (Docs & Spec Synchronization)**: Depends on Phase 5 (documents and synchronizes the verified final structure).
- **Phase 7 (Final Verification)**: Depends on Phase 6.

### Parallel Opportunities

- **Phase 2**: `T003`, `T004`, `T005`, and `T006` touch distinct files and can run in parallel.
- **Phase 3**: `T011`, `T012`, and `T013` touch distinct files and can run in parallel before `T014`–`T017`.
- **Phase 4**: `T018` and `T019` touch distinct files and can run in parallel before `T020`–`T023`.
- **Phase 6**: `T028` and `T029` touch distinct documentation files and can run in parallel with `T031` (after checking no file overlap).

---

## Implementation Strategy

### Incremental Slice-by-Slice Delivery (Mandatory)

1. Approve and execute **Phase 1** (Governance amendment + baseline).
2. Approve and execute **Phase 2** (`Shared` foundation) → verify green checkpoint.
3. Approve and execute **Phase 3** (`Features/Users` MVP) → verify green checkpoint (`US1` + `US2` proven on real feature).
4. Approve and execute **Phase 4** (`Features/Auth`) → verify zero legacy `app/` directories + green checkpoint.
5. Approve and execute **Phase 5** (Test alignment + Feature-Based `arch()` guardrails) → verify green checkpoint.
6. Approve and execute **Phase 6** (Architecture guide + `001-bayan-qa-mvp` & template sync).
7. Execute **Phase 7** (Final structural & non-regression verification + Completion Report).

---

## Notes

- Zero database schema edits, zero migration changes, zero route URI/payload changes, and zero new Composer/NPM packages are part of this task list (`FR-016`).
- Future domains (`Languages`, `Questions`, `Answers`, `Comments`, `Categories`, `Tags`, `Versioning`) receive **no** empty placeholder folders here; they are created incrementally in `001-bayan-qa-mvp` starting at `T009` once Phase 6 completes.
