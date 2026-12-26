---
description: 'Granular, small-task implementation checklist for BAYAN Phase 1 MVP grouped into approval-gated reviewable phases'
---

# Tasks: BAYAN Phase 1 MVP — Multilingual Questions, Answers & Revision Review Platform

**Input**: Design documents from `specs/001-bayan-qa-mvp/` (`spec.md`, `plan.md`, `research.md`, `data-model.md`, `contracts/http-api-v1.md`, `contracts/inertia-ui-contracts.md`, `quickstart.md`)

**Prerequisites**: `plan.md` (required), `spec.md` (required), `research.md`, `data-model.md`, `contracts/`

**Tests**: MANDATORY per Constitution Principle V. Every sub-phase includes focused Pest `v5` tests (Unit, Feature, and `arch()` Architecture tests) targeting **100% line and measurable branch coverage** of relevant application code.

**Language**: All repository artifacts, code, comments, PHPDoc, migrations, tests, and docs MUST be authored in English (`en`).

**Granularity & Phase Gate Rule**: Tasks are intentionally **small (1 file or 1 atomic concern, ~10–40 lines per method/action)** and grouped into small, cohesive sub-phases (`4–8 tasks` per sub-phase) for fast code review and clean refactoring. Per Constitution Principle VII, **explicit user approval is required before starting each phase/sub-phase** (present the 9-point Pre-Phase Approval Request and STOP; after completing an approved phase, run `vendor/bin/pint --dirty --format agent`, `composer types:check`, `npm run types:check`, and `php artisan test --compact`, deliver the 11-point Phase Completion Report, and STOP).

## Format: `[ID] [P?] [Story?] Description`

- **[P]**: Can run in parallel within the approved sub-phase (distinct files, no incomplete task dependencies)
- **[Story]**: Maps user-story phase tasks to `spec.md` stories (`[US1]` through `[US6]`)
- Every task names the exact repository-relative file path

---

## Phase 1: Setup & Routing Baseline (5 Small Tasks)

**Purpose**: Mount `/api/v1` routing, configure rate limiters (`FR-018`), establish the Pest `v5` `arch()` guardrail suite, and verify baseline tooling before creating domain tables.

- [ ] T001 Mount `routes/api.php` with `/api/v1` prefix alongside existing `web.php` in `bootstrap/app.php`
- [ ] T002 Create initial `/api/v1` route file placeholder with health/ping group in `routes/api.php`
- [ ] T003 [P] Configure `public-read` (120/min), `authenticated-write` (30/min), and `auth` (6/min) rate limiters in `app/Providers/AppServiceProvider.php`
- [ ] T004 [P] Create baseline Pest `v5` architecture test enforcing strict types, thin controllers, and layer boundaries in `tests/Architecture/LayerArchitectureTest.php`
- [ ] T005 Verify clean baseline pipeline (`pint`, `phpstan`, `tsc`, `pest`, `wayfinder:generate`) across `composer.json` and `package.json` scripts

**Checkpoint (STOP & Review)**: `/api/v1` routing, rate limiters, and baseline `arch()` tests pass green.

---

## Phase 2: Foundational Domain Core (Blocking Prerequisites — 4 Small Sub-Phases)

**Purpose**: Small, reviewable database, enum, model, factory, seeder, and middleware building blocks required before User Story 1–6 endpoints.

**⚠️ CRITICAL**: Complete and review Sub-Phases `2A → 2D` before starting User Story phases (`Phase 3+`).

### Sub-Phase 2A: Backed `TitleCase` Enums & Domain Exceptions (8 Small Tasks)

- [ ] T006 [P] Create `UserRole` backed string enum (`User`, `Admin`) in `app/Enums/UserRole.php`
- [ ] T007 [P] Create `TextDirection` backed string enum (`Rtl`, `Ltr`) in `app/Enums/TextDirection.php`
- [ ] T008 [P] Create `ContentStatus` backed string enum (`Pending`, `Approved`, `Rejected`) in `app/Enums/ContentStatus.php`
- [ ] T009 [P] Create `VersionStatus` backed string enum (`Pending`, `Approved`, `Rejected`) in `app/Enums/VersionStatus.php`
- [ ] T010 [P] Create `VersionCommentType` backed string enum (`General`, `ChangeRequest`, `Rejection`) in `app/Enums/VersionCommentType.php`
- [ ] T011 [P] Create `CategoryType` backed integer enum (`Question = 1`, `Answer = 2`) in `app/Enums/CategoryType.php`
- [ ] T012 [P] Create `MethodologyType` backed integer enum (`1..7`: `Descriptive` through `Deductive`, `FR-004`) in `app/Enums/MethodologyType.php`
- [ ] T013 [P] Create domain conflict/validation exceptions (`StaleBaseVersionConflictException`, `QuestionHasAnswersDeletionException`, `DefaultLanguageProtectedException`, `UnpublishableAnswerException`) under `app/Exceptions/` and write unit tests in `tests/Unit/Enums/DomainEnumsTest.php`

### Sub-Phase 2B: Core Governance, Language & Taxonomy Migrations (6 Small Tasks)

- [ ] T014 Create additive reversible migration adding `role`, `is_active`, and `anonymized_at` columns and indexes to `users` (`FR-018`, `FR-020`) in `database/migrations/2026_12_26_000001_add_bayan_governance_columns_to_users_table.php`
- [ ] T015 Create reversible `notifications` table migration for queued review alerts (`FR-017`) in `database/migrations/2026_12_26_000002_create_notifications_table.php`
- [ ] T016 Create reversible `languages` table migration (`code` unique, `direction`, `is_active`, `is_default`, `FR-001`) in `database/migrations/2026_12_26_000003_create_languages_table.php`
- [ ] T017 Create reversible `categories` (`parent_id`, `type`, unique `slug`) and `category_translations` (`UNIQUE(category_id, language_id)`) migrations (`FR-002`, `FR-005`) in `database/migrations/2026_12_26_000004_create_categories_tables.php`
- [ ] T018 Create reversible `tags` (unique `slug`) and `tag_translations` (`UNIQUE(tag_id, language_id)`) migrations (`FR-002`, `FR-006`) in `database/migrations/2026_12_26_000005_create_tags_tables.php`
- [ ] T019 Write schema constraint and rollback feature tests for Sub-Phase 2B tables in `tests/Feature/Database/CoreTaxonomyMigrationsTest.php`

### Sub-Phase 2C: Q&A, Methodology, Pivot & Polymorphic Versioning Migrations (7 Small Tasks)

- [ ] T020 Create reversible `questions` (`SoftDeletes`, `status`, `reviewed_by`, `reviewed_at`) and `question_translations` (`UNIQUE(question_id, language_id)`) migrations (`FR-002`, `FR-008`, `FR-020`) in `database/migrations/2026_12_26_000006_create_questions_tables.php`
- [ ] T021 Create reversible `answers` (`SoftDeletes`, `status`, `reviewed_by`, `reviewed_at`) and `answer_translations` (`short_answer`, `detailed_answer`, `UNIQUE(answer_id, language_id)`) migrations (`FR-002`, `FR-004`, `FR-020`) in `database/migrations/2026_12_26_000007_create_answers_tables.php`
- [ ] T022 Create reversible `response_methodology_steps` (`UNIQUE(answer_id, step_order)`) and `response_methodology_step_translations` (`UNIQUE(step_id, language_id)`) migrations (`FR-004`) in `database/migrations/2026_12_26_000008_create_response_methodology_steps_tables.php`
- [ ] T023 Create reversible `comments` table migration (`language_code` FK to `languages.code`, `SoftDeletes`, `FR-008`, `FR-020`) in `database/migrations/2026_12_26_000009_create_comments_table.php`
- [ ] T024 Create reversible pivot migrations for `category_assignments` (polymorphic composite PK), `question_tags`, and `related_questions` (`CHECK (question_id < related_question_id)`, `FR-005`, `FR-006`) in `database/migrations/2026_12_26_000010_create_taxonomy_and_related_pivots_tables.php`
- [ ] T025 Create reversible `versions` (`jsonb` `snapshot`, `UNIQUE(versionable_type, versionable_id, version_number)`, `base_version_id` self-FK) and `version_comments` migrations (`FR-011`, `FR-014`) in `database/migrations/2026_12_26_000011_create_versions_tables.php`
- [ ] T026 Create conditional PostgreSQL `GIN` 4-vector full-text search indexes migration (`SC-001`, `FR-003`) in `database/migrations/2026_12_26_000012_add_postgresql_gin_search_indexes.php` and verify all constraints/rollbacks in `tests/Feature/Database/ContentAndVersioningMigrationsTest.php`

### Sub-Phase 2D: Core Eloquent Models, Morph Map, Factories, Seeders & Middleware (9 Small Tasks)

- [ ] T027 Extend `User` model (`#[Fillable]`, `casts()`, `UserRole`, `is_active`, `anonymized_at`, authored/reviewed relations) in `app/Models/User.php` and add `admin()`, `inactive()`, and `anonymized()` states in `database/factories/UserFactory.php`
- [ ] T028 [P] Create reusable `HasTranslations` and `HasVersions` model traits in `app/Concerns/HasTranslations.php` and `app/Concerns/HasVersions.php`
- [ ] T029 [P] Create `Language`, `Category`, `CategoryTranslation`, `Tag`, `TagTranslation`, and `CategoryAssignment` models (`#[Fillable]`, `casts()`) under `app/Models/`
- [ ] T030 [P] Create `Question`, `QuestionTranslation`, `QuestionTag`, `RelatedQuestion`, and `Comment` models (`SoftDeletes` on `Question`/`Comment`) under `app/Models/`
- [ ] T031 [P] Create `Answer`, `AnswerTranslation`, `ResponseMethodologyStep`, `ResponseMethodologyStepTranslation`, `Version`, and `VersionComment` models (`SoftDeletes` on `Answer`, `json` cast on `Version::$snapshot`) under `app/Models/`
- [ ] T032 Register `Relation::enforceMorphMap([...])` for all 9 versionable and 2 categorizable aliases in `app/Providers/AppServiceProvider.php`
- [ ] T033 [P] Create Eloquent factories with `pending()` / `approved()` / `rejected()` states for all domain models in `database/factories/` and repeatable `LanguageSeeder` (`ar` default `rtl`, `en` `ltr`), `AdminAndRoleSeeder`, and `TaxonomySeeder` in `database/seeders/`
- [ ] T034 Create `ResolveActiveLanguage`, `EnsureUserIsActive`, and `EnsureUserIsAdmin` middleware in `app/Http/Middleware/`, register them in `bootstrap/app.php`, and share `locale.active`, `locale.available`, and `auth.user` role/status in `app/Http/Middleware/HandleInertiaRequests.php`
- [ ] T035 Write foundational model, relationship, cast, factory, seeder, and middleware feature tests in `tests/Feature/Foundation/CoreModelsAndMiddlewareTest.php`

**Checkpoint (STOP & Review)**: All 18 entities, 7 Enums, morph maps, factories, seeders, and locale/RBAC middleware are verified clean and tested.

---

## Phase 3: User Story 1 — Browse, Search & Read Multilingual Q&A Content (Priority: P1) 🎯 MVP

**Goal**: Enable Guests, Authenticated Users, and Admins to switch active language (`rtl`/`ltr`), browse published questions, filter by category/tag, execute `< 200ms` 4-vector search strictly in the selected language, and view full question details with Q3 default-language fallback badge, dual-tier answers (`short_answer` + `detailed_answer`), ordered `1..7` methodology steps, and related questions (`FR-001`, `FR-002`, `FR-003`, `FR-004`, `FR-005`, `FR-006`, `FR-019`, `SC-001`, `SC-003`, `SC-006`, `SC-007`).

**Independent Test**: Seed published Arabic and English questions, answers, steps, categories, tags, and unapproved drafts; verify as Guest that listings and 4-vector search return only `approved` items in the selected language, direct detail links apply Q3 fallback with notice badge when missing a translation, and `pending`/`rejected`/soft-deleted records never leak.

### Sub-Phase 3A: US1 Automated Pest Tests (3 Small Tasks)

- [ ] T036 [P] [US1] Write public listing, category/tag filtering, language switching, and draft-isolation feature tests in `tests/Feature/Questions/PublicQuestionBrowseTest.php`
- [ ] T037 [P] [US1] Write 4-vector search (`question`, `answer`, `tag`, `category`) and `< 200ms` query-plan/N+1 regression feature tests in `tests/Feature/Search/FourVectorSearchTest.php`
- [ ] T038 [P] [US1] Write question detail, dual-tier answer, ordered `1..7` methodology steps, related questions, and Q3 missing-translation fallback feature tests in `tests/Feature/Questions/PublicQuestionDetailAndFallbackTest.php`

### Sub-Phase 3B: US1 DTOs, Search Service & Eloquent API Resources (6 Small Tasks)

- [ ] T039 [P] [US1] Create `readonly` `SearchFilterData` DTO (`q`, `languageId`, `categorySlug`, `tagSlug`, `sort`, `perPage`) in `app/DTOs/SearchFilterData.php`
- [ ] T040 [P] [US1] Create `LanguageResource`, `CategoryResource` (hierarchical), and `TagResource` in `app/Http/Resources/`
- [ ] T041 [P] [US1] Create `MethodologyStepResource`, `AnswerResource` (`short_answer`, `detailed_answer`, ordered steps, citation anchors `FR-019`), and `CommentResource` in `app/Http/Resources/`
- [ ] T042 [P] [US1] Create `QuestionSummaryResource` and `QuestionDetailResource` (with `meta.fallback_applied` and `available_languages`) in `app/Http/Resources/`
- [ ] T043 [US1] Implement `SearchKnowledgeBaseService` (4-vector PostgreSQL `GIN` FTS + SQLite test-parity query, eager loading, zero `N+1`, strict `approved` active-language filter `FR-003`) in `app/Services/SearchKnowledgeBaseService.php`
- [ ] T044 [US1] Create `DemoKnowledgeSeeder` with bilingual (`ar`/`en`) + single-language (`ar`-only fallback) approved Q&A fixtures in `database/seeders/DemoKnowledgeSeeder.php`

### Sub-Phase 3C: US1 Thin API v1 & Inertia Web Controllers + Routes (4 Small Tasks)

- [ ] T045 [P] [US1] Implement thin `LanguageController`, `CategoryController`, and `TagController` (`index` endpoints) under `app/Http/Controllers/Api/V1/`
- [ ] T046 [P] [US1] Implement thin `QuestionController` (`index`, `show` with Q3 fallback) and `SearchController` (`index`) under `app/Http/Controllers/Api/V1/`
- [ ] T047 [US1] Implement thin Inertia `PublicQuestionController` (`index`, `show` with `Inertia::defer()` for `relatedQuestions` and `comments`) in `app/Http/Controllers/Web/PublicQuestionController.php`
- [ ] T048 [US1] Register public `/api/v1/{languages,categories,tags,questions,search}` routes in `routes/api.php` and public Inertia discovery routes (`/`, `/questions`, `/questions/{question}`) in `routes/web.php`, then regenerate Wayfinder types

### Sub-Phase 3D: US1 RTL/LTR Inertia Reader Pages & Components (4 Small Tasks)

- [ ] T049 [P] [US1] Update root HTML `<html lang dir>` directionality binding and header language switcher in `resources/js/layouts/app-layout.tsx` and `resources/js/components/language-switcher.tsx`
- [ ] T050 [P] [US1] Create reusable `FallbackTranslationBanner` and `MethodologyStepsTimeline` (`1..7` epistemic badges) components in `resources/js/components/`
- [ ] T051 [US1] Implement public discovery & 4-vector search page (`questions/index.tsx`) using Wayfinder imports in `resources/js/pages/questions/index.tsx`
- [ ] T052 [US1] Implement question detail page (`questions/show.tsx`) with dual-tier short/detailed answer tabs, methodology steps, fallback notice, and pulsing skeletons for deferred related questions/comments in `resources/js/pages/questions/show.tsx`

**Checkpoint (STOP & Review)**: User Story 1 (MVP Reader & 4-Vector Search) is 100% functional, refactored, and independently tested across API v1 and Inertia RTL/LTR UI.

---

## Phase 4: User Story 2 — Register, Authenticate & Manage Own Questions and Comments (Priority: P2)

**Goal**: Allow Authenticated Users to submit new questions (held `pending` Admin approval per Q1), delete own unanswered questions (`409` once any answer exists per Q4), create/edit/delete own comments, and ensure profile deletion anonymizes/deactivates accounts with historical records (`FR-007`, `FR-008`, `FR-018`, `FR-020`, `SC-003`, `SC-009`).

**Independent Test**: Sign in as an Authenticated User, submit a new question (confirm `pending` and hidden from Guests), post/edit/delete an own comment, delete an own unanswered question (`204`), verify deleting an answered question returns `409 QUESTION_HAS_ANSWERS`, verify editing/deleting another user's content returns `403`, and verify deleting an author's account anonymizes PII while preserving FKs.

### Sub-Phase 4A: US2 Automated Pest Tests (3 Small Tasks)

- [ ] T053 [P] [US2] Write authenticated question submission (`pending` gate Q1), own unanswered deletion, and answered-question deletion lock (`409` Q4) feature tests in `tests/Feature/Questions/ContributorQuestionLifecycleTest.php`
- [ ] T054 [P] [US2] Write comment creation, update, soft-deletion, language validation, and cross-user `403` ownership feature tests in `tests/Feature/Comments/CommentLifecycleTest.php`
- [ ] T055 [P] [US2] Write account deletion anonymization vs. clean removal feature tests (`FR-020`) in `tests/Feature/Settings/AccountAnonymizationTest.php`

### Sub-Phase 4B: US2 Policies, Custom Rules & FormRequests (4 Small Tasks)

- [ ] T056 [P] [US2] Create `MatchingCategoryType` validation rule (`CategoryType::Question` vs `CategoryType::Answer`, `FR-005`) in `app/Rules/MatchingCategoryType.php` and unit test in `tests/Unit/Rules/MatchingCategoryTypeTest.php`
- [ ] T057 [P] [US2] Create `QuestionPolicy` and `CommentPolicy` enforcing ownership, `pending` visibility, and Admin-only deletion of answered questions (`FR-008`, `FR-018`, `FR-020`) in `app/Policies/QuestionPolicy.php` and `app/Policies/CommentPolicy.php`
- [ ] T058 [P] [US2] Create `StoreQuestionRequest` (prohibiting/stripping client `user_id`/`role`/`status`) in `app/Http/Requests/Questions/StoreQuestionRequest.php`
- [ ] T059 [P] [US2] Create `StoreCommentRequest` and `UpdateCommentRequest` in `app/Http/Requests/Comments/StoreCommentRequest.php` and `app/Http/Requests/Comments/UpdateCommentRequest.php`

### Sub-Phase 4C: US2 Single-Purpose Actions (5 Small Tasks)

- [ ] T060 [US2] Implement `SubmitQuestion` Action (`DB::transaction`: creates `Question (pending)`, initial `QuestionTranslation (pending)`, `Version #1 (pending)`, syncs categories/tags; supports direct `approved` publish for `Admin`) in `app/Actions/Questions/SubmitQuestion.php`
- [ ] T061 [US2] Implement `SoftDeleteQuestion` Action (`DB::transaction` + `lockForUpdate()`: throws `QuestionHasAnswersDeletionException` for non-Admin when answers exist) in `app/Actions/Questions/SoftDeleteQuestion.php`
- [ ] T062 [P] [US2] Implement `CreateComment`, `UpdateComment`, and `SoftDeleteComment` Actions (`Version #1` recorded on creation) under `app/Actions/Comments/`
- [ ] T063 [US2] Implement `DeactivateOrAnonymizeUser` Action (`DB::transaction`: scrubs PII, revokes passkeys/sessions/2FA, sets `is_active = false` & `anonymized_at` when historical records exist) in `app/Actions/Users/DeactivateOrAnonymizeUser.php`
- [ ] T064 [US2] Refactor `ProfileController::destroy` to delegate to `DeactivateOrAnonymizeUser` (`FR-020`, Principle I) in `app/Http/Controllers/Settings/ProfileController.php`

### Sub-Phase 4D: US2 Thin Controllers, Routes & Contributor Inertia UI (4 Small Tasks)

- [ ] T065 [P] [US2] Add `store` and `destroy` actions to `app/Http/Controllers/Api/V1/QuestionController.php` and create `CommentController` (`store`, `update`, `destroy`) in `app/Http/Controllers/Api/V1/CommentController.php`
- [ ] T066 [P] [US2] Create thin `ContributorQuestionController` (`create`, `store`, `destroy`) and `ContributorCommentController` (`store`, `update`, `destroy`) under `app/Http/Controllers/Web/`
- [ ] T067 [US2] Wire authenticated contributor question & comment routes in `routes/api.php` and `routes/web.php`, and regenerate Wayfinder actions
- [ ] T068 [US2] Implement `questions/create.tsx` (with Q1 pending-approval notice) and inline comment composer/owner controls on `questions/show.tsx` in `resources/js/pages/questions/create.tsx` and `resources/js/pages/questions/show.tsx`

**Checkpoint (STOP & Review)**: User Story 2 contributor questions, comments, ownership boundaries, and user anonymization pass all Pest & Larastan checks.

---

## Phase 5: User Story 3 — Submit Community Answers Subject to Admin Approval (Priority: P2)

**Goal**: Enable Authenticated Users to submit `pending` answers (with optional ordered `1..7` methodology steps) hidden from public discovery until Admin approval, enable Admins to author/approve/reject answers while strictly enforcing the Q5 Publication Completeness Gate (`short_answer` + `detailed_answer` + `>= 1` `MethodologyStep` `1..7`), and dispatch queued notifications (`FR-004`, `FR-009`, `FR-010`, `FR-014`, `FR-017`, `SC-002`, `SC-003`, `SC-005`).

**Independent Test**: Submit an answer as `User` (verify `pending` and hidden from Guests/search; Admin notified); verify Admin approval fails (`422`) if `short_answer`, `detailed_answer`, or `>= 1` methodology step is missing; add a step and approve (verify `200`, reviewer attribution, public visibility, author notified); test rejection without comment (`422`) vs. with comment (`200`).

### Sub-Phase 5A: US3 Automated Pest Tests (3 Small Tasks)

- [ ] T069 [P] [US3] Write community answer submission (`pending` isolation) and Admin direct-publish feature tests in `tests/Feature/Answers/CommunityAndOfficialAnswerSubmissionTest.php`
- [ ] T070 [P] [US3] Write Q5 Answer Publication Completeness Gate (`short_answer` + `detailed_answer` + `>= 1` step `1..7`) unit and feature tests in `tests/Unit/Services/EnsureAnswerPublishableServiceTest.php` and `tests/Feature/Answers/AnswerPublicationGateTest.php`
- [ ] T071 [P] [US3] Write answer/question initial approval, mandatory rejection comment, and queued notification (`Notification::fake()`) feature tests in `tests/Feature/Answers/AnswerReviewAndNotificationsTest.php`

### Sub-Phase 5B: US3 Publishability Validator, Policies, Rules & FormRequests (4 Small Tasks)

- [ ] T072 [P] [US3] Create `DistinctMethodologyStepOrder` validation rule (rejects duplicate `step_order` or `methodology_type` outside `1..7`) in `app/Rules/DistinctMethodologyStepOrder.php`
- [ ] T073 [P] [US3] Implement `EnsureAnswerPublishableService` checking non-blank `short_answer`, `detailed_answer`, and `>= 1` translated `ResponseMethodologyStep` (`1..7`) in `app/Services/EnsureAnswerPublishableService.php`
- [ ] T074 [P] [US3] Create `AnswerPolicy` (`view` hides `pending`/`rejected` from non-owners; `approve`/`reject`/`publishDirectly` restricted to `Admin`) in `app/Policies/AnswerPolicy.php`
- [ ] T075 [P] [US3] Create `StoreAnswerRequest` and `RejectSubmissionRequest` (requiring `comment_type` `rejection`\|`change_request` and non-empty `body`) in `app/Http/Requests/Answers/StoreAnswerRequest.php` and `app/Http/Requests/Moderation/RejectSubmissionRequest.php`

### Sub-Phase 5C: US3 Notifications & Focused Answer/Question Review Actions (5 Small Tasks)

- [ ] T076 [P] [US3] Create queued `afterCommit` notifications `SubmissionQueuedForReviewNotification` and `SubmissionReviewedNotification` (`database` + `mail` channels, `FR-017`) in `app/Notifications/`
- [ ] T077 [US3] Implement `SubmitAnswer` Action (`DB::transaction`: creates `pending` `Answer`, `AnswerTranslation`, optional `ResponseMethodologySteps` + translations, `Version #1 (pending)`, notifies active Admins) in `app/Actions/Answers/SubmitAnswer.php`
- [ ] T078 [US3] Implement `PublishOfficialAnswer` Action (Admin direct publish enforcing `EnsureAnswerPublishableService`, `reviewed_by`, `reviewed_at`) in `app/Actions/Answers/PublishOfficialAnswer.php`
- [ ] T079 [US3] Implement `ApproveAnswer` and `RejectAnswer` Actions (`DB::transaction` + `lockForUpdate()`, enforces `EnsureAnswerPublishableService` on approve and mandatory `VersionComment` on reject, notifies author) in `app/Actions/Answers/ApproveAnswer.php` and `app/Actions/Answers/RejectAnswer.php`
- [ ] T080 [P] [US3] Implement `ApproveQuestion`, `RejectQuestion`, and `SoftDeleteAnswer` Actions (`DB::transaction` + `lockForUpdate()`, mandatory `VersionComment` on reject, notifies author) in `app/Actions/Questions/ApproveQuestion.php`, `app/Actions/Questions/RejectQuestion.php`, and `app/Actions/Answers/SoftDeleteAnswer.php`

### Sub-Phase 5D: US3 API/Web Endpoints & Answer Composer UI (3 Small Tasks)

- [ ] T081 [P] [US3] Create thin `AnswerController` (`store`, `destroy`), `MySubmissionsController` (`index`), and Admin `InitialSubmissionModerationController` (`approveQuestion`, `rejectQuestion`, `approveAnswer`, `rejectAnswer`) under `app/Http/Controllers/Api/V1/`
- [ ] T082 [US3] Create thin Inertia `ContributorAnswerController` (`store`) and `MySubmissionsPageController` (`index`) under `app/Http/Controllers/Web/`, register routes in `routes/api.php` and `routes/web.php`, and regenerate Wayfinder actions
- [ ] T083 [US3] Implement dual-tier answer + 7-methodology step composer on `resources/js/pages/questions/show.tsx` and contributor submission tracker (`pending`/`approved`/`rejected` + reviewer feedback) in `resources/js/pages/submissions/index.tsx`

**Checkpoint (STOP & Review)**: User Story 3 community & Admin answer workflows, Q5 completeness gate, and review notifications pass 100%.

---

## Phase 6: User Story 4 — Suggest Non-Destructive Edits & Inspect Revision History (Priority: P3)

**Goal**: Enable Authenticated Users and Admins to propose non-destructive edits and new language translations across all 9 versionable entities without mutating live records, storing sequential `pending` `Version` snapshots linked to `base_version_id`, and expose role-scoped revision history (`FR-008` Q1 own-question edits, `FR-011`, `FR-015`, `SC-003`, `SC-004`).

**Independent Test**: Propose an edit to a published question translation, answer translation, and methodology step as a `User` (including editing the user's own published question per Q1); verify live public content remains untouched while `Version #2 (pending)` is queued; verify Guests inspecting history see only `approved` revision metadata while owners and Admins see `pending`/`rejected` revisions and comments.

### Sub-Phase 6A: US4 Automated Pest Tests (2 Small Tasks)

- [ ] T084 [P] [US4] Write non-destructive edit proposal and new-language translation proposal tests across all 9 versionable types (including own-published-question edit Q1) in `tests/Feature/Versions/ProposeVersionEditTest.php`
- [ ] T085 [P] [US4] Write role-scoped revision history visibility tests (Guest approved-only lineage vs. Author/Admin full history `FR-015`) in `tests/Feature/Versions/VersionHistoryVisibilityTest.php`

### Sub-Phase 6B: US4 Snapshot DTOs, Policy & Validation Request (3 Small Tasks)

- [ ] T086 [P] [US4] Create typed `readonly` snapshot validator/normalizer `VersionSnapshotSchema` covering all 9 versionable morph aliases in `app/DTOs/VersionSnapshotSchema.php` and unit test in `tests/Unit/DTOs/VersionSnapshotSchemaTest.php`
- [ ] T087 [P] [US4] Create `VersionPolicy` (`viewHistory`, `viewSnapshot`, `propose`, `review`) enforcing `FR-015` public vs. private revision rules in `app/Policies/VersionPolicy.php`
- [ ] T088 [US4] Create `StoreVersionProposalRequest` validating `versionable_type`, live/non-deleted target existence, `base_version_id`, and typed `snapshot` payload in `app/Http/Requests/Versions/StoreVersionProposalRequest.php`

### Sub-Phase 6C: US4 Edit Proposal Action, Resource & Endpoints + UI (4 Small Tasks)

- [ ] T089 [US4] Implement `ProposeVersionEdit` Action (`DB::transaction` + `lockForUpdate()` on sequence calculation: allocates next `version_number`, links `base_version_id`, leaves live table untouched, dispatches `SubmissionQueuedForReviewNotification`) in `app/Actions/Versions/ProposeVersionEdit.php`
- [ ] T090 [P] [US4] Create `VersionHistoryResource` and `VersionCommentResource` (redacting non-approved snapshot bodies and private review comments for Guests `FR-015`) in `app/Http/Resources/VersionHistoryResource.php` and `app/Http/Resources/VersionCommentResource.php`
- [ ] T091 [US4] Implement thin `VersionController` (`store`, `history`) in `app/Http/Controllers/Api/V1/VersionController.php` and Inertia `VersionHistoryController` in `app/Http/Controllers/Web/VersionHistoryController.php`, register routes, and regenerate Wayfinder actions
- [ ] T092 [US4] Implement "Suggest Edit / Add Translation" drawer on `resources/js/pages/questions/show.tsx` and revision lineage timeline page in `resources/js/pages/versions/history.tsx`

**Checkpoint (STOP & Review)**: User Story 4 non-destructive polymorphic versioning and role-scoped audit history are complete and tested.

---

## Phase 7: User Story 5 — Review, Compare, Approve & Reject Versions (Priority: P3)

**Goal**: Deliver the Admin moderation queue, field-level side-by-side comparison (`base_version` vs. `snapshot`), atomic `DB::transaction` + `lockForUpdate()` version promotion, Q2 stale `base_version_id` conflict detection (`409 STALE_BASE_VERSION`) with mandatory `change_request` rejection or manual `merge-resolve` workflow, and typed `VersionComment` threads (`FR-012`, `FR-013`, `FR-014`, `SC-004`, `SC-005`, `SC-008`).

**Independent Test**: Queue two competing `pending` edits (`V2`, `V3`) from `base_version_id = V1`; verify diff output highlights changed fields; approve `V2` (verifying atomic promotion to live record); verify approving `V3` returns `409 STALE_BASE_VERSION`; verify rejecting `V3` without comment returns `422`; resolve `V3` via both `change_request` rejection and `merge-resolve` (`V4` based on `V2`).

### Sub-Phase 7A: US5 Automated Pest Concurrency, Conflict & Diff Tests (3 Small Tasks)

- [ ] T093 [P] [US5] Write unit tests for field-by-field bilingual snapshot diffing and stale base-version detection in `tests/Unit/Services/VersionDiffServiceTest.php`
- [ ] T094 [P] [US5] Write atomic approval promotion, soft-deleted target block (`409 TARGET_DELETED`), and Q5 completeness-gate check during answer-related version approval in `tests/Feature/Moderation/ApproveVersionAtomicityTest.php`
- [ ] T095 [P] [US5] Write Q2 concurrent stale `base_version_id` conflict (`409`), mandatory rejection comment (`422`), and manual `merge-resolve` feature tests in `tests/Feature/Moderation/VersionConflictResolutionTest.php`

### Sub-Phase 7B: US5 Diff Service, DTO & Moderation FormRequests (3 Small Tasks)

- [ ] T096 [P] [US5] Implement `VersionDiffData` DTO and `VersionDiffService` computing field-level before/after diffs and `hasBaseConflict` flag (`FR-012`) in `app/DTOs/VersionDiffData.php` and `app/Services/VersionDiffService.php`
- [ ] T097 [P] [US5] Create `VersionDiffResource` in `app/Http/Resources/VersionDiffResource.php`
- [ ] T098 [P] [US5] Create `RejectVersionRequest`, `MergeResolveVersionRequest`, and `StoreVersionCommentRequest` under `app/Http/Requests/Moderation/`

### Sub-Phase 7C: US5 Transactional Moderation Actions (4 Small Tasks)

- [ ] T099 [US5] Implement `ApproveVersion` Action (`DB::transaction` + `lockForUpdate()` on target & versions: checks soft-delete, verifies `base_version_id === latestApprovedVersion.id` else throws `StaleBaseVersionConflictException`, enforces `EnsureAnswerPublishableService` when answer-scoped, promotes `snapshot` to live model, notifies submitter) in `app/Actions/Versions/ApproveVersion.php`
- [ ] T100 [P] [US5] Implement `RejectVersion` Action (`DB::transaction`: requires `rejection` or `change_request` `VersionComment`, marks `rejected`, notifies submitter `FR-014`) in `app/Actions/Versions/RejectVersion.php`
- [ ] T101 [US5] Implement `MergeResolveVersionConflict` Action (Q2: creates & approves new merged `Version` based on current latest approved version and marks stale proposal `rejected` with mandatory explanatory `VersionComment` inside one `DB::transaction`) in `app/Actions/Versions/MergeResolveVersionConflict.php`
- [ ] T102 [P] [US5] Implement `AddVersionComment` Action (`general`, `change_request`, `rejection`) in `app/Actions/Versions/AddVersionComment.php`

### Sub-Phase 7D: US5 Admin Moderation API & Editorial Diff Studio Inertia UI (4 Small Tasks)

- [ ] T103 [P] [US5] Implement thin `VersionModerationController` (`index`, `compare`, `approve`, `reject`, `mergeResolve`, `storeComment`) in `app/Http/Controllers/Api/V1/Admin/VersionModerationController.php`
- [ ] T104 [US5] Implement thin Inertia `ModerationStudioController` (`index`, `show`) in `app/Http/Controllers/Admin/ModerationStudioController.php`, register `/api/v1/admin/moderation/*` and `/admin/moderation*` routes (`can:admin`), and regenerate Wayfinder actions
- [ ] T105 [P] [US5] Create reusable `SideBySideSnapshotDiff` component (RTL/LTR-aware field diff + stale-base conflict alert) in `resources/js/components/moderation/side-by-side-snapshot-diff.tsx`
- [ ] T106 [US5] Implement Admin moderation queue (`admin/moderation/index.tsx`) and Editorial Diff Studio (`admin/moderation/show.tsx`) in `resources/js/pages/admin/moderation/index.tsx` and `resources/js/pages/admin/moderation/show.tsx`

**Checkpoint (STOP & Review)**: User Story 5 Editorial Diff Studio, atomic version promotion, and Q2 conflict resolution pass all tests.

---

## Phase 8: User Story 6 — Manage Languages, Categories, Tags, Related Links & Users (Priority: P3)

**Goal**: Provide Admin governance over active languages (enforcing single active default language), cycle-free hierarchical categories (`Question`/`Answer` types), multilingual tags, canonical bidirectional related-question links (no self-links or duplicates), and user role/active-status management (`FR-001`, `FR-005`, `FR-006`, `FR-016`, `FR-018`, `FR-020`, `SC-006`, `SC-009`).

**Independent Test**: As Admin, add a third active language (`fr`), switch default language and verify attempting to deactivate the default language returns `409`; verify category parent cycle returns `422`; link two related questions and verify self-link/duplicate rejection; change a user's role and active status; verify `Guest` and `Authenticated User` receive `401`/`403` on every Admin endpoint.

### Sub-Phase 8A: US6 Automated Pest Governance Tests (3 Small Tasks)

- [ ] T107 [P] [US6] Write language CRUD, single-default invariant, and default-deactivation block (`409`) feature tests in `tests/Feature/Admin/LanguageManagementTest.php`
- [ ] T108 [P] [US6] Write hierarchical category cycle prevention (`NoCategoryParentCycle`), tag CRUD, and canonical bidirectional `related_questions` feature tests in `tests/Feature/Admin/TaxonomyAndRelatedQuestionsTest.php`
- [ ] T109 [P] [US6] Write user role/status administration and non-Admin `403` boundary feature tests in `tests/Feature/Admin/UserGovernanceTest.php`

### Sub-Phase 8B: US6 Admin Policies, Cycle Rule & FormRequests (4 Small Tasks)

- [ ] T110 [P] [US6] Implement `NoCategoryParentCycle` rule (walks ancestor `parent_id` chain and checks matching `CategoryType`, `FR-005`) in `app/Rules/NoCategoryParentCycle.php` and unit test in `tests/Unit/Rules/NoCategoryParentCycleTest.php`
- [ ] T111 [P] [US6] Create `LanguagePolicy`, `CategoryPolicy`, `TagPolicy`, and `UserPolicy` (`Admin`-only write authority, prevents self-demotion/deactivation of sole active Admin) under `app/Policies/`
- [ ] T112 [P] [US6] Create `StoreLanguageRequest`, `UpdateLanguageRequest`, `StoreCategoryRequest`, `UpdateCategoryRequest`, `StoreTagRequest`, and `UpdateTagRequest` under `app/Http/Requests/Admin/`
- [ ] T113 [P] [US6] Create `LinkRelatedQuestionRequest` (rejects `question_id === related_question_id`) and `UpdateUserGovernanceRequest` under `app/Http/Requests/Admin/`

### Sub-Phase 8C: US6 Focused Governance Actions (4 Small Tasks)

- [ ] T114 [P] [US6] Implement `CreateLanguage`, `UpdateLanguage`, and `SetDefaultLanguage` Actions (`DB::transaction` + `lockForUpdate()`, throws `DefaultLanguageProtectedException` if deactivating current default) under `app/Actions/Languages/`
- [ ] T115 [P] [US6] Implement `CreateCategory`, `UpdateCategory`, `DeleteCategory`, `CreateTag`, `UpdateTag`, and `DeleteTag` Actions (recording translation `Version #1`) under `app/Actions/Taxonomy/`
- [ ] T116 [P] [US6] Implement `SyncRelatedQuestions` Action normalizing canonical `(min_id, max_id)` pairs in `app/Actions/Questions/SyncRelatedQuestions.php`
- [ ] T117 [P] [US6] Implement `UpdateUserRoleAndStatus` Action (revoking active sessions when `is_active` becomes `false`) in `app/Actions/Users/UpdateUserRoleAndStatus.php`

### Sub-Phase 8D: US6 Admin Governance Controllers, Routes & Inertia UI (4 Small Tasks)

- [ ] T118 [P] [US6] Implement thin `AdminLanguageController`, `AdminCategoryController`, `AdminTagController`, `AdminRelatedQuestionController`, and `AdminUserController` under `app/Http/Controllers/Api/V1/Admin/`
- [ ] T119 [US6] Implement thin Inertia `TaxonomyManagementController` and `UserManagementController` under `app/Http/Controllers/Admin/`, register `/api/v1/admin/{languages,categories,tags,questions,users}` and `/admin/{taxonomy,users}` routes, and regenerate Wayfinder actions
- [ ] T120 [P] [US6] Implement Admin Languages, Categories, Tags & Related Questions page in `resources/js/pages/admin/taxonomy/index.tsx`
- [ ] T121 [US6] Implement Admin Users & Roles governance page in `resources/js/pages/admin/users/index.tsx`

**Checkpoint (STOP & Review)**: All 6 User Stories and all 20 Functional Requirements (`FR-001`–`FR-020`) are implemented, reviewed, and independently verified.

---

## Phase 9: Comprehensive Pest Verification, Coverage (`100%` Target) & Performance Audit (6 Small Tasks)

**Purpose**: Consolidate Constitution Principle V & Principle VI quality gates (aligned with `project.md` Phases 8 & 9). **Note**: Installing any optional package (`pest-plugin-browser`, snapshot plugin, `infection/infection`) requires a separate explicit approval check before touching `composer.json`.

- [ ] T122 [P] Expand `tests/Architecture/LayerArchitectureTest.php` to verify every controller, model, action, enum, DTO, request, policy, and resource obeys Constitution Principles I & II (method/class boundaries, no `DB::` in controllers, `TitleCase` enums, strict types)
- [ ] T123 [P] Add deterministic JSON API response structure & revision-diff contract regression tests in `tests/Feature/Api/ApiContractRegressionTest.php`
- [ ] T124 [P] Add `DB::enableQueryLog()` N+1 query ceiling assertions and `< 200ms` P95 4-vector search benchmark test (`SC-001`, `SC-007`, `SC-008`) in `tests/Feature/Performance/QueryCountAndSearchLatencyTest.php`
- [ ] T125 [P] Add holistic RBAC & privilege-escalation security boundary test matrix covering every endpoint across `Guest`, `User`, deactivated `User`, and `Admin` (`FR-018`, `SC-009`) in `tests/Feature/Security/RbacAndPrivilegeBoundaryTest.php`
- [ ] T126 Execute `PCOV` / `Xdebug` line and branch coverage audit across `app/` targeting **100% relevant application coverage**, adding missing edge/branch unit & feature tests under `tests/Unit/` and `tests/Feature/` and documenting any justified exclusions
- [ ] T127 Request explicit user decision on optional Phase 8 plugins (`pest-plugin-browser`, snapshot plugin, `infection/infection` mutation testing, `k6` load script); if approved, run and record mutation/browser/stress reports

**Checkpoint (STOP & Review)**: 100% target coverage audit, `arch()` rules, N+1 ceilings, and security matrix verified green.

---

## Phase 10: Technical Documentation, Refactoring Pass & Final Audit (5 Small Tasks)

**Purpose**: Deliver complete English technical documentation and final code quality sign-off (`project.md` Phase 10).

- [ ] T128 [P] Author concise English architecture & polymorphic versioning documentation in `docs/architecture/phase1-mvp-architecture.md`
- [ ] T129 [P] Author English 18-entity normalized database & index reference documentation in `docs/database/phase1-schema.md`
- [ ] T130 [P] Author English `/api/v1` endpoint, status-code, and authentication documentation in `docs/api/v1-reference.md`
- [ ] T131 Update `README.md` setup, testing, seeders, and deployment instructions in `README.md`
- [ ] T132 Run final full verification (`vendor/bin/pint --dirty --format agent`, `composer ci:check`, `quickstart.md` walkthrough) and complete the Mandatory Code Review Checklist across `app/`, `database/`, `routes/`, `resources/js/`, and `tests/`

---

## Dependencies & Execution Order

### Phase & Story Dependency Graph

- **Phase 1 (Setup)** → blocks **Phase 2 (Foundational `2A → 2B → 2C → 2D`)**
- **Phase 2 (Foundational)** → blocks all User Story phases (`Phases 3–8`)
- **Phase 3 (`US1` — P1 Browse, 4-Vector Search & Read MVP)**: Depends ONLY on Phase 2 → **Shippable MVP Increment**
- **Phase 4 (`US2` — P2 Contributor Questions, Comments & Account Anonymization)**: Depends on Phase 2 (integrates cleanly onto `US1` detail page)
- **Phase 5 (`US3` — P2 Community Answers & Admin Approval Gate)**: Depends on Phase 2 (uses `Question` records; introduces reusable `SubmissionQueuedForReviewNotification` & `SubmissionReviewedNotification`)
- **Phase 6 (`US4` — P3 Non-Destructive Edit Proposals & History)**: Depends on Phase 2 + `US3` notification classes (`T076`)
- **Phase 7 (`US5` — P3 Admin Editorial Diff Studio & Conflict Resolution)**: Depends on `US4` (`ProposeVersionEdit` & `VersionSnapshotSchema`) and `US3` (`EnsureAnswerPublishableService`)
- **Phase 8 (`US6` — P3 Admin Languages, Taxonomy, Related Links & Users)**: Depends ONLY on Phase 2 (can execute independently of `US4`/`US5` if prioritized)
- **Phase 9 (Comprehensive Verification & 100% Coverage)** → depends on Phases 3–8
- **Phase 10 (Documentation & Final Audit)** → depends on Phase 9

### Parallel Opportunities Within Each Approved Sub-Phase

- **Sub-Phase 2A**: `T006`–`T013` (all 7 Enums + Domain Exceptions live in separate files and can be authored in parallel).
- **Sub-Phase 2D**: `T028`–`T031` and `T033` (independent model groups and factories).
- **User Story Sub-Phases (`3A`–`8A` tests, `*B` FormRequests/Policies/Resources)**: All `[P]` tasks operate on distinct files and can run in parallel once their sub-phase is approved.

---

## Parallel Execution Examples

### Example 1 — User Story 1 (`Sub-Phase 3A` & `3B`)

```text
# Parallel test authoring (Sub-Phase 3A):
T036: tests/Feature/Questions/PublicQuestionBrowseTest.php
T037: tests/Feature/Search/FourVectorSearchTest.php
T038: tests/Feature/Questions/PublicQuestionDetailAndFallbackTest.php

# Parallel DTO & API Resource authoring (Sub-Phase 3B):
T039: app/DTOs/SearchFilterData.php
T040: app/Http/Resources/{LanguageResource,CategoryResource,TagResource}.php
T041: app/Http/Resources/{MethodologyStepResource,AnswerResource,CommentResource}.php
T042: app/Http/Resources/{QuestionSummaryResource,QuestionDetailResource}.php
```

### Example 2 — User Story 5 (`Sub-Phase 7A` & `7B`)

```text
# Parallel concurrency & diff test authoring (Sub-Phase 7A):
T093: tests/Unit/Services/VersionDiffServiceTest.php
T094: tests/Feature/Moderation/ApproveVersionAtomicityTest.php
T095: tests/Feature/Moderation/VersionConflictResolutionTest.php

# Parallel Diff service, resource & requests (Sub-Phase 7B):
T096: app/DTOs/VersionDiffData.php + app/Services/VersionDiffService.php
T097: app/Http/Resources/VersionDiffResource.php
T098: app/Http/Requests/Moderation/{RejectVersionRequest,MergeResolveVersionRequest,StoreVersionCommentRequest}.php
```

---

## Implementation Strategy

1. **Approval-Gated Sub-Phase Cadence (Constitution Principle VII)**:
   - Execute **one approved sub-phase (`4–8 small tasks`) at a time** so every diff stays compact, easy to review, and trivial to refactor before moving forward.
2. **MVP First (`Phases 1 → 2 → 3 / US1`)**:
   - Complete Setup + Foundational Core + `US1` to validate normalized multilingual translations, RTL/LTR switching, Q3 direct-link fallback, dual-tier answers + 7-methodology steps, and `< 200ms` 4-vector search end-to-end.
3. **Incremental Collaborative & Editorial Layers (`Phases 4 → 8`)**:
   - Layer contributor questions/comments (`US2`), pending community answers + Q5 completeness gate (`US3`), non-destructive edit snapshots (`US4`), Editorial Diff Studio + Q2 conflict resolution (`US5`), and full taxonomy/language/user administration (`US6`).
4. **Hardening & Sign-Off (`Phases 9 → 10`)**:
   - Verify 100% target coverage, `arch()` compliance, N+1 ceilings, and complete English documentation.
