# BAYAN Phase 1 MVP — System Architecture, Spatie RBAC & Polymorphic Versioning

**Status**: Active (`001-bayan-qa-mvp`)

**Related Guides**:

- [Feature-Based Architecture Reference Guide](./feature-based-architecture.md)
- [Frontend Feature-Based Architecture Guide](./frontend-architecture.md)
- [Application Localization Guide](./localization.md)
- [Phase 1 Normalized Database & Index Reference](../database/phase1-schema.md)
- [HTTP REST API v1 Reference](../api/v1-reference.md)

---

## 1. Architectural Overview

BAYAN Phase 1 MVP delivers a bilingual (`ar` RTL / `en` LTR, extensible to any active language) scholarly Question, Dual-Tier Answer, 7-Methodology Proof, and Non-Destructive Editorial Review platform. A single domain core powers both `/api/v1/*` JSON endpoints and Inertia.js v3 + React 19 + TypeScript + Wayfinder SPA pages.

```mermaid
flowchart TD
    Client["Inertia v3 React 19 SPA / REST API Client"]
    Middleware["Global & Route Middleware (ResolveActiveLanguage, auth:sanctum, verified, EnsureUserIsActive, Spatie permission, RateLimiter)"]
    FormRequest["Feature FormRequests & Validation Rules (NoCategoryParentCycle, MatchingCategoryType, DistinctMethodologyStepOrder)"]
    Controller["Thin Feature Controllers (~20-40 lines/method, zero DB:: calls)"]
    Actions["Focused Actions & Cohesive Services (DB::transaction + lockForUpdate)"]
    Models["Normalized Eloquent Models (18 Domain Tables + 5 Spatie RBAC Tables)"]
    Resources["LocalizedJsonResource / Typed Inertia v3 Props (with Inertia::defer)"]

    Client --> Middleware --> FormRequest --> Controller --> Actions --> Models
    Controller --> Resources
```

### Active Feature Boundaries (`app/`)

All PHP domain logic lives under a single `"App\\": "app/"` PSR-4 root divided strictly into `App\Features\*`, `App\Shared\*`, and `App\Providers\*`:

| Namespace                 | Core Responsibilities                                                                                                                                                                                                           |
| :------------------------ | :------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `App\Features\Languages`  | Active platform languages, single-default invariant (`SetDefaultLanguage`), `DefaultLanguageProtectedException`, and `LanguageInUseConflictException`.                                                                          |
| `App\Features\Categories` | Typed hierarchical categories (`CategoryType`: `Question = 1`, `Answer = 2`), localized translations, `NoCategoryParentCycle`, and `MatchingCategoryType`.                                                                      |
| `App\Features\Tags`       | Multilingual tags, `QuestionTag` pivot management, and localized tag filtering.                                                                                                                                                 |
| `App\Features\Questions`  | Question submission/moderation lifecycle, canonical `(min_id, max_id)` `RelatedQuestion` links, `PublishedQuestionDetailService`, and 4-vector `SearchKnowledgeBaseService`.                                                    |
| `App\Features\Answers`    | Dual-tier answers (`short_answer` + `detailed_answer`), 7-type `ResponseMethodologyStep` proofs, `DistinctMethodologyStepOrder`, and the `EnsureAnswerPublishableService` completeness gate.                                    |
| `App\Features\Comments`   | Authenticated discussion comments on published questions with ownership/moderation soft-delete controls.                                                                                                                        |
| `App\Features\Versioning` | Immutable polymorphic `Version` snapshots, `VersionSnapshotSchema`, field-level `VersionDiffService`, stale-base conflict resolution, `VersionComment` feedback, and queued review notifications.                               |
| `App\Features\Users`      | `User` model (`HasRoles`, `HasApiTokens`, Fortify 2FA & Passkeys, `SoftDeletes`), `UpdateUserStatus`, `SyncUserAuthorization`, and `DeactivateOrAnonymizeUser`.                                                                 |
| `App\Features\Auth`       | Fortify user registration (`CreateNewUser` assigning baseline `user` role), custom Spatie role CRUD (`CreateCustomRole`, `UpdateRolePermissions`, `DeleteCustomRole`), `RolePolicy`, and system/super-admin lockout exceptions. |
| `App\Features\Dbml`       | Local-environment-only DBML schema visualization studio (`EnsureLocalDbmlEnvironment`).                                                                                                                                         |
| `App\Shared`              | Cross-feature enums (`RoleName`, `PermissionName`, `ContentStatus`, `VersionStatus`, `TextDirection`, `RateLimiterType`), `DomainHttpException`, localization resolvers, `LocalizedJsonResource`, and global middleware.        |

Architectural invariants (layer isolation, `final readonly` DTOs, `final` Policies and Exceptions, `TitleCase` Enum cases, zero `Repositories`/`Interfaces` bloat, and `<= 200`-line controller files) are continuously verified by `tests/Architecture/LayerArchitectureTest.php`.

---

## 2. Spatie 5-Role Granular RBAC & Lockout Protection

Authorization combines **`spatie/laravel-permission`** (`guard_name = 'web'`, cached via `PermissionRegistrar`) with Laravel `Policies`, route `permission:` middleware, and `EnsureUserIsActive`. There is no scalar `users.role` column; users may hold multiple roles and optional direct permissions.

### 2.1 Five Protected System Roles (`App\Shared\Enums\RoleName`)

`Database\Seeders\RoleAndPermissionSeeder` seeds 19 code-defined permissions (`App\Shared\Enums\PermissionName`) and maps them cumulatively across five protected baseline roles:

| System Role   | Cumulative Permissions Granted                                                                                                                                          | Operational Scope                                                                                                                                                                    |
| :------------ | :---------------------------------------------------------------------------------------------------------------------------------------------------------------------- | :----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `user`        | `questions.submit`, `comments.create`, `answers.submit`, `versions.propose`, `translations.submit`                                                                      | Default role assigned automatically upon registration. Submits pending questions, answers, translations, revision proposals, and discussion comments.                                |
| `translator`  | All `user` permissions + `translations.review`, `versions.review.translations`                                                                                          | Reviews, compares, approves, rejects, and merge-resolves `*_translation` version proposals inside the Editorial Diff Studio; blocked from non-translation moderation and governance. |
| `reviewer`    | All `translator` permissions + `questions.moderate`, `comments.moderate`, `answers.moderate`, `versions.review.content`                                                 | Full scholarly moderation across initial pending questions/answers, comments, and all 9 versionable entity types in the Editorial Diff Studio.                                       |
| `admin`       | All `reviewer` permissions + `questions.publish`, `answers.publish`, `languages.manage`, `categories.manage`, `tags.manage`, `related-questions.manage`, `users.manage` | Direct official Q&A publication, language/taxonomy/related-link governance, and non-`super-admin` user status and non-privileged role assignments.                                   |
| `super-admin` | All 19 `PermissionName` cases (including `roles.manage`) + `Gate::before` universal active-user bypass                                                                  | Custom role creation, 19-permission matrix assignment, direct user permission grants, and `super-admin` account governance.                                                          |

### 2.2 Mandatory Security & Governance Invariants

1. **Active Account Gate (`EnsureUserIsActive` & `Gate::before`)**: Deactivated (`is_active = false`) or soft-deleted/anonymized users are denied login, stripped of `Gate::before` bypass, and immediately rejected with `403 ACCOUNT_INACTIVE` (invalidating active web sessions).
2. **Untrusted Input Prohibition (`FR-018`)**: Contributor `FormRequest` classes explicitly reject (`prohibited`) client-supplied `user_id`, `status`, `role`, `roles`, `permissions`, `reviewed_by`, and `reviewed_at` fields (`422 Unprocessable Entity`).
3. **System Role Immutability (`409 SYSTEM_ROLE_PROTECTED`)**: `RolePolicy` and `UpdateRolePermissions` / `DeleteCustomRole` block renaming, mutating baseline permissions on, or deleting any of the five `RoleName` system roles while allowing `super-admin` to create, update, and delete custom roles.
4. **Privilege Escalation Prevention (`403 Forbidden`)**: `UserPolicy` and `SyncUserAuthorization` block any non-`super-admin` actor (including `admin`) from deactivating, modifying, or granting `super-admin` or direct permissions to any user.
5. **Last Active Super-Admin Lockout Guard (`409 LAST_SUPER_ADMIN_PROTECTED`)**: `UpdateUserStatus`, `SyncUserAuthorization`, and `DeactivateOrAnonymizeUser` acquire row locks (`lockForUpdate()`) inside `DB::transaction` to guarantee at least one active `super-admin` remains on the platform at all times.
6. **Answer Completeness Applies Even to `super-admin`**: While `Gate::before` grants authorization bypass, `EnsureAnswerPublishableService` is a domain data-integrity invariant (`422 UNPUBLISHABLE_ANSWER`) enforced unconditionally before any answer enters `approved` status.

---

## 3. Polymorphic Non-Destructive Versioning & Conflict Resolution

Every editorial mutation preserves historical audit lineage through `versions` and `version_comments`.

### 3.1 Enforced Polymorphic Morph Map (`AppServiceProvider::configureMorphMap`)

`Relation::enforceMorphMap` locks persistent string aliases so class movements never corrupt stored polymorphic rows:

- **RBAC Subject**: `user`
- **Core Content & Discussion**: `question`, `answer`, `comment`, `methodology_step`
- **Localized Translations**: `question_translation`, `answer_translation`, `category_translation`, `tag_translation`, `methodology_step_translation`

### 3.2 Editorial Lifecycle & Concurrency Control

```mermaid
stateDiagram-v2
    [*] --> PendingV1: Contributor submits Question / Answer
    [*] --> ApprovedV1: Admin / Super-Admin publishes directly
    PendingV1 --> ApprovedV1: Reviewer / Admin approves (locks row + Q5 check for Answer)
    PendingV1 --> RejectedV1: Reviewer / Admin rejects (mandatory feedback comment)
    ApprovedV1 --> PendingVN: ProposeVersionEdit (live row stays ApprovedV1)
    PendingVN --> ApprovedVN: ApproveVersion (base_version_id == latestApproved.id)
    PendingVN --> StaleConflict: Concurrent version approved first (409 STALE_BASE_VERSION)
    StaleConflict --> MergedVNPlus1: MergeResolveVersionConflict (approves merged snapshot + rejects stale proposal)
    StaleConflict --> RejectedVN: RejectVersion with change_request / rejection comment
```

- **Canonical Snapshot Validation (`VersionSnapshotSchema`)**: Validates and normalizes `versions.snapshot` (`jsonb`) per `versionable_type` before persistence so snapshots never contain unvalidated keys or raw request artifacts.
- **Pessimistic Locking & Stale-Base Detection (`ApproveVersion`)**: Executes inside `DB::transaction`, locking the target entity and its `versions` lineage with `lockForUpdate()`. If `version.base_version_id` no longer matches the target's current latest approved `Version`, `StaleBaseVersionConflictException` (`409 STALE_BASE_VERSION`) prevents silent overwrites. If the target has been soft-deleted, `TargetDeletedConflictException` (`409 TARGET_DELETED`) aborts promotion.
- **Answer Completeness Gate (`EnsureAnswerPublishableService`)**: Blocks direct publication, initial answer approval, or version approval whenever the resulting `Answer` lacks a non-blank `short_answer`, a non-blank `detailed_answer`, or at least one ordered `ResponseMethodologyStep` (`MethodologyType` `1..7`) with an approved translation in the answer's language.
- **Permission-Scoped History Visibility (`FR-015`)**: Public readers viewing `/versions/{type}/{id}` or `/api/v1/versions/{type}/{id}` receive only `approved` lineage metadata (`version_number`, `created_at`, `reviewed_at`, contributor attribution) with raw snapshots and internal moderation comments redacted; submitters and authorized moderators see their full pending/rejected proposals and `VersionComment` feedback.
- **After-Commit Notifications**: `SubmissionQueuedForReviewNotification` and `SubmissionReviewedNotification` implement `ShouldQueue` with `afterCommit()`, ensuring notifications dispatch only after the enclosing `DB::transaction` commits.

---

## 4. Multilingual Discovery, 4-Vector Search & Performance Architecture

- **Strict Active-Language Discovery vs. Direct-Link Fallback (`Q3`)**:
    - Browse (`/questions`, `/api/v1/questions`) and 4-vector search (`/api/v1/search`) return **only** `approved`, non-deleted questions that have an `approved` translation in the active language.
    - Direct detail links (`/questions/{id}`, `/api/v1/questions/{id}`) apply Q3 fallback: when the requested active language has no approved translation, `PublishedQuestionDetailService` serves the default language's approved translation and sets `meta.fallback_applied = true` (rendering `FallbackTranslationBanner` in React) while never leaking pending drafts.
- **Sub-200ms 4-Vector Search (`SearchKnowledgeBaseService`)**:
    - Simultaneously queries Vector 1 (`question_translations.title/body`), Vector 2 (`answer_translations.short_answer/detailed_answer`), Vector 3 (`tag_translations.name`), and Vector 4 (`category_translations.name/description`), returning matched vector badges (`question`, `answer`, `tag`, `category`).
    - Uses native PostgreSQL `GIN` `to_tsvector('simple', ...)` indexes in production (`2026_12_26_000013_add_postgresql_gin_search_indexes.php`) with automatic `LIKE` compatibility on SQLite test runs.
- **Constant `O(1)` Query Ceilings & Deferred Props**:
    - Public browse, detail graphs (`PublishedQuestionDetailService`), moderation queues, and governance pages use explicit column-selected eager loading and cached taxonomy lookups (`Cache::remember` invalidated on language/category/tag mutations), verified by `QueryCountAndSearchLatencyTest`.
    - `PublicQuestionController::show` uses Inertia v3 `Inertia::defer()` for `relatedQuestions`, `comments`, and `revisionSummary` so primary scholarly Q&A content paints immediately while secondary panels stream asynchronously with skeleton placeholders.
