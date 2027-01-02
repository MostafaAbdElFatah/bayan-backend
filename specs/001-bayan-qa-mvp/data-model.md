# Data Model: BAYAN Phase 1 MVP (`001-bayan-qa-mvp`)

**Date**: 2026-12-26 | **Source Baseline**: [Diagram/Database-ER-Diagram-V2.mmd](../../Diagram/Database-ER-Diagram-V2.mmd) + [spec.md](./spec.md) (`Session 2026-12-26` Clarifications)

---

## 1. Domain Enums (`app/Enums/` — Backed `TitleCase` PHP Enums)

All fixed domain value sets use backed `TitleCase` PHP 8.3+ Enums per Constitution Principle II:

| Enum Class           | Backing Type | Cases & Values                                                                                                                                                                                                                                                                                                                                                                                                                      | Usage                                                         |
| :------------------- | :----------- | :---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | :------------------------------------------------------------ |
| `RoleName`           | `string`     | `SuperAdmin = 'super-admin'`, `Admin = 'admin'`, `Reviewer = 'reviewer'`, `Translator = 'translator'`, `User = 'user'`                                                                                                                                                                                                                                                                                                              | Protected baseline `roles.name` values (`FR-021`)             |
| `PermissionName`     | `string`     | 19 granular cases (`questions.submit`, `questions.publish`, `questions.moderate`, `comments.create`, `comments.moderate`, `answers.submit`, `answers.publish`, `answers.moderate`, `versions.propose`, `versions.review.content`, `versions.review.translations`, `translations.submit`, `translations.review`, `languages.manage`, `categories.manage`, `tags.manage`, `related-questions.manage`, `users.manage`, `roles.manage`) | Canonical `permissions.name` catalog (`FR-021`)               |
| `TextDirection`      | `string`     | `Rtl = 'rtl'`, `Ltr = 'ltr'`                                                                                                                                                                                                                                                                                                                                                                                                        | `languages.direction`                                         |
| `ContentStatus`      | `string`     | `Pending = 'pending'`, `Approved = 'approved'`, `Rejected = 'rejected'`                                                                                                                                                                                                                                                                                                                                                             | `questions.status`, `answers.status`, `*_translations.status` |
| `VersionStatus`      | `string`     | `Pending = 'pending'`, `Approved = 'approved'`, `Rejected = 'rejected'`                                                                                                                                                                                                                                                                                                                                                             | `versions.status`                                             |
| `VersionCommentType` | `string`     | `General = 'general'`, `ChangeRequest = 'change_request'`, `Rejection = 'rejection'`                                                                                                                                                                                                                                                                                                                                                | `version_comments.comment_type`                               |
| `CategoryType`       | `int`        | `Question = 1`, `Answer = 2`                                                                                                                                                                                                                                                                                                                                                                                                        | `categories.type`                                             |
| `MethodologyType`    | `int`        | `Descriptive = 1`, `Experimental = 2`, `Analytical = 3`, `Comparative = 4`, `Historical = 5`, `Inductive = 6`, `Deductive = 7`                                                                                                                                                                                                                                                                                                      | `response_methodology_steps.methodology_type`                 |

**Polymorphic Morph Map Keys (`Relation::enforceMorphMap`)**:

- `Authenticatable / RBAC`: `'user' => User::class` (used by `model_has_roles` & `model_has_permissions`)
- `Categorizable`: `'question' => Question::class`, `'answer' => Answer::class`
- `Versionable`: `'question' => Question::class`, `'answer' => Answer::class`, `'comment' => Comment::class`, `'methodology_step' => ResponseMethodologyStep::class`, `'question_translation' => QuestionTranslation::class`, `'answer_translation' => AnswerTranslation::class`, `'category_translation' => CategoryTranslation::class`, `'tag_translation' => TagTranslation::class`, `'methodology_step_translation' => ResponseMethodologyStepTranslation::class`

---

## 2. Normalized Relational Schema (18 Domain Entities + 5 Spatie Permission RBAC Tables + Framework `notifications`)

> **Foreign Key Integrity Rule**: Core authored and audited tables (`users`, `languages`, `questions`, `answers`, `response_methodology_steps`, `versions`) use `RESTRICT` on delete so historical revision lineage can never cascade-vanish. Content removals on `questions`, `answers`, and `comments` use `SoftDeletes` (`deleted_at`), while user account removal uses anonymization/deactivation (`is_active = false`, `anonymized_at`). Pure taxonomy join tables (`question_tags`, `categorizables`, `related_questions`, `category_translations`, `tag_translations`) cascade only when an Admin deletes an unused taxonomy node.

### 2.1 `users` (Extended via Additive Migration — Roles Managed via Spatie Permission)

Preserves existing starter-kit authentication, 2FA, and Passkey columns while adding non-destructive account lifecycle columns (omitting any redundant `users.role` column in favor of Section 2.19 Spatie Permission tables):

| Column                            | Type              | Null | Default | Constraints & Notes                                               |
| :-------------------------------- | :---------------- | :--- | :------ | :---------------------------------------------------------------- |
| `id`                              | `bigint unsigned` | No   | Auto    | PK                                                                |
| `name`                            | `varchar(255)`    | No   | —       | Scrubbed on anonymization                                         |
| `email`                           | `varchar(255)`    | No   | —       | `UNIQUE`; scrubbed to unique placeholder on anonymization         |
| `email_verified_at`               | `timestamp`       | Yes  | `null`  | Existing                                                          |
| `password`                        | `varchar(255)`    | No   | —       | Hashed                                                            |
| `is_active`                       | `boolean`         | No   | `true`  | Indexed; deactivated users cannot authenticate (`FR-020`)         |
| `anonymized_at`                   | `timestamp`       | Yes  | `null`  | Set when account with historical records is anonymized (`FR-020`) |
| `two_factor_*` / `remember_token` | Existing          | Yes  | `null`  | Cleared on anonymization                                          |
| `created_at` / `updated_at`       | `timestamp`       | Yes  | —       | Standard timestamps                                               |

### 2.2 `languages`

| Column                      | Type              | Null | Default | Constraints & Notes                                        |
| :-------------------------- | :---------------- | :--- | :------ | :--------------------------------------------------------- |
| `id`                        | `bigint unsigned` | No   | Auto    | PK                                                         |
| `code`                      | `varchar(10)`     | No   | —       | `UNIQUE` (e.g., `'ar'`, `'en'`)                            |
| `name`                      | `varchar(100)`    | No   | —       | Display name (e.g., `'العربية'`, `'English'`)              |
| `direction`                 | `varchar(3)`      | No   | `'rtl'` | `TextDirection` (`rtl`, `ltr`)                             |
| `is_active`                 | `boolean`         | No   | `true`  | Indexed                                                    |
| `is_default`                | `boolean`         | No   | `false` | Exactly one active language `is_default = true` (`FR-001`) |
| `created_at` / `updated_at` | `timestamp`       | Yes  | —       | —                                                          |

- **Indexes & Constraints**: `UNIQUE(code)`, `INDEX(is_active, is_default)`, partial unique index `WHERE is_default = true` (plus transactional Action guard preventing deactivation/deletion of the current default language).

### 2.3 `questions`

| Column                      | Type              | Null | Default     | Constraints & Notes                                                                               |
| :-------------------------- | :---------------- | :--- | :---------- | :------------------------------------------------------------------------------------------------ |
| `id`                        | `bigint unsigned` | No   | Auto        | PK                                                                                                |
| `user_id`                   | `bigint unsigned` | No   | —           | FK → `users.id` (`RESTRICT`)                                                                      |
| `status`                    | `varchar(20)`     | No   | `'pending'` | `ContentStatus` (`pending` for User submissions per Q1; `approved` when Admin publishes/approves) |
| `reviewed_by`               | `bigint unsigned` | Yes  | `null`      | FK → `users.id` (`RESTRICT`)                                                                      |
| `reviewed_at`               | `timestamp`       | Yes  | `null`      | Set upon Admin decision                                                                           |
| `created_at` / `updated_at` | `timestamp`       | Yes  | —           | —                                                                                                 |
| `deleted_at`                | `timestamp`       | Yes  | `null`      | Soft delete (`FR-020`; blocked for `User` once any `Answer` exists)                               |

- **Indexes**: `INDEX(status, deleted_at, created_at)`, `INDEX(user_id, status)`.

### 2.4 `question_translations`

| Column                      | Type              | Null | Default     | Constraints & Notes              |
| :-------------------------- | :---------------- | :--- | :---------- | :------------------------------- |
| `id`                        | `bigint unsigned` | No   | Auto        | PK                               |
| `question_id`               | `bigint unsigned` | No   | —           | FK → `questions.id` (`RESTRICT`) |
| `language_id`               | `bigint unsigned` | No   | —           | FK → `languages.id` (`RESTRICT`) |
| `title`                     | `varchar(255)`    | No   | —           | Question title in target locale  |
| `body`                      | `text`            | No   | —           | Full question/doubt context      |
| `status`                    | `varchar(20)`     | No   | `'pending'` | `ContentStatus`                  |
| `translated_by`             | `bigint unsigned` | No   | —           | FK → `users.id` (`RESTRICT`)     |
| `reviewed_by`               | `bigint unsigned` | Yes  | `null`      | FK → `users.id` (`RESTRICT`)     |
| `reviewed_at`               | `timestamp`       | Yes  | `null`      | —                                |
| `created_at` / `updated_at` | `timestamp`       | Yes  | —           | —                                |

- **Indexes & Constraints**: `UNIQUE(question_id, language_id)`, `INDEX(language_id, status, question_id)`, plus PostgreSQL `GIN` full-text index on `(title, body)` for `< 200ms` Vector 1 search.

### 2.5 `answers`

| Column                      | Type              | Null | Default     | Constraints & Notes                                                                    |
| :-------------------------- | :---------------- | :--- | :---------- | :------------------------------------------------------------------------------------- |
| `id`                        | `bigint unsigned` | No   | Auto        | PK                                                                                     |
| `question_id`               | `bigint unsigned` | No   | —           | FK → `questions.id` (`RESTRICT`)                                                       |
| `user_id`                   | `bigint unsigned` | No   | —           | FK → `users.id` (`RESTRICT`) — contributor or Admin author                             |
| `status`                    | `varchar(20)`     | No   | `'pending'` | `ContentStatus` (cannot transition to `approved` without passing Q5 completeness gate) |
| `reviewed_by`               | `bigint unsigned` | Yes  | `null`      | FK → `users.id` (`RESTRICT`)                                                           |
| `reviewed_at`               | `timestamp`       | Yes  | `null`      | —                                                                                      |
| `created_at` / `updated_at` | `timestamp`       | Yes  | —           | —                                                                                      |
| `deleted_at`                | `timestamp`       | Yes  | `null`      | Soft delete (`FR-020`)                                                                 |

- **Indexes**: `INDEX(question_id, status, deleted_at)`, `INDEX(user_id, status)`.

### 2.6 `answer_translations`

| Column                      | Type              | Null | Default     | Constraints & Notes                                                  |
| :-------------------------- | :---------------- | :--- | :---------- | :------------------------------------------------------------------- |
| `id`                        | `bigint unsigned` | No   | Auto        | PK                                                                   |
| `answer_id`                 | `bigint unsigned` | No   | —           | FK → `answers.id` (`RESTRICT`)                                       |
| `language_id`               | `bigint unsigned` | No   | —           | FK → `languages.id` (`RESTRICT`)                                     |
| `short_answer`              | `text`            | No   | —           | Executive summary tier (required non-empty for publication)          |
| `detailed_answer`           | `text`            | No   | —           | Full cited scholarly proof tier (required non-empty for publication) |
| `status`                    | `varchar(20)`     | No   | `'pending'` | `ContentStatus`                                                      |
| `translated_by`             | `bigint unsigned` | No   | —           | FK → `users.id` (`RESTRICT`)                                         |
| `reviewed_by`               | `bigint unsigned` | Yes  | `null`      | FK → `users.id` (`RESTRICT`)                                         |
| `reviewed_at`               | `timestamp`       | Yes  | `null`      | —                                                                    |
| `created_at` / `updated_at` | `timestamp`       | Yes  | —           | —                                                                    |

- **Indexes & Constraints**: `UNIQUE(answer_id, language_id)`, `INDEX(language_id, status, answer_id)`, plus PostgreSQL `GIN` full-text index on `(short_answer, detailed_answer)` for `< 200ms` Vector 2 search.

### 2.7 `response_methodology_steps`

| Column                      | Type                | Null | Default | Constraints & Notes                |
| :-------------------------- | :------------------ | :--- | :------ | :--------------------------------- |
| `id`                        | `bigint unsigned`   | No   | Auto    | PK                                 |
| `answer_id`                 | `bigint unsigned`   | No   | —       | FK → `answers.id` (`RESTRICT`)     |
| `methodology_type`          | `tinyint unsigned`  | No   | —       | `MethodologyType` (`1..7`)         |
| `step_order`                | `smallint unsigned` | No   | —       | Positive sequential order (`>= 1`) |
| `created_at` / `updated_at` | `timestamp`         | Yes  | —       | —                                  |

- **Indexes & Constraints**: `UNIQUE(answer_id, step_order)`, `INDEX(answer_id, methodology_type)`.

### 2.8 `response_methodology_step_translations`

| Column                      | Type              | Null | Default     | Constraints & Notes                               |
| :-------------------------- | :---------------- | :--- | :---------- | :------------------------------------------------ |
| `id`                        | `bigint unsigned` | No   | Auto        | PK                                                |
| `step_id`                   | `bigint unsigned` | No   | —           | FK → `response_methodology_steps.id` (`RESTRICT`) |
| `language_id`               | `bigint unsigned` | No   | —           | FK → `languages.id` (`RESTRICT`)                  |
| `name`                      | `varchar(255)`    | No   | —           | Localized step heading                            |
| `description`               | `text`            | No   | —           | Localized step argument & evidence                |
| `status`                    | `varchar(20)`     | No   | `'pending'` | `ContentStatus`                                   |
| `translated_by`             | `bigint unsigned` | No   | —           | FK → `users.id` (`RESTRICT`)                      |
| `reviewed_by`               | `bigint unsigned` | Yes  | `null`      | FK → `users.id` (`RESTRICT`)                      |
| `reviewed_at`               | `timestamp`       | Yes  | `null`      | —                                                 |
| `created_at` / `updated_at` | `timestamp`       | Yes  | —           | —                                                 |

- **Indexes & Constraints**: `UNIQUE(step_id, language_id)` (named `resp_method_step_trans_step_lang_unique`), `INDEX(language_id, status)`.

### 2.9 `comments`

| Column                      | Type              | Null | Default | Constraints & Notes                                               |
| :-------------------------- | :---------------- | :--- | :------ | :---------------------------------------------------------------- |
| `id`                        | `bigint unsigned` | No   | Auto    | PK                                                                |
| `question_id`               | `bigint unsigned` | No   | —       | FK → `questions.id` (`RESTRICT`)                                  |
| `user_id`                   | `bigint unsigned` | No   | —       | FK → `users.id` (`RESTRICT`)                                      |
| `language_code`             | `varchar(10)`     | No   | —       | FK → `languages.code` (`RESTRICT` on delete, `CASCADE` on update) |
| `body`                      | `text`            | No   | —       | Comment content                                                   |
| `created_at` / `updated_at` | `timestamp`       | Yes  | —       | —                                                                 |
| `deleted_at`                | `timestamp`       | Yes  | `null`  | Soft delete (`FR-020`)                                            |

- **Indexes**: `INDEX(question_id, deleted_at, created_at)`, `INDEX(user_id)`.

### 2.10 `categories`

| Column                      | Type               | Null | Default | Constraints & Notes                                          |
| :-------------------------- | :----------------- | :--- | :------ | :----------------------------------------------------------- |
| `id`                        | `bigint unsigned`  | No   | Auto    | PK                                                           |
| `parent_id`                 | `bigint unsigned`  | Yes  | `null`  | Self-FK → `categories.id` (`RESTRICT`); cycle-free validated |
| `type`                      | `tinyint unsigned` | No   | —       | `CategoryType` (`1 = Question`, `2 = Answer`)                |
| `slug`                      | `varchar(160)`     | No   | —       | `UNIQUE` URL-safe identifier                                 |
| `created_at` / `updated_at` | `timestamp`        | Yes  | —       | —                                                            |

- **Indexes & Constraints**: `UNIQUE(slug)`, `INDEX(type, parent_id)`.

### 2.11 `category_translations`

| Column                      | Type              | Null | Default      | Constraints & Notes              |
| :-------------------------- | :---------------- | :--- | :----------- | :------------------------------- |
| `id`                        | `bigint unsigned` | No   | Auto         | PK                               |
| `category_id`               | `bigint unsigned` | No   | —            | FK → `categories.id` (`CASCADE`) |
| `language_id`               | `bigint unsigned` | No   | —            | FK → `languages.id` (`RESTRICT`) |
| `name`                      | `varchar(160)`    | No   | —            | Localized category label         |
| `description`               | `text`            | Yes  | `null`       | Optional localized overview      |
| `status`                    | `varchar(20)`     | No   | `'approved'` | `ContentStatus`                  |
| `translated_by`             | `bigint unsigned` | No   | —            | FK → `users.id` (`RESTRICT`)     |
| `reviewed_by`               | `bigint unsigned` | Yes  | `null`       | FK → `users.id` (`RESTRICT`)     |
| `reviewed_at`               | `timestamp`       | Yes  | `null`       | —                                |
| `created_at` / `updated_at` | `timestamp`       | Yes  | —            | —                                |

- **Indexes & Constraints**: `UNIQUE(category_id, language_id)`, `INDEX(language_id, status)`, plus PostgreSQL `GIN` full-text index on `(name, coalesce(description, ''))` for Vector 4 search.

### 2.12 `tags`

| Column                      | Type              | Null | Default | Constraints & Notes          |
| :-------------------------- | :---------------- | :--- | :------ | :--------------------------- |
| `id`                        | `bigint unsigned` | No   | Auto    | PK                           |
| `slug`                      | `varchar(160)`    | No   | —       | `UNIQUE` URL-safe identifier |
| `created_at` / `updated_at` | `timestamp`       | Yes  | —       | —                            |

### 2.13 `tag_translations`

| Column                      | Type              | Null | Default      | Constraints & Notes              |
| :-------------------------- | :---------------- | :--- | :----------- | :------------------------------- |
| `id`                        | `bigint unsigned` | No   | Auto         | PK                               |
| `tag_id`                    | `bigint unsigned` | No   | —            | FK → `tags.id` (`CASCADE`)       |
| `language_id`               | `bigint unsigned` | No   | —            | FK → `languages.id` (`RESTRICT`) |
| `name`                      | `varchar(120)`    | No   | —            | Localized tag label              |
| `status`                    | `varchar(20)`     | No   | `'approved'` | `ContentStatus`                  |
| `translated_by`             | `bigint unsigned` | No   | —            | FK → `users.id` (`RESTRICT`)     |
| `reviewed_by`               | `bigint unsigned` | Yes  | `null`       | FK → `users.id` (`RESTRICT`)     |
| `reviewed_at`               | `timestamp`       | Yes  | `null`       | —                                |
| `created_at` / `updated_at` | `timestamp`       | Yes  | —            | —                                |

- **Indexes & Constraints**: `UNIQUE(tag_id, language_id)`, `INDEX(language_id, status, name)`, plus PostgreSQL `GIN` full-text index on `(name)` for Vector 3 search.

### 2.14 `categorizables`

| Column                      | Type              | Null | Default | Constraints & Notes                                                             |
| :-------------------------- | :---------------- | :--- | :------ | :------------------------------------------------------------------------------ |
| `category_id`               | `bigint unsigned` | No   | —       | FK → `categories.id` (`CASCADE`)                                                |
| `categorizable_type`        | `varchar(255)`    | No   | —       | Morph alias (`'question'` or `'answer'`), indexed via `morphs('categorizable')` |
| `categorizable_id`          | `bigint unsigned` | No   | —       | Target entity ID, indexed via `morphs('categorizable')`                         |
| `created_at` / `updated_at` | `timestamp`       | Yes  | —       | —                                                                               |

- **Constraints & Indexes**: `UNIQUE(category_id, categorizable_type, categorizable_id)` (`categorizables_unique`), `INDEX(categorizable_type, categorizable_id)`. Domain rule enforces `category.type` matches `categorizable_type`.

### 2.15 `question_tags`

| Column                      | Type              | Null | Default | Constraints & Notes             |
| :-------------------------- | :---------------- | :--- | :------ | :------------------------------ |
| `question_id`               | `bigint unsigned` | No   | —       | FK → `questions.id` (`CASCADE`) |
| `tag_id`                    | `bigint unsigned` | No   | —       | FK → `tags.id` (`CASCADE`)      |
| `created_at` / `updated_at` | `timestamp`       | Yes  | —       | —                               |

- **Constraints & Indexes**: Composite PK `(question_id, tag_id)`, reverse `INDEX(tag_id, question_id)`.

### 2.16 `related_questions`

| Column                      | Type              | Null | Default | Constraints & Notes                                                |
| :-------------------------- | :---------------- | :--- | :------ | :----------------------------------------------------------------- |
| `question_id`               | `bigint unsigned` | No   | —       | FK → `questions.id` (`CASCADE`); canonical lower ID (`min(a, b)`)  |
| `related_question_id`       | `bigint unsigned` | No   | —       | FK → `questions.id` (`CASCADE`); canonical higher ID (`max(a, b)`) |
| `created_at` / `updated_at` | `timestamp`       | Yes  | —       | —                                                                  |

- **Constraints & Indexes**: Composite PK `(question_id, related_question_id)`, reverse `INDEX(related_question_id, question_id)`, plus SQL `CHECK (question_id < related_question_id)` (enforces both zero self-links and zero reversed duplicate pairs at the database level in both PostgreSQL and SQLite).

### 2.17 `versions` (Immutable Polymorphic Snapshot Ledger)

| Column             | Type              | Null | Default             | Constraints & Notes                                                                         |
| :----------------- | :---------------- | :--- | :------------------ | :------------------------------------------------------------------------------------------ |
| `id`               | `bigint unsigned` | No   | Auto                | PK                                                                                          |
| `versionable_type` | `varchar(64)`     | No   | —                   | Morph alias (9 supported versionable entities)                                              |
| `versionable_id`   | `bigint unsigned` | No   | —                   | Target entity ID                                                                            |
| `version_number`   | `int unsigned`    | No   | —                   | Sequential per `(versionable_type, versionable_id)` (`1, 2, 3...`)                          |
| `base_version_id`  | `bigint unsigned` | Yes  | `null`              | Self-FK → `versions.id` (`RESTRICT`); `null` only for initial creation `version_number = 1` |
| `snapshot`         | `jsonb`           | No   | —                   | Structured field map of the proposed/approved state (`$table->jsonb('snapshot')`)           |
| `status`           | `varchar(20)`     | No   | `'pending'`         | `VersionStatus` (`pending`, `approved`, `rejected`)                                         |
| `submitted_by`     | `bigint unsigned` | No   | —                   | FK → `users.id` (`RESTRICT`)                                                                |
| `reviewed_by`      | `bigint unsigned` | Yes  | `null`              | FK → `users.id` (`RESTRICT`)                                                                |
| `reviewed_at`      | `timestamp`       | Yes  | `null`              | —                                                                                           |
| `created_at`       | `timestamp`       | No   | `CURRENT_TIMESTAMP` | Immutable creation timestamp                                                                |

- **Constraints & Indexes**:
    - `UNIQUE(versionable_type, versionable_id, version_number)`
    - `INDEX(versionable_type, versionable_id, status)`
    - `INDEX(status, created_at)` (moderation queue sorting/filtering)
    - `INDEX(submitted_by, status)` (contributor submissions view)

### 2.18 `version_comments`

| Column                      | Type              | Null | Default     | Constraints & Notes                                                    |
| :-------------------------- | :---------------- | :--- | :---------- | :--------------------------------------------------------------------- |
| `id`                        | `bigint unsigned` | No   | Auto        | PK                                                                     |
| `version_id`                | `bigint unsigned` | No   | —           | FK → `versions.id` (`RESTRICT`)                                        |
| `user_id`                   | `bigint unsigned` | No   | —           | FK → `users.id` (`RESTRICT`)                                           |
| `comment_type`              | `varchar(30)`     | No   | `'general'` | `VersionCommentType` (`general`, `change_request`, `rejection`)        |
| `body`                      | `text`            | No   | —           | Mandatory non-empty feedback on rejection or change request (`FR-014`) |
| `created_at` / `updated_at` | `timestamp`       | Yes  | —           | —                                                                      |

- **Indexes**: `INDEX(version_id, comment_type, created_at)`.

### 2.19 Spatie Permission RBAC Tables (`roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`)

Published and migrated via `spatie/laravel-permission` (`guard_name = 'web'`):

| Table                   | Primary & Foreign Keys                                                         | Purpose & Invariants (`FR-021`)                                                                                                                                                                                                                                                                              |
| :---------------------- | :----------------------------------------------------------------------------- | :----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `permissions`           | `id` PK · `UNIQUE(name, guard_name)`                                           | Persists the 19 canonical `PermissionName` values seeded by `RoleAndPermissionSeeder`.                                                                                                                                                                                                                       |
| `roles`                 | `id` PK · `UNIQUE(name, guard_name)`                                           | Persists the 5 protected system roles (`super-admin`, `admin`, `reviewer`, `translator`, `user`) plus any custom roles created by `super-admin`. System roles (`RoleName::cases()`) CANNOT be deleted or renamed (`409 SYSTEM_ROLE_PROTECTED`).                                                              |
| `role_has_permissions`  | `(permission_id, role_id)` PK · FKs → `permissions.id`, `roles.id` (`CASCADE`) | Maps permissions to roles: `user` (submission & proposal baseline), `translator` (+ translation review), `reviewer` (+ full Q&A/version moderation), `admin` (+ direct publishing, taxonomy, language & non-super-admin user management), `super-admin` (all permissions + `Gate::before` universal bypass). |
| `model_has_roles`       | `(role_id, model_id, model_type)` PK · FK → `roles.id` (`CASCADE`)             | Assigns one or more roles to `User` (`model_type = 'user'`). At least one active (`is_active = true`) user MUST retain `super-admin` at all times (`409 LAST_SUPER_ADMIN_PROTECTED`).                                                                                                                        |
| `model_has_permissions` | `(permission_id, model_id, model_type)` PK · FK → `permissions.id` (`CASCADE`) | Optional direct permission grants to specific `User` accounts (`model_type = 'user'`).                                                                                                                                                                                                                       |

---

## 3. Core Lifecycle & State Transitions

### 3.1 Content & Translation Publication State Machine

| Entity                                           | Triggering Actor & Action                  | From State            | To State                                                   | Mandatory Guards & Side Effects                                                                                                                                                                                                                                    |
| :----------------------------------------------- | :----------------------------------------- | :-------------------- | :--------------------------------------------------------- | :----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Question` + initial `QuestionTranslation`       | `User` submits new question (Q1)           | _(new)_               | `pending`                                                  | Creates `Version #1 (pending)`; hidden from public list/search; notifies Admins.                                                                                                                                                                                   |
| `Question` + initial `QuestionTranslation`       | `Admin` creates official question          | _(new)_               | `approved`                                                 | Creates `Version #1 (approved)`, sets `reviewed_by`/`reviewed_at`; public immediately.                                                                                                                                                                             |
| `Question` / `Answer` (`pending`)                | `Admin` approves initial submission        | `pending`             | `approved`                                                 | Locks row (`lockForUpdate`); for `Answer`, verifies `EnsureAnswerPublishable` (`short_answer` + `detailed_answer` + `>= 1` `MethodologyStep` `1..7`); marks `Version #1` `approved`; notifies author.                                                              |
| `Question` / `Answer` (`pending`)                | `Admin` rejects initial submission         | `pending`             | `rejected`                                                 | Requires non-empty `VersionComment` (`rejection` or `change_request`); notifies author.                                                                                                                                                                            |
| Any approved entity or `*_translation`           | `User` or `Admin` proposes edit (`FR-011`) | Live stays `approved` | New `Version #N (pending)`                                 | Live row is **NOT** mutated; `base_version_id` points to latest approved `Version`; notifies Admins.                                                                                                                                                               |
| `Version #N (pending)`                           | `Admin` approves edit (`FR-013`, Q2)       | `pending`             | `approved`                                                 | Locks target; verifies target not soft-deleted and `base_version_id === latestApprovedVersion.id` (else `409 Conflict`); validates Q5 gate if target affects an `Answer`; applies `snapshot` to live row; records `reviewed_by`/`reviewed_at`; notifies submitter. |
| `Version #N (pending)` (stale `base_version_id`) | `Admin` resolves conflict (Q2)             | `pending`             | `rejected` (+ optional new merged `Version #N+1 approved`) | Admin either rejects with `change_request` comment OR creates manual merged `Version` referencing latest approved `base_version_id` and rejects stale `#N` with explanatory comment.                                                                               |

### 3.2 Canonical Snapshot JSONB Shapes (`versions.snapshot`)

Each `versionable_type` validates against an immutable `readonly` Snapshot DTO before persisting to `versions.snapshot`:

- `question`: `{"category_ids": [1, 2], "tag_ids": [3, 5]}` (metadata edits on the core Question)
- `question_translation`: `{"language_id": 1, "title": "...", "body": "..."}`
- `answer`: `{"category_ids": [4]}`
- `answer_translation`: `{"language_id": 1, "short_answer": "...", "detailed_answer": "..."}`
- `methodology_step`: `{"methodology_type": 3, "step_order": 1}`
- `methodology_step_translation`: `{"language_id": 1, "name": "...", "description": "..."}`
- `comment`: `{"language_code": "ar", "body": "..."}`
- `category_translation`: `{"language_id": 1, "name": "...", "description": "..."}`
- `tag_translation`: `{"language_id": 1, "name": "..."}`
