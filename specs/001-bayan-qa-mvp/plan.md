# Implementation Plan: BAYAN Phase 1 MVP — Multilingual Questions, Answers & Revision Review Platform

**Branch**: `001-bayan-qa-mvp` | **Date**: 2026-12-26 | **Spec**: [specs/001-bayan-qa-mvp/spec.md](./spec.md)

**Input**: Feature specification from `specs/001-bayan-qa-mvp/spec.md` (including `FR-021` Spatie Permission 5-role granular RBAC amendment)

## Summary

Implement the complete **BAYAN Phase 1 MVP** on `bayan-backend` using conventional Laravel 13 architecture: an 18-entity normalized multilingual knowledge and Q&A domain model (`languages` + five `*_translations` tables + dual-tier `answers` + 7-type `response_methodology_steps` + hierarchical polymorphic `categories`, `tags`, `related_questions`, `comments`, and an immutable polymorphic `versions` + `version_comments` snapshot review engine) paired with **`spatie/laravel-permission`** normalized RBAC tables (`roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`) seeding five baseline roles (`super-admin`, `admin`, `reviewer`, `translator`, `user`) and 19 code-defined domain permissions. A single shared core of focused `Actions`, coordinating `Services`, `FormRequests`, `Policies`, and Eloquent `API Resources` powers both `/api/v1/*` JSON endpoints and Inertia v3 + React 19 + TypeScript + Wayfinder pages, delivered strictly one user-approved phase at a time (`Phases 1–10`).

## Technical Context

**Language/Version**: PHP `^8.3` (PHP 8.5 active runtime), TypeScript `^5.7`

**Primary Dependencies**: Laravel `^13.17`, `spatie/laravel-permission` (stakeholder-mandated in `FR-021`; installed in Phase 1 only after explicit Dependency Gate approval), Fortify `^1.45` (2FA & Passkeys), Wayfinder `^0.1`, Inertia.js `^3.0`, React `^19.2`, Tailwind CSS `^4.0`, Radix UI, Vite (`vite-plus`)

**Storage**: Relational SQL — PostgreSQL `16+` target production architecture (with native `jsonb` for `versions.snapshot` and conditional `GIN` full-text indexes across the 4 search vectors); SQLite (`:memory:` / local file) fully supported for fast isolated Pest execution

**Testing**: Pest `^5.5` (including built-in `arch()` architecture testing), `pest-plugin-laravel` `^5.0`, Larastan `^3.9` (Level 7), Laravel Pint `^1.27` (plus explicit user-approval-gated Phase 8 additions for `PCOV`/`Xdebug`, `pest-plugin-browser`, snapshot testing, and `infection/infection` mutation testing)

**Target Platform**: Linux server / web application (SSR-capable Inertia v3 + `/api/v1` REST JSON API)

**Project Type**: Conventional Laravel 13 web application & API backend (`bayan-backend`)

**Performance Goals**: `< 200ms` P95 latency on 4-vector search (`Questions`, `Answers`, `Tags`, `Categories`); cached Spatie Permission lookups via `PermissionRegistrar`; zero `N+1` query regressions across listings, detail views, and moderation diffs

**Constraints**: Strict ACID `DB::transaction` + `lockForUpdate()` on version/content approvals, conflict detection, and role/lockout checks; soft deletion on `questions`/`answers`/`comments` with moderation-gated deletion once a question has answers; account anonymization/deactivation (with Spatie role/permission detachment) instead of hard deletion when historical records exist; protection of the 5 system roles and last active `super-admin`; English-only repository artifacts (`en`); explicit user approval required before starting **any** phase or installing **any** package

**Scale/Scope**: 18 domain tables + 5 Spatie Permission RBAC tables + framework `notifications` table (24 tables total), 8 backed `TitleCase` Enums (`RoleName`, `PermissionName`, `TextDirection`, `ContentStatus`, `VersionStatus`, `VersionCommentType`, `CategoryType`, `MethodologyType`), ~32 focused single-purpose `Actions` + 3 coordinating `Services`, `/api/v1` REST endpoints, and 10 Inertia v3 React pages across `Guest` and the 5 seeded roles (`user`, `translator`, `reviewer`, `admin`, `super-admin`)

## Constitution Check

_GATE: Passed before Phase 0 research AND re-verified after Phase 1 design (`research.md`, `data-model.md`, `contracts/`, `quickstart.md`)._

- [x] **Principle I (Conventional Architecture & Anti-Bloat)**: Uses standard Laravel directories (`app/Actions`, `app/DTOs`, `app/Enums`, `app/Http/*`, `app/Models`, `app/Notifications`, `app/Policies`, `app/Rules`, `app/Services`); zero domain-module folder trees, zero speculative repositories/interfaces, thin ~20–40 line controllers, and fixes existing `ProfileController::destroy` direct model deletion.
- [x] **Principle II (Strict Modern PHP & Laravel Standards)**: Follows `app/Models/User.php` PHP 8 attributes (`#[Fillable]`, `#[Hidden]`) + `casts(): array` + `HasRoles`, explicit parameter/return/property types, 8 `TitleCase` backed PHP Enums, `readonly` DTOs where justified, Larastan Level 7 + Pint. Adding `spatie/laravel-permission` satisfies Principle II because Laravel core lacks persisted assignable roles/permissions and the package is explicitly mandated by the stakeholder (`FR-021`).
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

### Source Code (repository root)

```text
app/
├── Actions/
│   ├── Answers/                    # SubmitAnswer, PublishOfficialAnswer, ApproveAnswer, RejectAnswer, SoftDeleteAnswer
│   ├── Comments/                   # CreateComment, UpdateComment, SoftDeleteComment
│   ├── Languages/                  # CreateLanguage, UpdateLanguage, SetDefaultLanguage
│   ├── Questions/                  # SubmitQuestion, ApproveQuestion, RejectQuestion, SoftDeleteQuestion, SyncRelatedQuestions
│   ├── Roles/                      # CreateCustomRole, UpdateRolePermissions, DeleteCustomRole, SyncUserAuthorization
│   ├── Taxonomy/                   # CreateCategory, UpdateCategory, DeleteCategory, CreateTag, UpdateTag, DeleteTag
│   ├── Users/                      # UpdateUserStatus, DeactivateOrAnonymizeUser
│   └── Versions/                   # ProposeVersionEdit, ApproveVersion, RejectVersion, MergeResolveVersionConflict, AddVersionComment
├── Concerns/                       # Existing PasswordValidationRules, ProfileValidationRules + HasTranslations, HasVersions traits
├── DTOs/                           # SearchFilterData, VersionDiffData, VersionSnapshotSchema (readonly)
├── Enums/                          # RoleName, PermissionName, TextDirection, ContentStatus, VersionStatus, VersionCommentType, CategoryType, MethodologyType
├── Exceptions/                     # StaleBaseVersionConflictException, QuestionHasAnswersDeletionException, DefaultLanguageProtectedException, UnpublishableAnswerException, SystemRoleProtectedException, LastSuperAdminProtectedException
├── Http/
│   ├── Controllers/
│   │   ├── Api/V1/                 # Thin REST API v1 controllers (Languages, Categories, Tags, Questions, Answers, Comments, Search, Versions, MySubmissions, Admin/* including AdminRoleController & AdminPermissionController)
│   │   ├── Web/                    # Thin Inertia v3 reader & contributor controllers
│   │   ├── Admin/                  # Thin Inertia v3 ModerationStudioController, TaxonomyManagementController, UserManagementController, RoleManagementController
│   │   └── Settings/               # Existing ProfileController (refactored to DeactivateOrAnonymizeUser) & SecurityController
│   ├── Middleware/                 # Existing HandleAppearance, HandleInertiaRequests (extended with locale & roles/permissions) + ResolveActiveLanguage, EnsureUserIsActive (+ Spatie Role/Permission middleware aliases)
│   ├── Requests/                   # FormRequests grouped by Questions, Answers, Comments, Versions, Moderation, Admin (Languages, Taxonomy, Users, Roles), Settings
│   └── Resources/                  # LanguageResource, CategoryResource, TagResource, QuestionSummaryResource, QuestionDetailResource, AnswerResource, MethodologyStepResource, CommentResource, VersionHistoryResource, VersionCommentResource, VersionDiffResource, RoleResource, PermissionResource, AdminUserResource
├── Models/                         # User (extended with HasRoles, is_active, anonymized_at) + Language, Question, QuestionTranslation, Answer, AnswerTranslation, ResponseMethodologyStep, ResponseMethodologyStepTranslation, Comment, Category, CategoryTranslation, Tag, TagTranslation, CategoryAssignment, QuestionTag, RelatedQuestion, Version, VersionComment
├── Notifications/                  # SubmissionQueuedForReviewNotification, SubmissionReviewedNotification (ShouldQueue, afterCommit)
├── Policies/                       # QuestionPolicy, AnswerPolicy, CommentPolicy, VersionPolicy, LanguagePolicy, CategoryPolicy, TagPolicy, UserPolicy, RolePolicy
├── Providers/                      # AppServiceProvider (enforceMorphMap, Gate::before active super-admin rule, rate limiters), FortifyServiceProvider (active-user login guard)
├── Rules/                          # NoCategoryParentCycle, MatchingCategoryType, DistinctMethodologyStepOrder
└── Services/                       # SearchKnowledgeBaseService, VersionDiffService, EnsureAnswerPublishableService

database/
├── factories/                      # Factories with pending/approved/rejected & role states for all domain models
├── migrations/                     # Spatie permission tables migration + additive users status migration + notifications + 17 domain tables + conditional pgsql GIN indexes
└── seeders/                        # LanguageSeeder (ar default RTL, en LTR), RoleAndPermissionSeeder (5 roles + 19 permissions + initial super-admin), TaxonomySeeder, DemoKnowledgeSeeder

resources/js/
├── actions/                        # Wayfinder auto-generated controller actions
├── components/                     # Shared RTL/LTR switcher, fallback notice badge, 7-step methodology viewer, side-by-side JSON diff viewer
├── layouts/                        # Updated root directionality (<html lang dir>) & permission-aware navigation
├── pages/
│   ├── questions/                  # index.tsx, show.tsx, create.tsx
│   ├── submissions/                # index.tsx
│   ├── versions/                   # history.tsx
│   └── admin/                      # moderation/{index,show}.tsx, taxonomy/index.tsx, users/index.tsx, roles/index.tsx
└── routes/                         # Wayfinder auto-generated named routes

routes/
├── api.php                         # Mounted at /api/v1 in bootstrap/app.php
├── web.php                         # Public discovery, contributor flows & permission-guarded /admin/* Inertia routes
├── settings.php                    # Existing profile/security/passkey routes
└── console.php

tests/
├── Unit/                           # DTOs, Rules, VersionDiffService, EnsureAnswerPublishableService, Enum helpers
├── Feature/                        # Migrations/constraints, Spatie 5-role & 19-permission matrix, Models/scopes, Validation, Actions/transactions, API v1 endpoints, Inertia flows, Notifications
├── Architecture/                   # Pest v5 arch() rules (thin controllers, no fat models, strict types/enums, layer boundaries)
└── Browser/                        # Created in Phase 8 only after explicit approval of browser plugin
```

**Structure Decision**: Strictly follows the conventional Laravel 13 layout mandated by Constitution Principle I and `project.md` Section 1.1, integrating `spatie/laravel-permission` seamlessly via `HasRoles`, `RoleName` / `PermissionName` backed Enums, `Policies`, and standard `app/Actions/Roles/` use cases without introducing custom authorization frameworks or repository bloat.

## Approval-Gated Execution Alignment (`Phases 1–10`)

Per Constitution Principle VII, completing this `/speckit-plan` refresh concludes **Phase 0 (Read-Only Analysis & Architecture Design)**. Downstream `/speckit-tasks` regeneration MUST update the small-task breakdown to include explicit Phase 1 Dependency Gate approval & setup for `spatie/laravel-permission`, `RoleAndPermissionSeeder` (`super-admin`, `admin`, `reviewer`, `translator`, `user`), permission-scoped moderation for `translator` and `reviewer`, and `super-admin` role/permission management, with explicit user approval required before starting every phase.

## Complexity Tracking

No Constitution Check violations exist; `spatie/laravel-permission` is an explicit stakeholder requirement (`FR-021`) filling a capability absent from Laravel core, with zero speculative repositories or domain-module trees introduced.
