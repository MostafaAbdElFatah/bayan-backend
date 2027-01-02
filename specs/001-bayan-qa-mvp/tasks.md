---
description: 'Granular, small-task implementation checklist for BAYAN Phase 1 MVP (with Spatie Permission 5-role RBAC) grouped into approval-gated reviewable sub-phases'
---

# Tasks: BAYAN Phase 1 MVP — Multilingual Questions, Answers & Revision Review Platform

**Input**: Design documents from `specs/001-bayan-qa-mvp/` (`spec.md`, `plan.md`, `research.md`, `data-model.md`, `contracts/http-api-v1.md`, `contracts/inertia-ui-contracts.md`, `quickstart.md`)

**Prerequisites**: `plan.md` (required), `spec.md` (required), `research.md`, `data-model.md`, `contracts/`

**Tests**: MANDATORY per Constitution Principle V. Every sub-phase includes focused Pest `v5` tests (Unit, Feature, and `arch()` Architecture tests) targeting **100% line and measurable branch coverage** of relevant application code.

**Language**: All repository artifacts, code, comments, PHPDoc, migrations, tests, and docs MUST be authored in English (`en`).

**Granularity & Phase Gate Rule**: Every task is intentionally **small (1–2 tightly paired files, ~10–40 lines per action/method)** and grouped into small, cohesive sub-phases (`3–8 tasks` per sub-phase) for fast review and effortless refactoring. Per Constitution Principle VII, **explicit user approval is required before starting each phase/sub-phase or installing any package** (present the 9-point Pre-Phase Approval Request and STOP; after completing an approved group, run `vendor/bin/pint --dirty --format agent`, `composer types:check`, `npm run types:check`, and `php artisan test --compact`, deliver the 11-point Phase Completion Report, and STOP).

## Format: `[ID] [P?] [Story?] Description`

- **[P]**: Can run in parallel within the approved sub-phase (distinct files, no incomplete task dependencies)
- **[Story]**: Maps user-story phase tasks to `spec.md` stories (`[US1]` through `[US6]`)
- Every task names the exact repository-relative file path(s)

---

## Phase 1: Setup, Spatie Dependency Gate & Routing Baseline (6 Small Tasks)

**Purpose**: Obtain explicit Dependency Gate approval for `spatie/laravel-permission` (`FR-021`), mount `/api/v1` routing and Spatie middleware aliases, configure rate limiters (`FR-018`), and establish the Pest `v5` `arch()` guardrail suite.

- [x] T001 Request explicit Dependency Gate approval and install `spatie/laravel-permission` compatible with PHP 8.5 & Laravel 13, publishing `config/permission.php` in `composer.json` and `config/permission.php`
- [x] T002 Mount `routes/api.php` (`/api/v1` prefix) and register Spatie `role`, `permission`, and `role_or_permission` middleware aliases in `bootstrap/app.php`
- [x] T003 Create initial `/api/v1` route file placeholder in `routes/api.php`
- [x] T004 [P] Configure `public-read` (120/min), `authenticated-write` (30/min), and `auth` (6/min) rate limiters in `app/Providers/AppServiceProvider.php`
- [x] T005 [P] Create baseline Pest `v5` architecture test enforcing strict types, thin controllers, and layer boundaries in `tests/Architecture/LayerArchitectureTest.php`
- [x] T006 Verify clean baseline pipeline (`pint`, `phpstan`, `tsc`, `pest`, `wayfinder:generate`) across `composer.json` and `package.json`

**Checkpoint (STOP & Review)**: `spatie/laravel-permission`, `/api/v1` routing, rate limiters, and baseline `arch()` tests pass green.

---

## Phase 2: Foundational Domain Core (Blocking Prerequisites — 5 Small Sub-Phases)

**Purpose**: Small, reviewable enum, exception, migration, model, factory, seeder, notification, and middleware building blocks required before User Story 1–6 endpoints.

**⚠️ CRITICAL**: Complete and review Sub-Phases `2A → 2E` before starting User Story phases (`Phase 3+`).

### Sub-Phase 2A: Backed `TitleCase` Enums & Domain Exceptions (10 Small Tasks)

- [x] T007 [P] Create `RoleName` backed string enum (`SuperAdmin`, `Admin`, `Reviewer`, `Translator`, `User` — `FR-021`) in `app/Shared/Enums/RoleName.php`
- [x] T008 [P] Create `PermissionName` backed string enum (19 granular domain capabilities — `FR-021`) in `app/Shared/Enums/PermissionName.php`
- [x] T009 [P] Create `TextDirection` backed string enum (`Rtl`, `Ltr`) in `app/Shared/Enums/TextDirection.php`
- [x] T010 [P] Create `ContentStatus` backed string enum (`Pending`, `Approved`, `Rejected`) in `app/Shared/Enums/ContentStatus.php`
- [x] T011 [P] Create `VersionStatus` backed string enum (`Pending`, `Approved`, `Rejected`) in `app/Shared/Enums/VersionStatus.php`
- [x] T012 [P] Create `VersionCommentType` backed string enum (`General`, `ChangeRequest`, `Rejection`) in `app/Features/Versioning/Enums/VersionCommentType.php`
- [x] T013 [P] Create `CategoryType` backed integer enum (`Question = 1`, `Answer = 2`) in `app/Features/Categories/Enums/CategoryType.php` and broaden `toBeStringBackedEnums()` to `toBeEnums()->toImplement(BackedEnum::class)` in `tests/Architecture/LayerArchitectureTest.php` so both `string`- and `int`-backed enums pass
- [x] T014 [P] Create `MethodologyType` backed integer enum (`1..7`: `Descriptive` through `Deductive`, `FR-004`) in `app/Features/Answers/Enums/MethodologyType.php` (verified under the broadened `BackedEnum` architecture rule from `T013`)
- [x] T015 [P] Create content/version domain conflict exceptions (`app/Features/Versioning/Exceptions/StaleBaseVersionConflictException.php`, `app/Features/Questions/Exceptions/QuestionHasAnswersDeletionException.php`, `app/Features/Answers/Exceptions/UnpublishableAnswerException.php`)
- [x] T016 [P] Create governance protection exceptions (`app/Features/Languages/Exceptions/DefaultLanguageProtectedException.php`, `app/Features/Auth/Exceptions/SystemRoleProtectedException.php`, `app/Features/Auth/Exceptions/LastSuperAdminProtectedException.php`) and write unit tests in `tests/Unit/Enums/DomainEnumsAndExceptionsTest.php`

### Sub-Phase 2B: Spatie Permission, Users Status, Notifications, Languages & Taxonomy Migrations (7 Small Tasks)

- [x] T017 Publish and verify reversible Spatie Permission tables migration (`permissions`, `roles`, `model_has_permissions`, `model_has_roles`, `role_has_permissions`, `FR-021`) in `database/migrations/2026_12_26_000001_create_permission_tables.php`
- [x] T018 Define `is_active` index and `SoftDeletes` (`deleted_at` for account anonymization/deactivation, omitting `users.role`, `FR-020`, `FR-021`) on `users` in `database/migrations/0001_01_01_000000_create_users_table.php`
- [x] T019 Create reversible `notifications` table migration for queued review alerts (`FR-017`) in `database/migrations/2026_12_26_000003_create_notifications_table.php`
- [x] T020 Create reversible `languages` table migration (`code` unique, `direction`, `is_active`, `is_default`, `FR-001`) in `database/migrations/2026_12_26_000004_create_languages_table.php`
- [x] T021 Create reversible `categories` (`parent_id`, `type`, unique `slug`) and `category_translations` (`UNIQUE(category_id, language_id)`) migrations (`FR-002`, `FR-005`) in `database/migrations/2026_12_26_000005_create_categories_tables.php`
- [x] T022 Create reversible `tags` (unique `slug`) and `tag_translations` (`UNIQUE(tag_id, language_id)`) migrations (`FR-002`, `FR-006`) in `database/migrations/2026_12_26_000006_create_tags_tables.php`
- [x] T023 Write schema constraint and rollback feature tests for Sub-Phase 2B tables in `tests/Feature/Database/RbacAndTaxonomyMigrationsTest.php`

### Sub-Phase 2C: Q&A, Methodology, Pivot & Polymorphic Versioning Migrations (7 Small Tasks)

- [x] T024 Create reversible `questions` (`SoftDeletes`, `status`, `reviewed_by`, `reviewed_at`) and `question_translations` (`UNIQUE(question_id, language_id)`) migrations (`FR-002`, `FR-008`, `FR-020`) in `database/migrations/2026_12_26_000007_create_questions_tables.php`
- [x] T025 Create reversible `answers` (`SoftDeletes`, `status`, `reviewed_by`, `reviewed_at`) and `answer_translations` (`short_answer`, `detailed_answer`, `UNIQUE(answer_id, language_id)`) migrations (`FR-002`, `FR-004`, `FR-020`) in `database/migrations/2026_12_26_000008_create_answers_tables.php`
- [x] T026 Create reversible `response_methodology_steps` (`UNIQUE(answer_id, step_order)`) and `response_methodology_step_translations` (`UNIQUE(step_id, language_id)`) migrations (`FR-004`) in `database/migrations/2026_12_26_000009_create_response_methodology_steps_tables.php`
- [x] T027 Create reversible `comments` table migration (`question_id`, `user_id`, `body` with automatic text direction, `SoftDeletes`, `FR-008`, `FR-020`) in `database/migrations/2026_12_26_000010_create_comments_table.php`
- [x] T028 Create reversible pivot migrations for `categorizables` (polymorphic morph pivot with unique composite index), `question_tags`, and `related_questions` (`CHECK (question_id < related_question_id)`, `FR-005`, `FR-006`) in `database/migrations/2026_12_26_000011_create_taxonomy_and_related_pivots_tables.php`
- [x] T029 Create reversible `versions` (`jsonb` `snapshot`, `UNIQUE(versionable_type, versionable_id, version_number)`, `base_version_id` self-FK) and `version_comments` migrations (`FR-011`, `FR-014`) in `database/migrations/2026_12_26_000012_create_versions_tables.php`
- [x] T030 Create conditional PostgreSQL `GIN` 4-vector full-text search indexes migration (`SC-001`, `FR-003`) in `database/migrations/2026_12_26_000013_add_postgresql_gin_search_indexes.php` and verify constraints/rollbacks in `tests/Feature/Database/ContentAndVersioningMigrationsTest.php`

### Sub-Phase 2D: Small Focused Eloquent Models & Enforced Morph Map (9 Small Tasks)

- [x] T031 Extend `User` model with Spatie `HasRoles`, `SoftDeletes` (`isAnonymized()`), `is_active`, `#[Fillable]`, `casts()`, and authored/reviewed relations in `app/Features/Users/Models/User.php`
- [x] T032 [P] Create reusable `HasTranslations` and `HasVersions` model traits in `app/Shared/Traits/HasTranslations.php` and `app/Shared/Traits/HasVersions.php`
- [x] T033 [P] Create `Language` model (`#[Fillable]`, `casts()`, `active()`/`default()` scopes) in `app/Features/Languages/Models/Language.php`
- [x] T034 [P] Create `Category`, `CategoryTranslation`, and `Categorizable` models in `app/Features/Categories/Models/Category.php`, `app/Features/Categories/Models/CategoryTranslation.php`, and `app/Features/Categories/Models/Categorizable.php`
- [x] T035 [P] Create `Tag`, `TagTranslation`, and `QuestionTag` models in `app/Features/Tags/Models/Tag.php`, `app/Features/Tags/Models/TagTranslation.php`, and `app/Features/Tags/Models/QuestionTag.php`
- [x] T036 [P] Create `Question`, `QuestionTranslation`, and `RelatedQuestion` models (`SoftDeletes` on `Question`) in `app/Features/Questions/Models/Question.php`, `app/Features/Questions/Models/QuestionTranslation.php`, and `app/Features/Questions/Models/RelatedQuestion.php`
- [x] T037 [P] Create `Answer` (`SoftDeletes`) and `AnswerTranslation` models in `app/Features/Answers/Models/Answer.php` and `app/Features/Answers/Models/AnswerTranslation.php`
- [x] T038 [P] Create `ResponseMethodologyStep`, `ResponseMethodologyStepTranslation`, and `Comment` (`SoftDeletes`) models in `app/Features/Answers/Models/ResponseMethodologyStep.php`, `app/Features/Answers/Models/ResponseMethodologyStepTranslation.php`, and `app/Features/Comments/Models/Comment.php`
- [x] T039 Create `Version` (`json` cast on `snapshot`) and `VersionComment` models in `app/Features/Versioning/Models/Version.php` and `app/Features/Versioning/Models/VersionComment.php`, and register `Relation::enforceMorphMap([...])` (`'user'` + 9 versionable + 2 categorizable keys) in `app/Providers/AppServiceProvider.php`

### Sub-Phase 2E: Factories, 5-Role Seeder, `Gate::before`, Queued Notifications & Middleware (8 Small Tasks)

- [x] T040 [P] Add role/status states (`superAdmin()`, `admin()`, `reviewer()`, `translator()`, `inactive()`, `anonymized()`) to `database/factories/UserFactory.php` and create `LanguageFactory`, `CategoryFactory`, `CategoryTranslationFactory`, `TagFactory`, and `TagTranslationFactory` under `database/factories/`
- [x] T041 [P] Create `QuestionFactory`, `QuestionTranslationFactory`, `AnswerFactory`, `AnswerTranslationFactory`, `ResponseMethodologyStepFactory`, `ResponseMethodologyStepTranslationFactory`, `CommentFactory`, `VersionFactory`, and `VersionCommentFactory` with `pending()`/`approved()`/`rejected()` states under `database/factories/`
- [x] T042 Create repeatable `RoleAndPermissionSeeder` seeding all 19 `PermissionName` cases, the 5 `RoleName` baseline roles (`super-admin`, `admin`, `reviewer`, `translator`, `user`), and flushing `PermissionRegistrar` cache (`FR-021`) in `database/seeders/RoleAndPermissionSeeder.php`
- [x] T043 [P] Create repeatable `LanguageSeeder` (`ar` default `rtl`, `en` `ltr`) and `TaxonomySeeder` in `database/seeders/LanguageSeeder.php` and `database/seeders/TaxonomySeeder.php`
- [x] T044 Register `Gate::before` active `super-admin` universal bypass in `app/Providers/AppServiceProvider.php`
- [x] T045 [P] Create queued `afterCommit` notifications `SubmissionQueuedForReviewNotification` (targeting active users holding matching moderation permissions) and `SubmissionReviewedNotification` (`database` + `mail` channels, `FR-017`) in `app/Features/Versioning/Notifications/SubmissionQueuedForReviewNotification.php` and `app/Features/Versioning/Notifications/SubmissionReviewedNotification.php`
- [x] T046 Create `ResolveActiveLanguage` and `EnsureUserIsActive` middleware in `app/Shared/Middleware/`, register them in `bootstrap/app.php`, and share `locale` (`active`, `available`) plus `auth.user` `roles: string[]` and `permissions: string[]` in `app/Shared/Middleware/HandleInertiaRequests.php`
- [x] T047 Write foundational feature tests covering all 18 domain models, 5 seeded Spatie roles, 19 permissions, `Gate::before`, factories, seeders, and locale/active middleware in `tests/Feature/Foundation/CoreModelsAndSpatieRbacTest.php`

**Checkpoint (STOP & Review)**: All 24 tables, 8 Enums, morph maps, 5 Spatie roles, 19 permissions, queued notifications, and foundational middleware pass green.

---

## Phase 3: User Story 1 — Browse, Search & Read Multilingual Q&A Content (Priority: P1) 🎯 MVP

**Goal**: Enable Guests and signed-in users to switch active language (`rtl`/`ltr`), browse published questions, filter by category/tag, execute `< 200ms` 4-vector search strictly in the selected language, and view full question details with Q3 default-language fallback badge, dual-tier answers (`short_answer` + `detailed_answer`), ordered `1..7` methodology steps, and related questions (`FR-001`–`FR-006`, `FR-019`, `SC-001`, `SC-003`, `SC-006`, `SC-007`).

**Independent Test**: Seed published Arabic and English questions, answers, steps, categories, tags, and unapproved drafts; verify as Guest that listings and 4-vector search return only `approved` items in the selected language, direct detail links apply Q3 fallback with notice badge when missing a translation, and `pending`/`rejected`/soft-deleted records never leak.

### Sub-Phase 3A: US1 Automated Pest Tests (3 Small Tasks)

- [x] T048 [P] [US1] Write public listing, category/tag filtering, language switching, and draft-isolation feature tests in `tests/Feature/Questions/PublicQuestionBrowseTest.php`
- [x] T049 [P] [US1] Write 4-vector search (`question`, `answer`, `tag`, `category`) and `< 200ms` query-plan/N+1 regression feature tests in `tests/Feature/Search/FourVectorSearchTest.php`
- [x] T050 [P] [US1] Write question detail, dual-tier answer, ordered `1..7` methodology steps, related questions, and Q3 missing-translation fallback feature tests in `tests/Feature/Questions/PublicQuestionDetailAndFallbackTest.php`

### Sub-Phase 3B: US1 DTO, Search Service & Eloquent API Resources (6 Small Tasks)

- [x] T051 [P] [US1] Create `readonly` `SearchFilterData` DTO (`q`, `languageId`, `categorySlug`, `tagSlug`, `sort`, `perPage`) in `app/Features/Questions/DTOs/SearchFilterData.php`
- [x] T052 [P] [US1] Create `LanguageResource`, `CategoryResource` (hierarchical), and `TagResource` in `app/Features/Languages/Resources/LanguageResource.php`, `app/Features/Categories/Resources/CategoryResource.php`, and `app/Features/Tags/Resources/TagResource.php`
- [x] T053 [P] [US1] Create `MethodologyStepResource`, `AnswerResource` (`short_answer`, `detailed_answer`, ordered steps, citation anchors `FR-019`), and `CommentResource` in `app/Features/Answers/Resources/MethodologyStepResource.php`, `app/Features/Answers/Resources/AnswerResource.php`, and `app/Features/Comments/Resources/CommentResource.php`
- [x] T054 [P] [US1] Create `QuestionSummaryResource` and `QuestionDetailResource` (with `meta.fallback_applied` and `available_languages`) in `app/Features/Questions/Resources/QuestionSummaryResource.php` and `app/Features/Questions/Resources/QuestionDetailResource.php`
- [x] T055 [US1] Implement `SearchKnowledgeBaseService` (4-vector PostgreSQL `GIN` FTS + SQLite test-parity query, eager loading, zero `N+1`, strict `approved` active-language filter `FR-003`) in `app/Features/Questions/Services/SearchKnowledgeBaseService.php`
- [x] T056 [US1] Create `DemoKnowledgeSeeder` with bilingual (`ar`/`en`) + single-language (`ar`-only fallback) approved Q&A fixtures in `database/seeders/DemoKnowledgeSeeder.php`

### Sub-Phase 3C: US1 Thin API v1 & Inertia Web Controllers + Routes (4 Small Tasks)

- [x] T057 [P] [US1] Implement thin `app/Features/Languages/Controllers/LanguageController.php`, `app/Features/Categories/Controllers/CategoryController.php`, and `app/Features/Tags/Controllers/TagController.php` (`index` endpoints)
- [x] T058 [P] [US1] Implement thin `app/Features/Questions/Controllers/QuestionController.php` (`index`, `show` with Q3 fallback) and `app/Features/Questions/Controllers/SearchController.php` (`index`)
- [x] T059 [US1] Implement thin Inertia `PublicQuestionController` (`index`, `show` with `Inertia::defer()` for `relatedQuestions` and `comments`) in `app/Features/Questions/Controllers/PublicQuestionController.php`
- [x] T060 [US1] Register public `/api/v1/{languages,categories,tags,questions,search}` routes in `routes/api.php` and public Inertia discovery routes (`/`, `/questions`, `/questions/{question}`) in `routes/web.php`, then regenerate Wayfinder types

### Sub-Phase 3D: US1 RTL/LTR Inertia Reader Pages & Components (4 Small Tasks)

- [x] T061 [P] [US1] Update root HTML `<html lang dir>` directionality binding and header language switcher in `resources/js/shared/layouts/app-layout.tsx` and `resources/js/shared/components/navigation/language-switcher.tsx`
- [x] T062 [P] [US1] Create reusable `FallbackTranslationBanner` and `MethodologyStepsTimeline` (`1..7` epistemic badges) components in `resources/js/features/questions/components/fallback-translation-banner.tsx` and `resources/js/features/questions/components/methodology-steps-timeline.tsx`
- [x] T063 [US1] Implement public discovery & 4-vector search page (`questions/index`) using Wayfinder imports in `resources/js/features/questions/pages/index.tsx`
- [x] T064 [US1] Implement question detail page (`questions/show`) with dual-tier short/detailed answer tabs, methodology steps, fallback notice, and pulsing skeletons for deferred related questions/comments in `resources/js/features/questions/pages/show.tsx`

**Checkpoint (STOP & Review)**: User Story 1 (MVP Reader & 4-Vector Search) is 100% functional, refactored, and independently tested across API v1 and Inertia RTL/LTR UI.

---

## Phase 4: User Story 2 — Register, Authenticate & Manage Own Questions and Comments (Priority: P2)

**Goal**: Auto-assign the default `user` Spatie role on registration while blocking deactivated accounts (`is_active = false`), allow contributors (`questions.submit`) to submit new questions (held `pending` per Q1 and notifying `questions.moderate` reviewers `FR-017`), delete own unanswered questions (`409` once any answer exists per Q4), manage own comments (`comments.create`), and anonymize/deactivate accounts with historical records on profile deletion (`FR-007`, `FR-008`, `FR-017`, `FR-018`, `FR-020`, `FR-021`, `SC-003`, `SC-009`).

**Independent Test**: Register a new account (verify `user` Spatie role auto-assigned and injected `roles`/`permissions` ignored), verify `is_active = false` blocks sign-in, submit a new question (confirm `pending`, hidden from Guests, reviewers notified), post/edit/delete an own comment, verify deleting an answered question returns `409 QUESTION_HAS_ANSWERS`, and verify deleting an author's account detaches Spatie roles/permissions and anonymizes PII while preserving FKs.

### Sub-Phase 4A: US2 Automated Pest Tests (4 Small Tasks)

- [x] T065 [P] [US2] Write registration default `user` Spatie role assignment, role-injection rejection, and deactivated-account login block (`FR-007`, `FR-018`, `FR-021`) feature tests in `tests/Feature/Auth/RegistrationRoleAndActiveGuardTest.php`
- [x] T066 [P] [US2] Write authenticated question submission (`pending` gate Q1 + reviewer notification `FR-017`), own unanswered deletion, and answered-question deletion lock (`409` Q4) feature tests in `tests/Feature/Questions/ContributorQuestionLifecycleTest.php`
- [x] T067 [P] [US2] Write comment creation, update, soft-deletion, language validation, and cross-user `403` ownership feature tests in `tests/Feature/Comments/CommentLifecycleTest.php`
- [x] T068 [P] [US2] Write account deletion anonymization + Spatie role/permission detachment + last-`super-admin` lockout guard feature tests (`FR-020`, `FR-021`) in `tests/Feature/Users/AccountAnonymizationTest.php`

### Sub-Phase 4B: US2 Auth Guards, Policies, Custom Rules & FormRequests (5 Small Tasks)

- [x] T069 [US2] Update Fortify `CreateNewUser` to assign `RoleName::User->value` inside `DB::transaction` (ignoring any client role/permission input) and update `FortifyServiceProvider` to block `is_active === false` sign-ins in `app/Features/Auth/Actions/CreateNewUser.php` and `app/Providers/FortifyServiceProvider.php`
- [x] T070 [P] [US2] Create `MatchingCategoryType` validation rule (`CategoryType::Question` vs `CategoryType::Answer`, `FR-005`) in `app/Features/Categories/Rules/MatchingCategoryType.php` and unit test in `tests/Unit/Rules/MatchingCategoryTypeTest.php`
- [x] T071 [P] [US2] Create `QuestionPolicy` and `CommentPolicy` checking Spatie `PermissionName` capabilities (`questions.submit`, `questions.publish`, `questions.moderate`, `comments.create`, `comments.moderate`) and ownership/answered-deletion rules in `app/Features/Questions/Policies/QuestionPolicy.php` and `app/Features/Comments/Policies/CommentPolicy.php`
- [x] T072 [P] [US2] Create `StoreQuestionRequest` (stripping/prohibiting client `user_id`/`roles`/`permissions`/`status`) in `app/Features/Questions/Requests/StoreQuestionRequest.php`
- [x] T073 [P] [US2] Create `StoreCommentRequest` and `UpdateCommentRequest` in `app/Features/Comments/Requests/StoreCommentRequest.php` and `app/Features/Comments/Requests/UpdateCommentRequest.php`

### Sub-Phase 4C: US2 Single-Purpose Actions (6 Small Tasks)

- [x] T074 [US2] Implement `SubmitQuestion` Action (`DB::transaction`: creates `Question (pending)`, initial `QuestionTranslation (pending)`, `Version #1 (pending)`, syncs categories/tags, dispatches `SubmissionQueuedForReviewNotification`; supports direct `approved` publish when actor holds `questions.publish`) in `app/Features/Questions/Actions/SubmitQuestion.php`
- [x] T075 [US2] Implement `SoftDeleteQuestion` Action (`DB::transaction` + `lockForUpdate()`: throws `QuestionHasAnswersDeletionException` unless actor holds `questions.moderate` when answers exist) in `app/Features/Questions/Actions/SoftDeleteQuestion.php`
- [x] T076 [P] [US2] Implement `CreateComment` Action (records `Comment` and `Version #1`) in `app/Features/Comments/Actions/CreateComment.php`
- [x] T077 [P] [US2] Implement `UpdateComment` and `SoftDeleteComment` Actions in `app/Features/Comments/Actions/UpdateComment.php` and `app/Features/Comments/Actions/SoftDeleteComment.php`
- [x] T078 [US2] Implement `DeactivateOrAnonymizeUser` Action (`DB::transaction` + `lockForUpdate()`: enforces `LastSuperAdminProtectedException`, detaches Spatie roles/permissions, scrubs PII, revokes passkeys/sessions/2FA, sets `is_active = false` & `anonymized_at` when historical records exist) in `app/Features/Users/Actions/DeactivateOrAnonymizeUser.php`
- [x] T079 [US2] Refactor `ProfileController::destroy` to delegate to `DeactivateOrAnonymizeUser` (`FR-020`, Principle I) in `app/Features/Users/Controllers/ProfileController.php`

### Sub-Phase 4D: US2 Thin Controllers, Routes & Contributor Inertia UI (4 Small Tasks)

- [x] T080 [P] [US2] Add `store` and `destroy` actions to `app/Features/Questions/Controllers/QuestionController.php` and create `CommentController` (`store`, `update`, `destroy`) in `app/Features/Comments/Controllers/CommentController.php`
- [x] T081 [P] [US2] Create thin `app/Features/Questions/Controllers/ContributorQuestionController.php` (`create`, `store`, `destroy`) and `app/Features/Comments/Controllers/ContributorCommentController.php` (`store`, `update`, `destroy`)
- [x] T082 [US2] Wire permission-protected contributor question & comment routes in `routes/api.php` and `routes/web.php`, and regenerate Wayfinder actions
- [x] T083 [US2] Implement `questions/create` (with Q1 pending-approval notice) and inline comment composer/owner controls on `questions/show` in `resources/js/features/questions/pages/create.tsx`, `resources/js/features/questions/pages/show.tsx`, and `resources/js/features/questions/components/question-comments-section.tsx`

**Checkpoint (STOP & Review)**: User Story 2 registration `user` role assignment, contributor questions/comments, and user anonymization pass all Pest & Larastan checks.

---

## Phase 5: User Story 3 — Submit Community Answers Subject to Admin/Reviewer Approval (Priority: P2)

**Goal**: Enable contributors (`answers.submit`) to submit `pending` answers (with optional ordered `1..7` methodology steps) hidden from public discovery until reviewed by an actor holding `answers.moderate` (`reviewer`, `admin`, `super-admin`), allow actors with `answers.publish` (`admin`, `super-admin`) to publish official answers directly, strictly enforce the Q5 Publication Completeness Gate (`short_answer` + `detailed_answer` + `>= 1` `MethodologyStep` `1..7`), and deliver review notifications (`FR-004`, `FR-009`, `FR-010`, `FR-014`, `FR-017`, `SC-002`, `SC-003`, `SC-005`).

**Independent Test**: Submit an answer as `user` (verify `pending`, hidden from Guests/search, `answers.moderate` reviewers notified); verify approval by `reviewer` fails (`422`) if `short_answer`, `detailed_answer`, or `>= 1` methodology step is missing; add a step and approve as `reviewer` (verify `200`, reviewer attribution, public visibility, author notified); verify `translator` receives `403` on non-translation answer approval; test rejection without comment (`422`) vs. with comment (`200`).

### Sub-Phase 5A: US3 Automated Pest Tests (3 Small Tasks)

- [x] T084 [P] [US3] Write community answer submission (`pending` isolation) and `answers.publish` direct-publish feature tests in `tests/Feature/Answers/CommunityAndOfficialAnswerSubmissionTest.php`
- [x] T085 [P] [US3] Write Q5 Answer Publication Completeness Gate (`short_answer` + `detailed_answer` + `>= 1` step `1..7`) unit and feature tests in `tests/Unit/Services/EnsureAnswerPublishableServiceTest.php` and `tests/Feature/Answers/AnswerPublicationGateTest.php`
- [x] T086 [P] [US3] Write `reviewer`/`admin` answer & question approval, `translator` `403` denial, mandatory rejection comment, and notification (`Notification::fake()`) feature tests in `tests/Feature/Answers/AnswerReviewAndNotificationsTest.php`

### Sub-Phase 5B: US3 Publishability Validator, Policy, Rule & FormRequests (4 Small Tasks)

- [x] T087 [P] [US3] Create `DistinctMethodologyStepOrder` validation rule (rejects duplicate `step_order` or `methodology_type` outside `1..7`) in `app/Features/Answers/Rules/DistinctMethodologyStepOrder.php`
- [x] T088 [P] [US3] Implement `EnsureAnswerPublishableService` checking non-blank `short_answer`, `detailed_answer`, and `>= 1` translated `ResponseMethodologyStep` (`1..7`) in `app/Features/Answers/Services/EnsureAnswerPublishableService.php`
- [x] T089 [P] [US3] Create `AnswerPolicy` checking Spatie `answers.submit`, `answers.publish`, and `answers.moderate` permissions plus `pending` owner visibility in `app/Features/Answers/Policies/AnswerPolicy.php`
- [x] T090 [P] [US3] Create `StoreAnswerRequest` and `RejectSubmissionRequest` (requiring `comment_type` `rejection`\|`change_request` and non-empty `body`) in `app/Features/Answers/Requests/StoreAnswerRequest.php` and `app/Features/Versioning/Requests/RejectSubmissionRequest.php`

### Sub-Phase 5C: US3 Focused Answer & Initial-Submission Review Actions (5 Small Tasks)

- [x] T091 [US3] Implement `SubmitAnswer` Action (`DB::transaction`: creates `pending` `Answer`, `AnswerTranslation`, optional `ResponseMethodologySteps` + translations, `Version #1 (pending)`, notifies `answers.moderate` reviewers) in `app/Features/Answers/Actions/SubmitAnswer.php`
- [x] T092 [US3] Implement `PublishOfficialAnswer` Action (`answers.publish`: direct publish enforcing `EnsureAnswerPublishableService`, `reviewed_by`, `reviewed_at`) in `app/Features/Answers/Actions/PublishOfficialAnswer.php`
- [x] T093 [US3] Implement `ApproveAnswer` and `RejectAnswer` Actions (`DB::transaction` + `lockForUpdate()`, enforces `EnsureAnswerPublishableService` on approve and mandatory `VersionComment` on reject, notifies author) in `app/Features/Answers/Actions/ApproveAnswer.php` and `app/Features/Answers/Actions/RejectAnswer.php`
- [x] T094 [P] [US3] Implement `SoftDeleteAnswer` Action (unapproved author or `answers.moderate`) in `app/Features/Answers/Actions/SoftDeleteAnswer.php`
- [x] T095 [P] [US3] Implement `ApproveQuestion` (accepting optional reviewer-assigned `category_ids`, `tag_ids`, and `language_id` override) and `RejectQuestion` Actions (`questions.moderate`, `DB::transaction` + `lockForUpdate()`, mandatory `VersionComment` on reject, notifies author) in `app/Features/Questions/Actions/ApproveQuestion.php` and `app/Features/Questions/Actions/RejectQuestion.php`

### Sub-Phase 5D: US3 API/Web Endpoints & Answer Composer UI (3 Small Tasks)

- [x] T096 [P] [US3] Create thin `app/Features/Answers/Controllers/AnswerController.php` (`store`, `destroy`), `app/Features/Versioning/Controllers/MySubmissionsController.php` (`index`), and `app/Features/Versioning/Controllers/InitialSubmissionModerationController.php` (`approveQuestion`, `rejectQuestion`, `approveAnswer`, `rejectAnswer`)
- [x] T097 [US3] Create thin Inertia `app/Features/Answers/Controllers/ContributorAnswerController.php` (`store`, `destroy`) and `app/Features/Versioning/Controllers/MySubmissionsPageController.php` (`index`), register routes in `routes/api.php` and `routes/web.php`, and regenerate Wayfinder actions
- [x] T098 [US3] Implement dual-tier answer + 7-methodology step composer (`resources/js/features/questions/components/answer-composer.tsx`) on `resources/js/features/questions/pages/show.tsx` and contributor submission tracker (`pending`/`approved`/`rejected` + reviewer feedback) in `resources/js/features/submissions/pages/index.tsx`

**Checkpoint (STOP & Review)**: User Story 3 community & official answer workflows, Q5 completeness gate, and `reviewer`/`admin` moderation pass 100%.

---

## Phase 6: User Story 4 — Suggest Non-Destructive Edits & Inspect Revision History (Priority: P3)

**Goal**: Enable contributors (`versions.propose`, `translations.submit`) to propose non-destructive edits and new language translations across all 9 versionable entities without mutating live records, storing sequential `pending` `Version` snapshots linked to `base_version_id`, and expose role/permission-scoped revision history (`FR-008` Q1 own-question edits, `FR-011`, `FR-015`, `SC-003`, `SC-004`).

**Independent Test**: Propose an edit to a published question translation, answer translation, and methodology step as `user` and `translator` (including editing own published question per Q1); verify live public content remains untouched while `Version #2 (pending)` is queued; verify Guests inspecting history see only `approved` revision metadata while owners and authorized reviewers (`translator` for translations, `reviewer`/`admin`/`super-admin` for all) see `pending`/`rejected` revisions and comments.

### Sub-Phase 6A: US4 Automated Pest Tests (2 Small Tasks)

- [x] T099 [P] [US4] Write non-destructive edit proposal and new-language translation proposal tests across all 9 versionable types (including own-published-question edit Q1) in `tests/Feature/Versions/ProposeVersionEditTest.php`
- [x] T100 [P] [US4] Write role/permission-scoped revision history visibility tests (Guest approved-only lineage vs. Owner/`translator`/`reviewer`/`admin` visibility `FR-015`) in `tests/Feature/Versions/VersionHistoryVisibilityTest.php`

### Sub-Phase 6B: US4 Snapshot DTO, Policy & Validation Request (3 Small Tasks)

- [x] T101 [P] [US4] Create typed `readonly` snapshot validator/normalizer `VersionSnapshotSchema` covering all 9 versionable morph aliases in `app/Features/Versioning/DTOs/VersionSnapshotSchema.php` and unit test in `tests/Unit/DTOs/VersionSnapshotSchemaTest.php`
- [x] T102 [P] [US4] Create `VersionPolicy` (`viewHistory`, `viewSnapshot`, `propose`, `review`) distinguishing `versions.review.translations` (`translator` on `*_translation` targets) from `versions.review.content` (`reviewer`/`admin`/`super-admin` on all targets) in `app/Features/Versioning/Policies/VersionPolicy.php`
- [x] T103 [US4] Create `StoreVersionProposalRequest` validating `versionable_type`, live/non-deleted target existence, `base_version_id`, and typed `snapshot` payload in `app/Features/Versioning/Requests/StoreVersionProposalRequest.php`

### Sub-Phase 6C: US4 Edit Proposal Action, Resources & Endpoints + UI (4 Small Tasks)

- [x] T104 [US4] Implement `ProposeVersionEdit` Action (`DB::transaction` + `lockForUpdate()` on sequence calculation: allocates next `version_number`, links `base_version_id`, leaves live table untouched, dispatches `SubmissionQueuedForReviewNotification` to matching content/translation reviewers) in `app/Features/Versioning/Actions/ProposeVersionEdit.php`
- [x] T105 [P] [US4] Create `VersionHistoryResource` and `VersionCommentResource` (redacting non-approved snapshot bodies and private review comments for unauthorized viewers `FR-015`) in `app/Features/Versioning/Resources/VersionHistoryResource.php` and `app/Features/Versioning/Resources/VersionCommentResource.php`
- [x] T106 [US4] Implement thin `VersionController` (`store`, `history`) in `app/Features/Versioning/Controllers/VersionController.php` and Inertia `VersionHistoryController` in `app/Features/Versioning/Controllers/VersionHistoryController.php`, register routes, and regenerate Wayfinder actions
- [x] T107 [US4] Implement "Suggest Edit / Add Translation" drawer (`resources/js/features/versions/components/suggest-version-proposal-drawer.tsx`) on `resources/js/features/questions/pages/show.tsx` and revision lineage timeline page in `resources/js/features/versions/pages/history.tsx`

**Checkpoint (STOP & Review)**: User Story 4 non-destructive polymorphic versioning and permission-scoped audit history are complete and tested.

---

## Phase 7: User Story 5 — Review, Compare, Approve & Reject Versions (Priority: P3)

**Goal**: Deliver the permission-scoped moderation queue (`translator` for translations, `reviewer`/`admin`/`super-admin` for full queue), field-level side-by-side comparison (`base_version` vs. `snapshot`), atomic `DB::transaction` + `lockForUpdate()` version promotion, Q2 stale `base_version_id` conflict detection (`409 STALE_BASE_VERSION`) with mandatory `change_request` rejection or manual `merge-resolve`, and typed `VersionComment` threads (`FR-012`, `FR-013`, `FR-014`, `FR-021`, `SC-004`, `SC-005`, `SC-008`).

**Independent Test**: Queue two competing `pending` edits (`V2`, `V3`) from `base_version_id = V1`; verify `translator` can review `*_translation` versions but gets `403` on non-translation versions while `reviewer` reviews both; approve `V2` (atomic live promotion); verify approving `V3` returns `409 STALE_BASE_VERSION`; verify rejecting `V3` without comment returns `422`; resolve `V3` via `change_request` rejection and `merge-resolve` (`V4` based on `V2`).

### Sub-Phase 7A: US5 Automated Pest Concurrency, Conflict & Role-Scope Tests (4 Small Tasks)

- [x] T108 [P] [US5] Write unit tests for field-by-field bilingual snapshot diffing and stale base-version detection in `tests/Unit/Services/VersionDiffServiceTest.php`
- [x] T109 [P] [US5] Write atomic approval promotion, soft-deleted target block (`409 TARGET_DELETED`), and Q5 completeness-gate check during answer-related version approval in `tests/Feature/Moderation/ApproveVersionAtomicityTest.php`
- [x] T110 [P] [US5] Write Q2 concurrent stale `base_version_id` conflict (`409`), mandatory rejection comment (`422`), and manual `merge-resolve` feature tests in `tests/Feature/Moderation/VersionConflictResolutionTest.php`
- [x] T111 [P] [US5] Write `translator` (`versions.review.translations`) vs. `reviewer` (`versions.review.content`) moderation scope boundary tests in `tests/Feature/Moderation/RoleScopedModerationAccessTest.php`

### Sub-Phase 7B: US5 Diff Service, DTO & Moderation FormRequests (3 Small Tasks)

- [x] T112 [P] [US5] Implement `VersionDiffData` DTO and `VersionDiffService` computing field-level before/after diffs and `hasBaseConflict` flag (`FR-012`) in `app/Features/Versioning/DTOs/VersionDiffData.php` and `app/Features/Versioning/Services/VersionDiffService.php`
- [x] T113 [P] [US5] Create `VersionDiffResource` in `app/Features/Versioning/Resources/VersionDiffResource.php`
- [x] T114 [P] [US5] Create `RejectVersionRequest`, `MergeResolveVersionRequest`, and `StoreVersionCommentRequest` under `app/Features/Versioning/Requests/`

### Sub-Phase 7C: US5 Transactional Moderation Actions (4 Small Tasks)

- [x] T115 [US5] Implement `ApproveVersion` Action (`DB::transaction` + `lockForUpdate()` on target & versions: checks soft-delete, verifies `base_version_id === latestApprovedVersion.id` else throws `StaleBaseVersionConflictException`, enforces `EnsureAnswerPublishableService` when answer-scoped, promotes `snapshot` to live model, notifies submitter) in `app/Features/Versioning/Actions/ApproveVersion.php`
- [x] T116 [P] [US5] Implement `RejectVersion` Action (`DB::transaction`: requires `rejection` or `change_request` `VersionComment`, marks `rejected`, notifies submitter `FR-014`) in `app/Features/Versioning/Actions/RejectVersion.php`
- [x] T117 [US5] Implement `MergeResolveVersionConflict` Action (Q2: creates & approves new merged `Version` based on current latest approved version and marks stale proposal `rejected` with mandatory explanatory `VersionComment` inside one `DB::transaction`) in `app/Features/Versioning/Actions/MergeResolveVersionConflict.php`
- [x] T118 [P] [US5] Implement `AddVersionComment` Action (`general`, `change_request`, `rejection`) in `app/Features/Versioning/Actions/AddVersionComment.php`

### Sub-Phase 7D: US5 Moderation API & Editorial Diff Studio Inertia UI (4 Small Tasks)

- [x] T119 [P] [US5] Implement thin `VersionModerationController` (`index`, `compare`, `approve`, `reject`, `mergeResolve`, `storeComment`) in `app/Features/Versioning/Controllers/VersionModerationController.php`
- [x] T120 [US5] Implement thin Inertia `ModerationStudioController` (`index`, `show`) in `app/Features/Versioning/Controllers/ModerationStudioController.php`, register permission-guarded `/api/v1/admin/moderation/*` and `/admin/moderation*` routes, and regenerate Wayfinder actions
- [x] T121 [P] [US5] Create reusable `SideBySideSnapshotDiff` component (RTL/LTR-aware field diff + stale-base conflict alert) in `resources/js/features/admin/components/moderation/side-by-side-snapshot-diff.tsx`
- [x] T122 [US5] Implement permission-aware moderation queue (`admin/moderation/index`) and Editorial Diff Studio (`admin/moderation/show`) in `resources/js/features/admin/pages/moderation/index.tsx` and `resources/js/features/admin/pages/moderation/show.tsx`

**Checkpoint (STOP & Review)**: User Story 5 Editorial Diff Studio, atomic version promotion, Q2 conflict resolution, and `translator`/`reviewer` queue scoping pass all tests.

---

## Phase 8: User Story 6 — Manage Languages, Taxonomy, Related Links, Users & Spatie Roles/Permissions (Priority: P3)

**Goal**: Deliver granular governance over active languages (`languages.manage`), cycle-free hierarchical categories (`categories.manage`), multilingual tags (`tags.manage`), canonical bidirectional related-question links (`related-questions.manage`), user active-status & multi-role/direct-permission assignments (`users.manage` / `roles.manage`), and `super-admin` custom Role & Permission matrix management (`roles.manage`) protecting the 5 system roles and last active `super-admin` (`FR-001`, `FR-005`, `FR-006`, `FR-016`, `FR-018`, `FR-020`, `FR-021`, `SC-006`, `SC-009`).

**Independent Test**: Verify single-default language lock (`409`), category cycle block (`422`), canonical related-question self-link/duplicate block; as `super-admin`, create/update/delete a custom role, confirm deleting any of the 5 system roles returns `409 SYSTEM_ROLE_PROTECTED`, assign multiple roles/direct permissions to a user, confirm `admin` cannot modify a `super-admin` (`403`), and confirm revoking `super-admin` from the last active `super-admin` returns `409 LAST_SUPER_ADMIN_PROTECTED`.

### Sub-Phase 8A: US6 Automated Pest Governance & Spatie RBAC Matrix Tests (4 Small Tasks)

- [x] T123 [P] [US6] Write language CRUD, single-default invariant, and default-deactivation block (`409`) feature tests in `tests/Feature/Admin/LanguageManagementTest.php`
- [x] T124 [P] [US6] Write hierarchical category cycle prevention (`NoCategoryParentCycle`), tag CRUD, and canonical bidirectional `related_questions` feature tests in `tests/Feature/Admin/TaxonomyAndRelatedQuestionsTest.php`
- [x] T125 [P] [US6] Write user active-status, multi-role/direct-permission sync, non-`super-admin` escalation block (`403`), and last-`super-admin` lockout protection (`409`) feature tests in `tests/Feature/Admin/UserAuthorizationGovernanceTest.php`
- [x] T126 [P] [US6] Write custom Spatie Role CRUD, read-only `PermissionName` catalog listing, and 5-system-role deletion/rename block (`409 SYSTEM_ROLE_PROTECTED`) feature tests in `tests/Feature/Admin/SpatieRolePermissionManagementTest.php`

### Sub-Phase 8B: US6 Cycle Rule, Policies, Resources & FormRequests (7 Small Tasks)

- [x] T127 [P] [US6] Implement `NoCategoryParentCycle` rule (walks ancestor `parent_id` chain and checks matching `CategoryType`, `FR-005`) in `app/Features/Categories/Rules/NoCategoryParentCycle.php` and unit test in `tests/Unit/Rules/NoCategoryParentCycleTest.php`
- [x] T128 [P] [US6] Create `app/Features/Languages/Policies/LanguagePolicy.php`, `app/Features/Categories/Policies/CategoryPolicy.php`, and `app/Features/Tags/Policies/TagPolicy.php` checking `languages.manage`, `categories.manage`, and `tags.manage` permissions
- [x] T129 [P] [US6] Create `UserPolicy` and `RolePolicy` enforcing `users.manage` vs. `roles.manage`, blocking non-`super-admin` mutations on `super-admin` users, and protecting the 5 `RoleName` system roles in `app/Features/Users/Policies/UserPolicy.php` and `app/Features/Auth/Policies/RolePolicy.php`
- [x] T130 [P] [US6] Create `RoleResource`, `PermissionResource`, and `AdminUserResource` in `app/Features/Auth/Resources/RoleResource.php`, `app/Features/Auth/Resources/PermissionResource.php`, and `app/Features/Users/Resources/AdminUserResource.php`
- [x] T131 [P] [US6] Create `StoreLanguageRequest` and `UpdateLanguageRequest` in `app/Features/Languages/Requests/StoreLanguageRequest.php` and `app/Features/Languages/Requests/UpdateLanguageRequest.php`
- [x] T132 [P] [US6] Create `app/Features/Categories/Requests/{StoreCategoryRequest,UpdateCategoryRequest}.php`, `app/Features/Tags/Requests/{StoreTagRequest,UpdateTagRequest}.php`, and `app/Features/Questions/Requests/LinkRelatedQuestionRequest.php`
- [x] T133 [P] [US6] Create `app/Features/Users/Requests/{UpdateUserStatusRequest,SyncUserAuthorizationRequest}.php` and `app/Features/Auth/Requests/{StoreCustomRoleRequest,UpdateCustomRoleRequest}.php` (validating permissions strictly against `App\Shared\Enums\PermissionName` enum cases)

### Sub-Phase 8C: US6 Small Focused Governance & Spatie Role Actions (6 Small Tasks)

- [x] T134 [P] [US6] Implement `CreateLanguage`, `UpdateLanguage`, and `SetDefaultLanguage` Actions (`DB::transaction` + `lockForUpdate()`, throws `DefaultLanguageProtectedException` if deactivating current default) under `app/Features/Languages/Actions/`
- [x] T135 [P] [US6] Implement `CreateCategory`, `UpdateCategory`, and `DeleteCategory` Actions (recording translation `Version #1`) under `app/Features/Categories/Actions/`
- [x] T136 [P] [US6] Implement `CreateTag`, `UpdateTag`, and `DeleteTag` Actions under `app/Features/Tags/Actions/` and `SyncRelatedQuestions` (canonical `(min_id, max_id)` pair) under `app/Features/Questions/Actions/SyncRelatedQuestions.php`
- [x] T137 [P] [US6] Implement `UpdateUserStatus` Action (`DB::transaction` + `lockForUpdate()`: enforces `LastSuperAdminProtectedException` and revokes active sessions on deactivation) in `app/Features/Users/Actions/UpdateUserStatus.php`
- [x] T138 [P] [US6] Implement `SyncUserAuthorization` Action (`DB::transaction` + `lockForUpdate()`: syncs Spatie roles & direct permissions, blocks non-`super-admin` granting `super-admin`, enforces `LastSuperAdminProtectedException`, flushes `PermissionRegistrar`) in `app/Features/Users/Actions/SyncUserAuthorization.php`
- [x] T139 [P] [US6] Implement `CreateCustomRole`, `UpdateRolePermissions`, and `DeleteCustomRole` Actions (throwing `SystemRoleProtectedException` on any of the 5 `RoleName` baseline roles and flushing `PermissionRegistrar`) under `app/Features/Auth/Actions/`

### Sub-Phase 8D: US6 Governance Controllers, Routes & Inertia UI (6 Small Tasks)

- [x] T140 [P] [US6] Implement thin `app/Features/Languages/Controllers/AdminLanguageController.php`, `app/Features/Categories/Controllers/AdminCategoryController.php`, `app/Features/Tags/Controllers/AdminTagController.php`, and `app/Features/Questions/Controllers/AdminRelatedQuestionController.php`
- [x] T141 [P] [US6] Implement thin `app/Features/Users/Controllers/AdminUserController.php` (`index`, `update`, `syncAuthorization`), `app/Features/Auth/Controllers/AdminRoleController.php` (`index`, `store`, `update`, `destroy`), and `app/Features/Auth/Controllers/AdminPermissionController.php` (`index`)
- [x] T142 [US6] Implement thin Inertia `app/Features/Categories/Controllers/TaxonomyManagementController.php`, `app/Features/Users/Controllers/UserManagementController.php`, and `app/Features/Auth/Controllers/RoleManagementController.php`, register permission-guarded `/api/v1/admin/*` and `/admin/{taxonomy,users,roles}` routes, and regenerate Wayfinder actions
- [x] T143 [P] [US6] Implement Admin Languages, Categories, Tags & Related Questions page in `resources/js/features/admin/pages/taxonomy/index.tsx`
- [x] T144 [P] [US6] Implement Admin Users & Multi-Role/Direct-Permission Assignment page in `resources/js/features/admin/pages/users/index.tsx`
- [x] T145 [US6] Implement `super-admin` Roles & 19-Permission Matrix management page in `resources/js/features/admin/pages/roles/index.tsx`

**Checkpoint (STOP & Review)**: All 6 User Stories and all 21 Functional Requirements (`FR-001`–`FR-021`) are implemented, reviewed, and independently verified.

---

## Phase 9: Comprehensive Pest Verification, Coverage (`100%` Target) & Performance Audit (6 Small Tasks)

**Purpose**: Consolidate Constitution Principle V & Principle VI quality gates (aligned with `project.md` Phases 8 & 9). **Note**: Installing any optional Phase 8 package (`pest-plugin-browser`, snapshot plugin, `infection/infection`) requires a separate explicit Dependency Gate approval before touching `composer.json`.

- [x] T146 [P] Expand `tests/Architecture/LayerArchitectureTest.php` to verify every controller, model, action, enum, DTO, request, policy, and resource obeys Constitution Principles I & II (method/class boundaries, no `DB::` in controllers, `TitleCase` enums, strict types)
- [x] T147 [P] Add deterministic JSON API response structure & revision-diff contract regression tests in `tests/Feature/Api/ApiContractRegressionTest.php`
- [x] T148 [P] Add `DB::enableQueryLog()` N+1 query ceiling assertions (including cached Spatie `PermissionRegistrar` checks) and `< 200ms` P95 4-vector search benchmark test (`SC-001`, `SC-007`, `SC-008`) in `tests/Feature/Performance/QueryCountAndSearchLatencyTest.php`
- [x] T149 [P] Add holistic 6-tier RBAC & privilege-escalation security boundary test matrix covering every endpoint across `Guest`, deactivated `User`, `user`, `translator`, `reviewer`, `admin`, and `super-admin` (`FR-018`, `FR-021`, `SC-009`) in `tests/Feature/Security/RbacAndPrivilegeBoundaryTest.php`
- [x] T150 Execute `PCOV` / `Xdebug` line and branch coverage audit across `app/` targeting **100% relevant application coverage**, adding missing edge/branch unit & feature tests under `tests/Unit/` and `tests/Feature/` and documenting any justified exclusions
- [x] T151 Request explicit user decision on optional Phase 8 plugins (`pest-plugin-browser`, snapshot plugin, `infection/infection` mutation testing, `k6` load script); if approved, run and record mutation/browser/stress reports

**Checkpoint (STOP & Review)**: 100% target coverage audit, `arch()` rules, N+1 ceilings, and 6-tier Spatie security matrix verified green.

---

## Phase 10: Technical Documentation, Refactoring Pass & Final Audit (5 Small Tasks)

**Purpose**: Deliver complete English technical documentation and final code quality sign-off (`project.md` Phase 10).

- [x] T152 [P] Author concise English architecture, Spatie 5-role RBAC, & polymorphic versioning documentation in `docs/architecture/phase1-mvp-architecture.md`
- [x] T153 [P] Author English 24-table normalized database & index reference documentation in `docs/database/phase1-schema.md`
- [x] T154 [P] Author English `/api/v1` endpoint, Spatie permission requirements, status-code, and authentication documentation in `docs/api/v1-reference.md`
- [x] T155 Update `README.md` setup, testing, seeders, 5 baseline roles, and deployment instructions in `README.md`
- [x] T156 Run final full verification (`vendor/bin/pint --dirty --format agent`, `composer ci:check`, `quickstart.md` walkthrough) and complete the Mandatory Code Review Checklist across `app/`, `database/`, `routes/`, `resources/js/`, and `tests/`

---

## Dependencies & Execution Order

### Phase & Story Dependency Graph

- **Phase 1 (Setup & Spatie Dependency Gate)** → blocks **Phase 2 (Foundational `2A → 2B → 2C → 2D → 2E`)**
- **Phase 2 (Foundational — includes 5 Spatie roles, 19 permissions, & queued notifications)** → blocks all User Story phases (`Phases 3–8`)
- **Phase 3 (`US1` — P1 Browse, 4-Vector Search & Read MVP)**: Depends ONLY on Phase 2 → **Shippable MVP Increment**
- **Phase 4 (`US2` — P2 Registration `user` Role, Contributor Questions/Comments & Anonymization)**: Depends ONLY on Phase 2 (queued notifications already available from `T045`)
- **Phase 5 (`US3` — P2 Community Answers, Q5 Completeness Gate & `reviewer`/`admin` Moderation)**: Depends on Phase 2 (uses `Question` records)
- **Phase 6 (`US4` — P3 Non-Destructive Edit Proposals & Permission-Scoped History)**: Depends on Phase 2
- **Phase 7 (`US5` — P3 Editorial Diff Studio, Conflict Resolution & `translator`/`reviewer` Queue Scoping)**: Depends on `US4` (`ProposeVersionEdit` & `VersionSnapshotSchema`) and `US3` (`EnsureAnswerPublishableService`)
- **Phase 8 (`US6` — P3 Languages, Taxonomy, Related Links, Users & Spatie Role/Permission Matrix)**: Depends ONLY on Phase 2 (can run independently of `US4`/`US5`)
- **Phase 9 (Comprehensive Verification & 100% Coverage)** → depends on Phases 3–8
- **Phase 10 (Documentation & Final Audit)** → depends on Phase 9

### Parallel Opportunities Within Each Approved Sub-Phase

- **Sub-Phase 2A**: `T007`–`T016` (all 8 Enums + Domain Exception groups live in separate files).
- **Sub-Phase 2D**: `T032`–`T038` (small independent model files).
- **User Story Sub-Phases (`3A`–`8A` tests, `*B` FormRequests/Policies/Resources, `8C` Governance & Role Actions)**: All `[P]` tasks touch distinct files and execute cleanly in parallel once their sub-phase is approved.

---

## Parallel Execution Examples

### Example 1 — User Story 1 (`Sub-Phase 3A` & `3B`)

```text
# Parallel test authoring (Sub-Phase 3A):
T048: tests/Feature/Questions/PublicQuestionBrowseTest.php
T049: tests/Feature/Search/FourVectorSearchTest.php
T050: tests/Feature/Questions/PublicQuestionDetailAndFallbackTest.php

# Parallel DTO & API Resource authoring (Sub-Phase 3B):
T051: app/Features/Questions/DTOs/SearchFilterData.php
T052: app/Features/{Languages,Categories,Tags}/Resources/{LanguageResource,CategoryResource,TagResource}.php
T053: app/Features/{Answers,Comments}/Resources/{MethodologyStepResource,AnswerResource,CommentResource}.php
T054: app/Features/Questions/Resources/{QuestionSummaryResource,QuestionDetailResource}.php
```

### Example 2 — User Story 6 (`Sub-Phase 8A` & `8C` — Spatie Role & Taxonomy Governance)

```text
# Parallel governance & Spatie RBAC matrix tests (Sub-Phase 8A):
T123: tests/Feature/Admin/LanguageManagementTest.php
T124: tests/Feature/Admin/TaxonomyAndRelatedQuestionsTest.php
T125: tests/Feature/Admin/UserAuthorizationGovernanceTest.php
T126: tests/Feature/Admin/SpatieRolePermissionManagementTest.php

# Parallel single-responsibility governance Actions (Sub-Phase 8C):
T137: app/Features/Users/Actions/UpdateUserStatus.php
T138: app/Features/Users/Actions/SyncUserAuthorization.php
T139: app/Features/Auth/Actions/{CreateCustomRole,UpdateRolePermissions,DeleteCustomRole}.php
```

---

## Implementation Strategy

1. **Approval-Gated Micro-Sub-Phase Cadence (Constitution Principle VII)**:
    - Execute **one approved sub-phase (`3–10 small tasks`) at a time** so every diff stays compact, easy to review, and trivial to refactor before moving forward.
2. **MVP First (`Phases 1 → 2 → 3 / US1`)**:
    - Complete Setup + Spatie Permission Foundational Core + `US1` to validate normalized multilingual translations, 5 seeded roles, RTL/LTR switching, Q3 direct-link fallback, dual-tier answers + 7-methodology steps, and `< 200ms` 4-vector search end-to-end.
3. **Incremental Collaborative & Role-Scoped Editorial Layers (`Phases 4 → 8`)**:
    - Layer registration `user` role & contributor questions/comments (`US2`), pending community answers + Q5 completeness gate (`US3`), non-destructive edit snapshots (`US4`), `translator`/`reviewer` Editorial Diff Studio + Q2 conflict resolution (`US5`), and full taxonomy/language/user/`super-admin` Role-Permission Matrix administration (`US6`).
4. **Hardening & Sign-Off (`Phases 9 → 10`)**:
    - Verify 100% target coverage, `arch()` compliance, N+1 ceilings, 6-tier security matrix, and complete English documentation.

---

## Phase 11: Convergence

- [x] T157 Restrict granting or revoking the `admin` role strictly to active `super-admin` actors in `app/Features/Users/Policies/UserPolicy.php`, `app/Features/Users/Requests/SyncUserAuthorizationRequest.php`, `app/Features/Users/Actions/SyncUserAuthorization.php`, and `tests/Feature/Admin/UserAuthorizationGovernanceTest.php` per FR-021 (contradicts)
- [x] T158 Add language filtering to the moderation queue backend and expose entity-type and language filter controls on the moderation queue page in `app/Features/Versioning/Services/VersionModerationQueueService.php`, `app/Features/Versioning/Controllers/VersionModerationController.php`, `app/Features/Versioning/Controllers/ModerationStudioController.php`, `resources/js/features/admin/pages/moderation/index.tsx`, and `tests/Feature/Moderation/RoleScopedModerationAccessTest.php` per US5/AC1 (partial)
- [x] T159 Handle duplicate pending translation proposals for the same entity and language by updating the submitter's own pending draft or appending a sequential pending version snapshot in `app/Features/Versioning/Actions/ProposeVersionEdit.php` and `tests/Feature/Versions/ProposeVersionEditTest.php` per FR-011, Edge Case 6 (partial)
- [x] T160 Add a reviewer workflow and endpoint to attach missing ordered methodology steps (`1..7`) to a pending community answer prior to approval in `app/Features/Answers/Actions/ApproveAnswer.php`, `app/Features/Versioning/Controllers/InitialSubmissionModerationController.php`, `resources/js/features/admin/pages/moderation/index.tsx`, and `tests/Feature/Answers/AnswerPublicationGateTest.php` per FR-010 (partial)
- [x] T161 Rank 4-vector search results by match relevance (`ts_rank` on PostgreSQL and matched-vector priority weighting on SQLite) before chronological tie-breaking when a search query `q` is present in `app/Features/Questions/Services/SearchKnowledgeBaseService.php` and `tests/Feature/Search/FourVectorSearchTest.php` per US1/AC3 (partial)
- [x] T162 Add `User::isAnonymized(): bool` on `app/Features/Users/Models/User.php`, consume it in `app/Features/Users/Resources/AdminUserResource.php`, and verify unit and feature coverage in `tests/Feature/Users/AccountAnonymizationTest.php` per T031 (partial)
- [x] T163 Update `docs/architecture/feature-based-architecture.md` directory trees, feature statuses (`Active`), `App\Shared` sub-namespaces, and `App\Providers` inventory to match the implemented codebase per Constitution I, T152 (partial)
