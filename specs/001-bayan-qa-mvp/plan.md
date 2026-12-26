# Implementation Plan: BAYAN Phase 1 MVP — Multilingual Questions, Answers & Revision Review Platform

**Branch**: `001-bayan-qa-mvp` | **Date**: 2026-12-26 | **Spec**: [specs/001-bayan-qa-mvp/spec.md](./spec.md)

**Input**: Feature specification from `specs/001-bayan-qa-mvp/spec.md` (including `FR-021` Spatie Permission 5-role granular RBAC amendment)

## Summary

Implement the complete **BAYAN Phase 1 MVP** on `bayan-backend` using the ratified Feature-Based Architecture (`app/Features/*`, `app/Shared/*`, `app/Providers/*`): an 18-entity normalized multilingual knowledge and Q&A domain model (`languages` + five `*_translations` tables + dual-tier `answers` + 7-type `response_methodology_steps` + hierarchical polymorphic `categories`, `tags`, `related_questions`, `comments`, and an immutable polymorphic `versions` + `version_comments` snapshot review engine) paired with **`spatie/laravel-permission`** normalized RBAC tables (`roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`) seeding five baseline roles (`super-admin`, `admin`, `reviewer`, `translator`, `user`) and 19 code-defined domain permissions. A single shared core of focused `Actions`, coordinating `Services`, `FormRequests`, `Policies`, and Eloquent `API Resources` powers both `/api/v1/*` JSON endpoints and Inertia v3 + React 19 + TypeScript + Wayfinder pages, delivered strictly one user-approved phase at a time (`Phases 1–10`).

## Technical Context

**Language/Version**: PHP `^8.3` (PHP 8.5 active runtime), TypeScript `^5.7`

**Primary Dependencies**: Laravel `^13.17`, `spatie/laravel-permission` (stakeholder-mandated in `FR-021`; installed in Phase 1 only after explicit Dependency Gate approval), Fortify `^1.45` (2FA & Passkeys), Wayfinder `^0.1`, Inertia.js `^3.0`, React `^19.2`, Tailwind CSS `^4.0`, Radix UI, Vite (`vite-plus`)

**Storage**: Relational SQL — PostgreSQL `16+` target production architecture (with native `jsonb` for `versions.snapshot` and conditional `GIN` full-text indexes across the 4 search vectors); SQLite (`:memory:` / local file) fully supported for fast isolated Pest execution

**Testing**: Pest `^5.5` (including built-in `arch()` architecture testing), `pest-plugin-laravel` `^5.0`, Larastan `^3.9` (Level 7), Laravel Pint `^1.27` (plus explicit user-approval-gated Phase 8 additions for `PCOV`/`Xdebug`, `pest-plugin-browser`, snapshot testing, and `infection/infection` mutation testing)

**Target Platform**: Linux server / web application (SSR-capable Inertia v3 + `/api/v1` REST JSON API)

**Project Type**: Feature-Based Laravel 13 web application & API backend (`bayan-backend`)

**Performance Goals**: `< 200ms` P95 latency on 4-vector search (`Questions`, `Answers`, `Tags`, `Categories`); cached Spatie Permission lookups via `PermissionRegistrar`; zero `N+1` query regressions across listings, detail views, and moderation diffs

**Constraints**: Strict ACID `DB::transaction` + `lockForUpdate()` on version/content approvals, conflict detection, and role/lockout checks; soft deletion on `questions`/`answers`/`comments` with moderation-gated deletion once a question has answers; account anonymization/deactivation (with Spatie role/permission detachment) instead of hard deletion when historical records exist; protection of the 5 system roles and last active `super-admin`; English-only repository artifacts (`en`); explicit user approval required before starting **any** phase or installing **any** package

**Scale/Scope**: 18 domain tables + 5 Spatie Permission RBAC tables + framework `notifications` table (24 tables total), 8 backed `TitleCase` Enums (`RoleName`, `PermissionName`, `TextDirection`, `ContentStatus`, `VersionStatus`, `VersionCommentType`, `CategoryType`, `MethodologyType`), ~32 focused single-purpose `Actions` + 3 coordinating `Services`, `/api/v1` REST endpoints, and 10 Inertia v3 React pages across `Guest` and the 5 seeded roles (`user`, `translator`, `reviewer`, `admin`, `super-admin`)

## Constitution Check

_GATE: Passed before Phase 0 research AND re-verified after Phase 1 design (`research.md`, `data-model.md`, `contracts/`, `quickstart.md`)._

- [x] **Principle I (Feature-Based Architecture & Anti-Bloat — Constitution `v2.0.0`)**: Uses `app/Features/{FeatureName}/*`, `app/Shared/*`, and `app/Providers/*` per `docs/architecture/feature-based-architecture.md`; zero empty directories, zero speculative repositories/interfaces, thin ~20–40 line controllers, unidirectional `DAG`, and fixes existing `ProfileController::destroy` direct model deletion.
- [x] **Principle II (Strict Modern PHP & Laravel Standards)**: Follows `app/Features/Users/Models/User.php` PHP 8 attributes (`#[Fillable]`, `#[Hidden]`, `#[UseFactory]`) + `casts(): array` + `HasRoles`, explicit parameter/return/property types, 8 `TitleCase` backed PHP Enums, `readonly` DTOs where justified, Larastan Level 7 + Pint. Adding `spatie/laravel-permission` satisfies Principle II because Laravel core lacks persisted assignable roles/permissions and the package is explicitly mandated by the stakeholder (`FR-021`).
- [x] **Principle III (Relational Integrity & Auditability)**: 18 normalized domain tables + 5 normalized Spatie RBAC tables (eliminating any duplicate `users.role` scalar column), `RESTRICT` FKs protecting audit lineage, `UNIQUE(entity_id, language_id)` on all 5 translation tables, `CHECK (question_id < related_question_id)`, `jsonb` strictly confined to immutable `versions.snapshot`, additive reversible migrations, and `DB::transaction` + `lockForUpdate()` on approvals and role lockout checks.
- [x] **Principle IV (Thin HTTP Boundaries & Security)**: Dedicated `FormRequest` classes (+ `NoCategoryParentCycle`, `MatchingCategoryType`, `DistinctMethodologyStepOrder`), server-side `Policies` + Spatie `permission` middleware + `EnsureUserIsActive` + `Gate::before` active `super-admin` rule, never trusting client `user_id`/`roles`/`permissions`/`status`, rate-limited endpoints, and standardized Eloquent `API Resources` + typed Inertia v3 props.
- [x] **Principle V (Pest-First Testing & 100% Target)**: Mandatory Pest `v5` Feature, Unit, and `arch()` Architecture tests built alongside every phase targeting 100% line/branch coverage of relevant application code, covering all 5 seeded roles and permission boundaries.
- [x] **Principle VI (Evidence-Based Performance & Async Discipline)**: Explicit eager loading, Spatie `PermissionRegistrar` caching, PostgreSQL `GIN` full-text indexes across all 4 search vectors, pagination bounds (`<= 50`), Inertia v3 `Inertia::defer()` on secondary detail panels, and `ShouldQueue` (`afterCommit`) on review notifications.
- [x] **Principle VII (Phase-Gated Execution & Dependency Gate)**: `spatie/laravel-permission` installation is explicitly gated behind Phase 1 user approval before modifying `composer.json`; all phases require the 9-point Pre-Phase Approval Request before starting and 11-point Phase Completion Report upon finishing.
- [x] **English-Only Artifact Policy**: `plan.md`, `research.md`, `data-model.md`, `contracts/*`, `quickstart.md`, and all planned code/tests/migrations/docs are 100% authored in English (`en`).

## Project Structure

### Documentation (this feature)

```text
specs/001-bayan-qa-mvp/
├── spec.md                         # Clarified feature specification (21 FRs, 6 US, 9 SCs, 5 Spatie roles)
├── checklists/
│   └── requirements.md             # 16/16 passing Spec Quality Checklist (Iteration 2)
├── plan.md                         # This implementation plan
├── research.md                     # Phase 0 codebase audit & 9 resolved design decisions
├── data-model.md                   # 18 domain entities + 5 Spatie RBAC tables, 8 Enums, state transitions
├── quickstart.md                   # Runnable verification & 5-role RBAC test scenarios
└── contracts/
    ├── http-api-v1.md              # /api/v1 REST endpoints, Spatie permission gates & Resource shapes
    └── inertia-ui-contracts.md     # Inertia v3 + Wayfinder shared roles/permissions props & 10 page contracts
```

### Source Code (repository root — synchronized with Feature-Based Architecture `v2.0.0`)

```text
app/
├── Features/
│   ├── Answers/                    # Answer, AnswerTranslation, ResponseMethodologyStep, ResponseMethodologyStepTranslation, MethodologyType, DistinctMethodologyStepOrder, EnsureAnswerPublishableService, UnpublishableAnswerException, SubmitAnswer, PublishOfficialAnswer, ApproveAnswer, RejectAnswer, SoftDeleteAnswer, AnswerPolicy, AnswerResource, MethodologyStepResource, StoreAnswerRequest, AnswerController, ContributorAnswerController
│   ├── Auth/                       # Existing CreateNewUser, ResetUserPassword, SecurityController, PasswordUpdateRequest, TwoFactorAuthenticationRequest + planned CreateCustomRole, UpdateRolePermissions, DeleteCustomRole, RolePolicy, RoleResource, PermissionResource, StoreCustomRoleRequest, UpdateCustomRoleRequest, AdminRoleController, AdminPermissionController, RoleManagementController, SystemRoleProtectedException, LastSuperAdminProtectedException
│   ├── Categories/                 # Category, CategoryTranslation, CategoryAssignment, CategoryType, CreateCategory, UpdateCategory, DeleteCategory, NoCategoryParentCycle, MatchingCategoryType, CategoryPolicy, CategoryResource, StoreCategoryRequest, UpdateCategoryRequest, CategoryController, AdminCategoryController, TaxonomyManagementController
│   ├── Comments/                   # Comment, CreateComment, UpdateComment, SoftDeleteComment, CommentPolicy, CommentResource, StoreCommentRequest, UpdateCommentRequest, CommentController, ContributorCommentController
│   ├── Languages/                  # Language, CreateLanguage, UpdateLanguage, SetDefaultLanguage, LanguagePolicy, LanguageResource, StoreLanguageRequest, UpdateLanguageRequest, LanguageController, AdminLanguageController, DefaultLanguageProtectedException
│   ├── Questions/                  # Question, QuestionTranslation, RelatedQuestion, SearchFilterData, SearchKnowledgeBaseService, SubmitQuestion, ApproveQuestion, RejectQuestion, SoftDeleteQuestion, SyncRelatedQuestions, QuestionHasAnswersDeletionException, QuestionPolicy, QuestionSummaryResource, QuestionDetailResource, StoreQuestionRequest, LinkRelatedQuestionRequest, QuestionController, SearchController, PublicQuestionController, ContributorQuestionController, AdminRelatedQuestionController
│   ├── Tags/                       # Tag, TagTranslation, QuestionTag, CreateTag, UpdateTag, DeleteTag, TagPolicy, TagResource, StoreTagRequest, UpdateTagRequest, TagController, AdminTagController
│   ├── Users/                      # Existing User (extended with HasRoles, is_active, anonymized_at), ProfileController (refactored to DeactivateOrAnonymizeUser), ProfileUpdateRequest, ProfileDeleteRequest, ProfileValidationRules + planned UpdateUserStatus, DeactivateOrAnonymizeUser, SyncUserAuthorization, UserPolicy, AdminUserResource, UpdateUserStatusRequest, SyncUserAuthorizationRequest, AdminUserController, UserManagementController
│   └── Versioning/                 # Version, VersionComment, VersionCommentType, VersionDiffData, VersionSnapshotSchema, VersionDiffService, StaleBaseVersionConflictException, ProposeVersionEdit, ApproveVersion, RejectVersion, MergeResolveVersionConflict, AddVersionComment, SubmissionQueuedForReviewNotification, SubmissionReviewedNotification, VersionPolicy, VersionHistoryResource, VersionCommentResource, VersionDiffResource, moderation requests, MySubmissionsController, InitialSubmissionModerationController, MySubmissionsPageController, VersionController, VersionHistoryController, VersionModerationController, ModerationStudioController
├── Providers/
│   ├── AppServiceProvider.php      # enforceMorphMap, Gate::before active super-admin rule, rate limiters
│   └── FortifyServiceProvider.php  # active-user login guard, Auth action bindings
└── Shared/
    ├── Controllers/                # Controller (abstract base)
    ├── Enums/                      # RateLimiterType, RoleName, PermissionName + planned TextDirection, ContentStatus, VersionStatus
    ├── Middleware/                 # HandleAppearance, HandleInertiaRequests (extended with locale & roles/permissions) + planned ResolveActiveLanguage, EnsureUserIsActive
    └── Traits/                     # PasswordValidationRules + planned HasTranslations, HasVersions
```

**Structure Decision**: Strictly follows the Feature-Based Architecture (`app/Features/*`, `app/Shared/*`, `app/Providers/*`) mandated by Constitution `v2.0.0` Principle I and `docs/architecture/feature-based-architecture.md`, creating feature directories only as concrete files land and integrating `spatie/laravel-permission` seamlessly via `HasRoles`, `App\Shared\Enums\{RoleName,PermissionName}` backed Enums, feature `Policies`, and `App\Features\Auth\Actions\*` use cases without introducing custom authorization frameworks or repository bloat.

## Approval-Gated Execution Alignment (`Phases 1–10`)

Per Constitution Principle VII, completing this `/speckit-plan` refresh concludes **Phase 0 (Read-Only Analysis & Architecture Design)**. Downstream `/speckit-tasks` regeneration MUST update the small-task breakdown to include explicit Phase 1 Dependency Gate approval & setup for `spatie/laravel-permission`, `RoleAndPermissionSeeder` (`super-admin`, `admin`, `reviewer`, `translator`, `user`), permission-scoped moderation for `translator` and `reviewer`, and `super-admin` role/permission management, with explicit user approval required before starting every phase.

## Complexity Tracking

No Constitution Check violations exist; `spatie/laravel-permission` is an explicit stakeholder requirement (`FR-021`) filling a capability absent from Laravel core, with zero speculative repositories or domain-module trees introduced.
