# BAYAN Phase 1 MVP — Normalized 24-Table Database & Index Reference

**Status**: Active (`001-bayan-qa-mvp`)

**Target Engines**: PostgreSQL `16+` (production architecture with native `jsonb` and `GIN` full-text indexes) and SQLite `3.35+` (local development and isolated `:memory:` Pest test runs).

---

## 1. Schema Summary & Core Invariants

Phase 1 MVP defines **24 application tables** (`18` normalized domain tables + `5` Spatie Permission RBAC tables + `1` `notifications` table), alongside standard Laravel runtime tables (`password_reset_tokens`, `sessions`, `passkeys`, `personal_access_tokens`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, and local-only `telescope_*`).

### Key Relational Design Rules

1. **Zero JSON Abuse**: All translatable content resides in dedicated `*_translations` tables enforcing `UNIQUE(entity_id, language_id)`. `jsonb` is confined exclusively to immutable `versions.snapshot` payloads.
2. **Compact Integer-Backed Domain Enums**: High-cardinality status, direction, category-type, comment-type, and methodology columns are stored as `unsignedTinyInteger` (`smallint` in PostgreSQL) and serialized to human-readable lowercase strings at the HTTP Resource boundary via `HasLocalizedEnum::wireValue()`:
    - `TextDirection`: `0 = rtl`, `1 = ltr`
    - `ContentStatus`: `0 = pending`, `1 = approved`, `2 = rejected`
    - `VersionStatus`: `0 = pending`, `1 = approved`, `2 = rejected`
    - `VersionCommentType`: `0 = general`, `1 = change_request`, `2 = rejection`
    - `CategoryType`: `1 = question`, `2 = answer`
    - `MethodologyType`: `1 = descriptive`, `2 = experimental`, `3 = analytical`, `4 = comparative`, `5 = historical`, `6 = inductive`, `7 = deductive`
3. **Audit-Preserving Foreign Keys (`RESTRICT` vs. `CASCADE`)**:
    - All authored, moderated, and versioned foreign keys (`users`, `languages`, `questions`, `answers`, `response_methodology_steps`, `versions`) enforce `ON DELETE RESTRICT` so revision history and reviewer attribution can never cascade-vanish.
    - Content removals on `questions`, `answers`, and `comments` use `SoftDeletes` (`deleted_at`).
    - Account deletion on users with historical contributions uses `DeactivateOrAnonymizeUser` (`is_active = false`, `deleted_at` set, PII scrubbed, Spatie roles/permissions detached).
    - Pure taxonomy join rows (`categorizables`, `question_tags`, `related_questions`, `category_translations`, `tag_translations`, and Spatie pivot tables) use `ON DELETE CASCADE` when an unused taxonomy node or custom role is deleted.

---

## 2. Entity-Relationship Overview

```mermaid
erDiagram
    users ||--o{ questions : "authors / reviews"
    users ||--o{ answers : "authors / reviews"
    users ||--o{ comments : "authors"
    users ||--o{ versions : "submits / reviews"
    users ||--o{ version_comments : "authors"
    users ||--o{ model_has_roles : "assigned"
    users ||--o{ model_has_permissions : "granted"
    roles ||--o{ model_has_roles : "maps"
    roles ||--o{ role_has_permissions : "grants"
    permissions ||--o{ role_has_permissions : "included_in"
    permissions ||--o{ model_has_permissions : "granted_via"

    languages ||--o{ question_translations : "localizes"
    languages ||--o{ answer_translations : "localizes"
    languages ||--o{ response_methodology_step_translations : "localizes"
    languages ||--o{ category_translations : "localizes"
    languages ||--o{ tag_translations : "localizes"

    questions ||--o{ question_translations : "has"
    questions ||--o{ answers : "answered_by"
    questions ||--o{ comments : "discussed_in"
    questions ||--o{ question_tags : "tagged_with"
    questions ||--o{ related_questions : "linked_via"

    answers ||--o{ answer_translations : "has"
    answers ||--o{ response_methodology_steps : "structured_by"
    response_methodology_steps ||--o{ response_methodology_step_translations : "has"

    categories ||--o{ categories : "parent_of"
    categories ||--o{ category_translations : "has"
    categories ||--o{ categorizables : "classifies"
    tags ||--o{ tag_translations : "has"
    tags ||--o{ question_tags : "applied_to"

    versions ||--o{ versions : "base_version_id"
    versions ||--o{ version_comments : "annotated_by"
```

---

## 3. Complete 24-Table Schema Catalog

### Group A — Accounts, Languages & Notifications (3 Tables)

#### 1. `users` (`0001_01_01_000000_create_users_table.php`)

- **Columns**: `id` (`bigint PK`), `name` (`varchar(255)`), `email` (`varchar(255) UNIQUE`), `email_verified_at` (`timestamp null`), `password` (`varchar(255)`), `is_active` (`boolean`, default `true`), `two_factor_secret` (`text null`), `two_factor_recovery_codes` (`text null`), `two_factor_confirmed_at` (`timestamp null`), `remember_token` (`varchar(100) null`), `created_at`, `updated_at`, `deleted_at` (`timestamp null`).
- **Indexes**: `users_email_unique` (`UNIQUE(email)`), `users_is_active_index` (`INDEX(is_active)`).

#### 2. `languages` (`2026_12_26_000004_create_languages_table.php`)

- **Columns**: `id` (`bigint PK`), `code` (`varchar(10) UNIQUE`), `name` (`varchar(100)`), `direction` (`tinyint unsigned`, default `0` [`Rtl`]), `is_active` (`boolean`, default `true`), `is_default` (`boolean`, default `false`), `created_at`, `updated_at`.
- **Indexes & Constraints**:
    - `languages_code_unique`: `UNIQUE(code)`
    - `languages_is_active_is_default_index`: `INDEX(is_active, is_default)`
    - `languages_single_default_unique`: Partial unique index `ON languages (is_default) WHERE is_default = true` (PostgreSQL) / `WHERE is_default = 1` (SQLite), guaranteeing at most one default language at the database level.

#### 3. `notifications` (`2026_12_26_000003_create_notifications_table.php`)

- **Columns**: `id` (`uuid PK`), `type` (`varchar(255)`), `notifiable_type` (`varchar(255)`), `notifiable_id` (`bigint unsigned`), `data` (`text`), `read_at` (`timestamp null`), `created_at`, `updated_at`.
- **Indexes**: `notifications_notifiable_type_notifiable_id_index` (`INDEX(notifiable_type, notifiable_id)`). Stores database notifications dispatched by `SubmissionQueuedForReviewNotification` and `SubmissionReviewedNotification`.

---

### Group B — Questions, Dual-Tier Answers, Methodology Steps & Comments (7 Tables)

#### 4. `questions` (`2026_12_26_000007_create_questions_tables.php`)

- **Columns**: `id` (`bigint PK`), `user_id` (`FK -> users.id RESTRICT`), `status` (`tinyint unsigned`, default `0` [`Pending`]), `reviewed_by` (`FK -> users.id RESTRICT null`), `reviewed_at` (`timestamp null`), `created_at`, `updated_at`, `deleted_at` (`timestamp null`).
- **Indexes**: `INDEX(status, deleted_at, created_at)`, `INDEX(user_id, status)`.

#### 5. `question_translations` (`2026_12_26_000007_create_questions_tables.php`)

- **Columns**: `id` (`bigint PK`), `question_id` (`FK -> questions.id RESTRICT`), `language_id` (`FK -> languages.id RESTRICT`), `title` (`varchar(255)`), `body` (`text`), `status` (`tinyint unsigned`, default `0` [`Pending`]), `translated_by` (`FK -> users.id RESTRICT`), `reviewed_by` (`FK -> users.id RESTRICT null`), `reviewed_at` (`timestamp null`), `created_at`, `updated_at`.
- **Indexes**: `UNIQUE(question_id, language_id)`, `INDEX(language_id, status, question_id)`, plus PostgreSQL `GIN` index `question_translations_search_gin_idx` (Vector 1).

#### 6. `answers` (`2026_12_26_000008_create_answers_tables.php`)

- **Columns**: `id` (`bigint PK`), `question_id` (`FK -> questions.id RESTRICT`), `user_id` (`FK -> users.id RESTRICT`), `status` (`tinyint unsigned`, default `0` [`Pending`]), `reviewed_by` (`FK -> users.id RESTRICT null`), `reviewed_at` (`timestamp null`), `created_at`, `updated_at`, `deleted_at` (`timestamp null`).
- **Indexes**: `INDEX(question_id, status, deleted_at)`, `INDEX(user_id, status)`.

#### 7. `answer_translations` (`2026_12_26_000008_create_answers_tables.php`)

- **Columns**: `id` (`bigint PK`), `answer_id` (`FK -> answers.id RESTRICT`), `language_id` (`FK -> languages.id RESTRICT`), `short_answer` (`text`), `detailed_answer` (`text`), `status` (`tinyint unsigned`, default `0` [`Pending`]), `translated_by` (`FK -> users.id RESTRICT`), `reviewed_by` (`FK -> users.id RESTRICT null`), `reviewed_at` (`timestamp null`), `created_at`, `updated_at`.
- **Indexes**: `UNIQUE(answer_id, language_id)`, `INDEX(language_id, status, answer_id)`, plus PostgreSQL `GIN` index `answer_translations_search_gin_idx` (Vector 2).

#### 8. `response_methodology_steps` (`2026_12_26_000009_create_response_methodology_steps_tables.php`)

- **Columns**: `id` (`bigint PK`), `answer_id` (`FK -> answers.id RESTRICT`), `methodology_type` (`tinyint unsigned` [`1..7`]), `step_order` (`smallint unsigned`), `created_at`, `updated_at`.
- **Indexes**: `UNIQUE(answer_id, step_order)`, `INDEX(answer_id, methodology_type)`.

#### 9. `response_methodology_step_translations` (`2026_12_26_000009_create_response_methodology_steps_tables.php`)

- **Columns**: `id` (`bigint PK`), `step_id` (`FK -> response_methodology_steps.id RESTRICT`), `language_id` (`FK -> languages.id RESTRICT`), `name` (`varchar(255)`), `description` (`text`), `status` (`tinyint unsigned`, default `0` [`Pending`]), `translated_by` (`FK -> users.id RESTRICT`), `reviewed_by` (`FK -> users.id RESTRICT null`), `reviewed_at` (`timestamp null`), `created_at`, `updated_at`.
- **Indexes**: `resp_method_step_trans_step_lang_unique` (`UNIQUE(step_id, language_id)`), `resp_method_step_trans_lang_status_index` (`INDEX(language_id, status)`).

#### 10. `comments` (`2026_12_26_000010_create_comments_table.php`)

- **Columns**: `id` (`bigint PK`), `question_id` (`FK -> questions.id RESTRICT`), `user_id` (`FK -> users.id RESTRICT`), `body` (`text`), `created_at`, `updated_at`, `deleted_at` (`timestamp null`).
- **Indexes**: `INDEX(question_id, deleted_at, created_at)`, `INDEX(user_id)`.

---

### Group C — Taxonomy & Canonical Related Links (7 Tables)

#### 11. `categories` (`2026_12_26_000005_create_categories_tables.php`)

- **Columns**: `id` (`bigint PK`), `parent_id` (`FK -> categories.id RESTRICT null`), `type` (`tinyint unsigned` [`1 = Question`, `2 = Answer`]), `slug` (`varchar(160) UNIQUE`), `created_at`, `updated_at`.
- **Indexes**: `UNIQUE(slug)`, `INDEX(type, parent_id)`. Ancestor cycle freedom and parent-type parity are enforced by `NoCategoryParentCycle`.

#### 12. `category_translations` (`2026_12_26_000005_create_categories_tables.php`)

- **Columns**: `id` (`bigint PK`), `category_id` (`FK -> categories.id CASCADE`), `language_id` (`FK -> languages.id RESTRICT`), `name` (`varchar(160)`), `description` (`text null`), `status` (`tinyint unsigned`, default `1` [`Approved`]), `translated_by` (`FK -> users.id RESTRICT`), `reviewed_by` (`FK -> users.id RESTRICT null`), `reviewed_at` (`timestamp null`), `created_at`, `updated_at`.
- **Indexes**: `UNIQUE(category_id, language_id)`, `INDEX(language_id, status)`, plus PostgreSQL `GIN` index `category_translations_search_gin_idx` (Vector 4).

#### 13. `tags` (`2026_12_26_000006_create_tags_tables.php`)

- **Columns**: `id` (`bigint PK`), `slug` (`varchar(160) UNIQUE`), `created_at`, `updated_at`.
- **Indexes**: `UNIQUE(slug)`.

#### 14. `tag_translations` (`2026_12_26_000006_create_tags_tables.php`)

- **Columns**: `id` (`bigint PK`), `tag_id` (`FK -> tags.id CASCADE`), `language_id` (`FK -> languages.id RESTRICT`), `name` (`varchar(120)`), `status` (`tinyint unsigned`, default `1` [`Approved`]), `translated_by` (`FK -> users.id RESTRICT`), `reviewed_by` (`FK -> users.id RESTRICT null`), `reviewed_at` (`timestamp null`), `created_at`, `updated_at`.
- **Indexes**: `UNIQUE(tag_id, language_id)`, `INDEX(language_id, status, name)`, plus PostgreSQL `GIN` index `tag_translations_search_gin_idx` (Vector 3).

#### 15. `categorizables` (`2026_12_26_000011_create_taxonomy_and_related_pivots_tables.php`)

- **Columns**: `category_id` (`FK -> categories.id CASCADE`), `categorizable_type` (`varchar(255)` [`question` or `answer`]), `categorizable_id` (`bigint unsigned`), `created_at`, `updated_at`.
- **Indexes**: `categorizables_unique` (`UNIQUE(category_id, categorizable_type, categorizable_id)`), `INDEX(categorizable_type, categorizable_id)`.

#### 16. `question_tags` (`2026_12_26_000011_create_taxonomy_and_related_pivots_tables.php`)

- **Columns**: `question_id` (`FK -> questions.id CASCADE`), `tag_id` (`FK -> tags.id CASCADE`), `created_at`, `updated_at`.
- **Indexes**: Composite `PRIMARY KEY (question_id, tag_id)`, reverse `INDEX(tag_id, question_id)`.

#### 17. `related_questions` (`2026_12_26_000011_create_taxonomy_and_related_pivots_tables.php`)

- **Columns**: `question_id` (`FK -> questions.id CASCADE`), `related_question_id` (`FK -> questions.id CASCADE`), `created_at`, `updated_at`.
- **Indexes & Constraints**:
    - Composite `PRIMARY KEY (question_id, related_question_id)`
    - Reverse `INDEX(related_question_id, question_id)`
    - `related_questions_ordered_pair_check`: `CHECK (question_id < related_question_id)` enforced natively in both PostgreSQL/MySQL and SQLite, guaranteeing canonical bidirectional pair storage with zero self-links or reversed duplicates.

---

### Group D — Immutable Polymorphic Versioning Ledger (2 Tables)

#### 18. `versions` (`2026_12_26_000012_create_versions_tables.php`)

- **Columns**: `id` (`bigint PK`), `versionable_type` (`varchar(64)` — 9 morph aliases), `versionable_id` (`bigint unsigned`), `version_number` (`int unsigned`), `base_version_id` (`FK -> versions.id RESTRICT null`), `snapshot` (`jsonb`), `status` (`tinyint unsigned`, default `0` [`Pending`]), `submitted_by` (`FK -> users.id RESTRICT`), `reviewed_by` (`FK -> users.id RESTRICT null`), `reviewed_at` (`timestamp null`), `created_at` (`timestamp CURRENT_TIMESTAMP`).
- **Indexes**:
    - `versions_versionable_number_unique`: `UNIQUE(versionable_type, versionable_id, version_number)`
    - `versions_versionable_status_index`: `INDEX(versionable_type, versionable_id, status)`
    - `versions_status_created_at_index`: `INDEX(status, created_at)`
    - `versions_submitted_by_status_index`: `INDEX(submitted_by, status)`
    - `versions_base_version_id_index`: `INDEX(base_version_id)`

#### 19. `version_comments` (`2026_12_26_000012_create_versions_tables.php`)

- **Columns**: `id` (`bigint PK`), `version_id` (`FK -> versions.id RESTRICT`), `user_id` (`FK -> users.id RESTRICT`), `comment_type` (`tinyint unsigned`, default `0` [`General`]), `body` (`text`), `created_at`, `updated_at`.
- **Indexes**: `version_comments_version_type_created_index` (`INDEX(version_id, comment_type, created_at)`).

---

### Group E — Spatie Permission RBAC Tables (5 Tables)

Migrated via `2026_12_26_000001_create_permission_tables.php` (`guard_name = 'web'`, morph alias `'user'`):

| #   | Table                   | Primary Key & Unique Constraints                    | Foreign Keys & Indexes                                                    |
| :-- | :---------------------- | :-------------------------------------------------- | :------------------------------------------------------------------------ |
| 20  | `permissions`           | `id` PK · `UNIQUE(name, guard_name)`                | Stores the 19 code-defined `PermissionName` rows.                         |
| 21  | `roles`                 | `id` PK · `UNIQUE(name, guard_name)`                | Stores the 5 protected `RoleName` system roles + custom roles.            |
| 22  | `role_has_permissions`  | `PRIMARY KEY (permission_id, role_id)`              | `permission_id -> permissions.id CASCADE`, `role_id -> roles.id CASCADE`. |
| 23  | `model_has_roles`       | `PRIMARY KEY (role_id, model_id, model_type)`       | `role_id -> roles.id CASCADE`, `INDEX(model_id, model_type)`.             |
| 24  | `model_has_permissions` | `PRIMARY KEY (permission_id, model_id, model_type)` | `permission_id -> permissions.id CASCADE`, `INDEX(model_id, model_type)`. |

---

## 4. PostgreSQL Full-Text `GIN` Search Indexes (`< 200ms` 4-Vector Search)

`2026_12_26_000013_add_postgresql_gin_search_indexes.php` conditionally creates four functional `GIN` indexes when running on PostgreSQL (`pgsql`), using the `'simple'` dictionary so Arabic, English, and additional active languages tokenize without language-specific stemming distortion:

| Search Vector             | Index Name                             | Target Table & Expression                                                        |
| :------------------------ | :------------------------------------- | :------------------------------------------------------------------------------- |
| **Vector 1 — Questions**  | `question_translations_search_gin_idx` | `question_translations USING GIN (to_tsvector('simple', coalesce(title, '')      |     | ' ' |     | coalesce(body, '')))`            |
| **Vector 2 — Answers**    | `answer_translations_search_gin_idx`   | `answer_translations USING GIN (to_tsvector('simple', coalesce(short_answer, '') |     | ' ' |     | coalesce(detailed_answer, '')))` |
| **Vector 3 — Tags**       | `tag_translations_search_gin_idx`      | `tag_translations USING GIN (to_tsvector('simple', coalesce(name, '')))`         |
| **Vector 4 — Categories** | `category_translations_search_gin_idx` | `category_translations USING GIN (to_tsvector('simple', coalesce(name, '')       |     | ' ' |     | coalesce(description, '')))`     |
