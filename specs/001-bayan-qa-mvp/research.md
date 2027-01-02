# Phase 0 Research & Existing Project Assessment: BAYAN Phase 1 MVP (`001-bayan-qa-mvp`)

**Date**: 2026-12-26 | **Feature**: [spec.md](./spec.md) | **Constitution**: [.specify/memory/constitution.md](../../.specify/memory/constitution.md) (`v1.0.0`)

---

## 1. Existing Codebase Baseline Assessment (Phase 0 Read-Only Audit)

Before proposing new design artifacts, the existing `bayan-backend` repository was inspected read-only against Constitution Principles I–VII:

- **Runtime & Framework**: Laravel `^13.17` on PHP `^8.3` (PHP `8.5` active runtime), configured with streamlined Laravel 11+ bootstrap in `bootstrap/app.php` (`web`, `commands`, `health: '/up'`, JSON exception rendering for `api/*` and `expectsJson()`).
- **Authentication & Security Baseline**: `laravel/fortify` (`^1.45.0`) + `@laravel/passkeys` (`^0.2.0`) already scaffolded with email verification (`User implements MustVerifyEmail, PasskeyUser`), 2FA (`TwoFactorAuthenticatable`), password reset, recovery codes, and passkey endpoints (`routes/settings.php`).
- **Frontend & Routing Bridge**: Inertia.js `^3.0` (`@inertiajs/react`, `@inertiajs/vite`), React `^19.2`, TypeScript `^5.7`, Tailwind CSS `^4.0`, Radix UI components (`resources/js/components/ui/*`), and Laravel Wayfinder (`^0.1.14` / `@laravel/vite-plugin-wayfinder`) generating typed TypeScript actions under `resources/js/actions/` and `resources/js/routes/`.
- **Established Model Conventions**: `app/Models/User.php` uses PHP 8 attributes `#[Fillable([...])]` and `#[Hidden([...])]` (`Illuminate\Database\Eloquent\Attributes\*`), explicit PHPDoc `@property` annotations, and the `casts(): array` method. Per `laravel-best-practices`, all new Eloquent models MUST follow this exact sibling convention.
- **Installed Quality Tooling**:
    - `pestphp/pest` (`^5.5`) + `pestphp/pest-plugin-laravel` (`^5.0`) with `RefreshDatabase` configured for `Feature` tests in `tests/Pest.php` and SQLite `:memory:` in `phpunit.xml`.
    - `larastan/larastan` (`^3.9`) configured at **Level 7** across `app/`, `bootstrap/app.php`, `config/`, `database/`, and `routes/` in `phpstan.neon`.
    - `laravel/pint` (`^1.27`) using the `laravel` preset in `pint.json`.
    - `composer ci:check` chains `npm run check`, `npm run types:check`, `pint --parallel --test`, `phpstan analyse`, and `php artisan test`.
- **Identified Architectural Gaps & Existing Defects to Address in Planned Phases**:
    1. **Hard User Deletion in Controller (`app/Http/Controllers/Settings/ProfileController.php:55`)**: `ProfileController::destroy()` calls `$user->delete()` directly in the controller. This violates Constitution Principle I (direct persistence workflow in controller) and Spec `FR-020` / Clarification Q4 (users with historical records MUST be deactivated or anonymized rather than hard-deleted to preserve attribution and version lineage).
    2. **Missing Governance Columns & Spatie Permission RBAC Tables**: Existing `0001_01_01_000000_create_users_table.php` has no `is_active` or `anonymized_at` columns, and `composer.json` does not yet include `spatie/laravel-permission` (`FR-021`). Per Principle III, deployed migrations MUST NOT be edited; an additive reversible migration will add `is_active` and `anonymized_at` to `users` (omitting any redundant `users.role` scalar column), and `spatie/laravel-permission` migrations (`permissions`, `roles`, `model_has_permissions`, `model_has_roles`, `role_has_permissions`) will be added after explicit Phase 1 package-installation approval (Principle VII).
    3. **No API Route Registration Yet**: `bootstrap/app.php` currently mounts `web.php` and `console.php` only; mounting `routes/api.php` (prefixed `/api/v1`) alongside Inertia web routes enables clean headless API verification and future `apps/mobile` consumption.
    4. **Phase 8 Optional Verification Packages Not Yet Installed**: `pestphp/pest-plugin-browser`, `spatie/pest-plugin-snapshots` (or equivalent Pest v5-compatible snapshot tool), and `infection/infection` are not currently in `composer.json`. Notice Pest `v5` ships native `arch()` architecture testing built directly into core Pest—no extra package is required for `tests/Architecture/`. Any optional Phase 8 package installation MUST request explicit user approval before modifying `composer.json` (Principle VII).

---

## 2. Architectural & Technical Decisions

### Decision 1: Dual HTTP Surface Over One Shared Action/Service Core

- **Decision**: Expose both (a) Inertia v3 + Wayfinder web/admin pages (`routes/web.php`) for browser readers, contributors, and Admin Diff Studio reviewers, and (b) versioned JSON REST endpoints (`routes/api.php` under `/api/v1`) serialized via Eloquent `API Resources`, with **100% of validation, authorization, and business workflows shared** through `FormRequests`, `Policies`, `Actions`, and `Services`.
- **Rationale**: `bayan-backend` ships an Inertia v3 + React 19 starter kit while `project.md` (Phase 5) and the BAYAN roadmap (`apps/mobile`, headless integration tests) require clean REST API endpoints and `API Resources`. Sharing `FormRequest → Action/Service → Resource` guarantees thin 20–40 line controllers across both surfaces with zero duplicated business logic.
- **Alternatives Considered**:
    - _Inertia-only routes without `/api/v1`_: Rejected because it fails `project.md` Phase 5 API Resource & status-code requirements and blocks mobile/API consumers.
    - _Separate frontend SPA calling REST via Axios_: Rejected because Axios is removed in Inertia v3 (`AGENTS.md`) and duplicates state routing that Inertia v3 + Wayfinder handle natively.

### Decision 2: Canonical Normalized Translation Rows + Polymorphic `versions` Snapshots

- **Decision**: Enforce a unique `(entity_id, language_id)` constraint on each of the five `*_translations` tables (`question_translations`, `answer_translations`, `category_translations`, `tag_translations`, `response_methodology_step_translations`). First-time translation creation inserts the translation row with `status = 'pending'` (or `'approved'` when authored directly by an Admin) plus initial `versions` record `version_number = 1`. Any subsequent edit to an approved entity or translation leaves the live table untouched and inserts a new `versions` row (`status = 'pending'`, `base_version_id = latest_approved_version_id`, `snapshot = jsonb`).
- **Rationale**: Directly satisfies Constitution Principle III (normalized relational schema; `jsonb` strictly for immutable `versions.snapshot`), Spec `FR-002`, `FR-011`, and Edge Case 5 (impossible to create duplicate published translation rows for the same entity-language pair).
- **Alternatives Considered**:
    - _Multiple historical rows inside `*_translations` without uniqueness_: Rejected because every read/join query would require `latest approved` subqueries, risking `N+1` slowdowns and accidental duplicate published translations.
    - _JSONB `{ar, en}` columns directly on core tables_: Rejected per explicit stakeholder decision and Constitution Principle III.

### Decision 3: Pessimistic Row Locking & Linear Base-Version Conflict Detection

- **Decision**: Inside `ApproveVersion` (wrapped in `DB::transaction()`), acquire a pessimistic row lock (`lockForUpdate()`) on the target `versionable` row and query the latest approved `versions` row for `(versionable_type, versionable_id)`. If `pendingVersion->base_version_id !== latestApprovedVersion?->id`, abort promotion with `StaleBaseVersionConflictException` (HTTP `409 Conflict`). Resolution follows Clarification Q2 strictly: the Admin either rejects the stale proposal with a mandatory `VersionCommentType::ChangeRequest` comment, or submits/approves a new manually merged version referencing `latestApprovedVersion->id` while marking the stale proposal `rejected` with an explanatory comment.
- **Rationale**: Guarantees 100% linear audit lineage (`SC-004`) and eliminates lost-update race conditions when two Admins click Approve concurrently, without building a brittle automatic 3-way text merge engine in Phase 1.
- **Alternatives Considered**:
    - _Optimistic `updated_at` timestamp comparison without `lockForUpdate()`_: Rejected because sub-second concurrent transactions can still race on timestamp granularity.
    - _Force-overwrite flag_: Rejected by stakeholder in Clarification Q2 (`Option A`).

### Decision 4: Cross-Database 4-Vector Search (`PostgreSQL 16+` Production + `SQLite` Test Parity)

- **Decision**: Implement 4-vector search (`SearchKnowledgeBase` Service) querying `questions` where `questions.status = 'approved'`, `questions.deleted_at IS NULL`, and an `approved` `question_translations` row exists for the active `language_id` (`FR-003` / Clarification Q3), matching the query term across:
    1. `question_translations` (`title`, `body`)
    2. `answer_translations` (`short_answer`, `detailed_answer` on non-deleted `approved` answers)
    3. `tag_translations` (`name`, `status = 'approved'`)
    4. `category_translations` (`name`, `description`, `status = 'approved'`)
       On **PostgreSQL 16+**, migrations create `GIN` full-text / trigram indexes (`to_tsvector('simple', ...)` + `pg_trgm` where available) and the query builder uses indexed `tsvector` / `ILIKE` ranking to achieve `< 200ms` P95 (`SC-001`). On **SQLite** (`phpunit.xml` `:memory:`), the same query adapter uses standard parameter-bound `LIKE` over B-tree `(language_id, status)` indexes so all functional and authorization semantics remain 100% identical in fast local/CI test runs.
- **Rationale**: Preserves sub-second `:memory:` Pest execution while unlocking native PostgreSQL 16+ `< 200ms` P95 full-text performance in staging/production without adding external search infrastructure (Meilisearch/Elasticsearch) or unapproved packages.
- **Alternatives Considered**:
    - _Laravel Scout + Meilisearch/Typesense_: Rejected for Phase 1 under Principle II & Principle VIII (avoid extra infrastructure/packages when PostgreSQL 16+ native indexes meet `< 200ms` MVP scale).
    - _PostgreSQL-only SQL syntax with no SQLite driver branch_: Rejected because it would break the project's existing `phpunit.xml` SQLite `:memory:` test harness.

### Decision 5: Enforced Polymorphic Morph Map

- **Decision**: Register `Relation::enforceMorphMap([...])` in `AppServiceProvider::boot()` mapping clean, immutable domain keys (`'user'`, `'question'`, `'answer'`, `'comment'`, `'methodology_step'`, `'question_translation'`, `'answer_translation'`, `'category_translation'`, `'tag_translation'`, `'methodology_step_translation'`) rather than storing `App\Models\...` FQN strings in `versions.versionable_type`, `categorizables.categorizable_type`, `model_has_roles.model_type`, and `model_has_permissions.model_type`.
- **Rationale**: Protects stored database audit history from breaking if internal PHP namespaces or class names ever change, tighten storage footprint, and aligns with `laravel-best-practices` (`rules/eloquent.md`).
- **Alternatives Considered**:
    - _Default Laravel class-name morph strings_: Rejected due to coupling database rows to PHP class paths.

### Decision 6: Soft Deletion, Answered-Question Guard & User Anonymization

- **Decision**:
    - Apply Laravel `SoftDeletes` (`deleted_at`) strictly to `Question`, `Answer`, and `Comment` (`FR-020` / Clarification Q4); keep `versions` and `version_comments` strictly append-only/non-deletable so audit trails never vanish.
    - Enforce in `QuestionPolicy::delete()` AND `DeleteQuestion` Action (with `lockForUpdate()`) that an `Authenticated User` can soft-delete their own Question **only when `answers()->withTrashed()->exists()` is `false`** (or active/submitted answers count is zero — specifically, once any `Answer` record exists on the Question, only an `Admin` may soft-delete it).
    - Refactor `ProfileController::destroy()` to delegate to `DeactivateOrAnonymizeUser`: first verify the user is not the last active `super-admin` (`LastSuperAdminProtectedException`); if the user owns or reviewed any content/translation/version, revoke all Spatie roles/permissions (`syncRoles([])`, `syncPermissions([])`), scrub PII (`name`, `email`, password, 2FA secrets, passkeys, sessions), set `is_active = false` and `anonymized_at = now()`, and retain the `users` row so foreign keys remain intact.
- **Rationale**: Enforces Clarification Q4 at Policy, Action, and Foreign-Key (`RESTRICT`) layers simultaneously.
- **Alternatives Considered**:
    - _Nullable `user_id` with `ON DELETE SET NULL`_: Rejected because setting `reviewed_by` or `submitted_by` to `NULL` would violate `SC-002` and `SC-004` ("100% of publicly visible answers... have recorded reviewer identity").

### Decision 7: Answer Publication Completeness Gate

- **Decision**: Centralize publication readiness validation in a dedicated domain validator/service (`EnsureAnswerPublishable`) invoked inside both `PublishOfficialAnswer` (Admin direct creation) and `ApproveAnswer` / `ApproveVersion` (Admin approval of user-submitted or edited answers). It verifies within the active transaction that the answer possesses:
    1. At least one target language `AnswerTranslation` containing non-blank `short_answer` AND non-blank `detailed_answer`, and
    2. At least one `ResponseMethodologyStep` (`methodology_type` in `1..7`, unique sequential `step_order >= 1`) with non-blank translated `name` and `description` in that language.
       If any element is missing, approval/publication fails with `422 Unprocessable Entity` listing the exact missing components (`FR-010`, Clarification Q5).
- **Rationale**: Satisfies both `Database-ER-Diagram-V2.mmd` (`ANSWERS ||--|{ RESPONSE_METHODOLOGY_STEPS`) and Clarification Q5 while still allowing contributors to save initial `pending` answers without steps.
- **Alternatives Considered**:
    - _Database trigger enforcing >=1 child step on `INSERT` into `answers`_: Rejected because parent `answers` rows must be inserted before child `response_methodology_steps` rows, and contributors are permitted to submit `pending` answers with zero steps initially.

### Decision 8: Asynchronous Notifications via Native Laravel Notifications

- **Decision**: Use Laravel's built-in `Notifications` system (`database` + `mail` channels, adding Laravel's standard `notifications` migration table) queued via `ShouldQueue` (`QUEUE_CONNECTION=database` locally, `sync` in `phpunit.xml`) for two events (`FR-017`):
    - `SubmissionQueuedForReviewNotification` → dispatched to active reviewers holding the matching moderation permission (`questions.moderate` / `answers.moderate` / `versions.review.content`, or `translations.review` / `versions.review.translations` for translation submissions, plus `admin` and `super-admin`) whenever a contributor submits a `pending` Question, Answer, Translation, or Version proposal.
    - `SubmissionReviewedNotification` → dispatched to `submitted_by` / author when an authorized reviewer approves or rejects their Question, Answer, Translation, or Version (attaching the `VersionComment` summary on rejection/change request).
- **Rationale**: Zero third-party notification packages required (Principle II), non-blocking outside transaction commit (`afterCommit()`), and trivially testable with `Notification::fake()`.
- **Alternatives Considered**:
    - _Custom notification tables or third-party WebSocket push in MVP_: Rejected as unnecessary complexity for Phase 1.

### Decision 9: Granular Role & Permission Architecture via `spatie/laravel-permission`

- **Decision**: Fulfill stakeholder requirement `FR-021` using `spatie/laravel-permission` (verified compatible with PHP `8.5` and Laravel `13`, installed only after explicit Phase 1 Dependency Gate approval per Constitution Principle VII):
    1. **Single Source of Truth (No `users.role` Column)**: Omit the scalar `users.role` column completely in favor of Spatie's five normalized tables (`roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`) and `HasRoles` trait on `App\Models\User`.
    2. **Five Seeded Baseline Roles (`RoleName` Enum)**: `RoleAndPermissionSeeder` deterministically seeds `super-admin`, `admin`, `reviewer`, `translator`, and `user` (`web` guard), protecting these five system roles against deletion or renaming (`SystemRoleProtectedException` → HTTP `409`).
    3. **Code-Defined Permission Catalog (`PermissionName` Enum)**: All 19 granular capabilities (`questions.*`, `answers.*`, `comments.*`, `versions.*`, `translations.*`, `languages.manage`, `categories.manage`, `tags.manage`, `related-questions.manage`, `users.manage`, `roles.manage`) are backed by `App\Enums\PermissionName` and seeded as a read-only permission catalog, while `super-admin` users (`roles.manage`) can create/update/delete custom roles composed of those permissions and assign multiple roles or direct permissions to users.
    4. **Registration, Deactivation & Super-Admin Lockout Guards**:
        - `CreateNewUser` (Fortify registration) automatically assigns `RoleName::User->value` inside `DB::transaction` and ignores any client-supplied role/permission fields (`FR-007`, `FR-018`).
        - Inactive/anonymized accounts (`is_active = false`) are blocked both at Fortify authentication (`Fortify::authenticateUsing`) and on active sessions (`EnsureUserIsActive` middleware).
        - `Gate::before` in `AppServiceProvider` grants active `super-admin` accounts universal ability bypass, while `SyncUserAuthorization` / `UpdateUserStatus` blocks non-`super-admin` actors from modifying `super-admin` accounts and prevents removing `super-admin` or deactivating the last active `super-admin` (`LastSuperAdminProtectedException` → HTTP `409`).
        - Reset Spatie's permission cache (`app(PermissionRegistrar::class)->forgetCachedPermissions()`) in seeders and Pest `beforeEach` hooks where needed.
- **Rationale**: Stakeholder-mandated industry standard for Laravel granular RBAC; avoids split-brain sync bugs with a scalar `users.role` column and cleanly separates `translator`, `reviewer`, `admin`, and `super-admin` duties from Day 1.
- **Alternatives Considered**:
    - _Dual storage (`users.role` + Spatie tables)_: Rejected under Principle III (violates normalization and creates out-of-sync authorization vulnerabilities).
    - _Allowing arbitrary user-typed permission strings in UI_: Rejected because unmapped permission strings are never checked by application `Policies`, creating false security assumptions.
