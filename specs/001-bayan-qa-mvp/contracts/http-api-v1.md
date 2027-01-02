# HTTP JSON API Contract (`/api/v1`): BAYAN Phase 1 MVP (`001-bayan-qa-mvp`)

- **Base Prefix**: `/api/v1`
- **Content-Type / Accept**: `application/json`
- **Locale Selection**: `?lang={code}` query parameter or `Accept-Language` header matching an active `languages.code` (defaults to the active `is_default = true` language).
- **Authentication**: Session/Fortify cookie authentication for first-party clients (and token-ready guard boundary); rate-limited (`throttle:public-read` 120/min, `throttle:authenticated-write` 30/min, `throttle:auth` 6/min).

---

## 1. Standard Response & Error Envelopes

### 1.1 Single Resource & Paginated Collection (Eloquent `JsonResource`)

```json
{
    "data": { "...": "..." },
    "meta": {
        "active_language": {
            "code": "ar",
            "direction": "rtl",
            "is_default": true
        },
        "fallback_applied": false,
        "requested_language_code": "ar"
    }
}
```

Paginated lists include standard Laravel `links` (`first`, `last`, `prev`, `next`) and `meta` (`current_page`, `per_page`, `total`, `active_language`).

### 1.2 Standard Error Status Codes

| Status                     | Meaning & Trigger Conditions                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| :------------------------- | :----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `401 Unauthorized`         | Unauthenticated request on a protected write, submission, or admin endpoint.                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| `403 Forbidden`            | Policy/Spatie Permission denial (e.g., User editing another user's record, lacking required `PermissionName` capability, non-`super-admin` attempting to modify a `super-admin`, or deactivated user).                                                                                                                                                                                                                                                                                                                                           |
| `404 Not Found`            | Unknown ID/slug, soft-deleted item on public surface, or unapproved (`pending`/`rejected`) item requested by a non-owner Guest/User.                                                                                                                                                                                                                                                                                                                                                                                                             |
| `409 Conflict`             | Domain state conflict: (a) approving a `Version` with a stale `base_version_id` (`STALE_BASE_VERSION`), (b) Authenticated User attempting to delete an own `Question` that already has `Answers` (`QUESTION_HAS_ANSWERS`), (c) attempting to deactivate/delete the sole default `Language` (`DEFAULT_LANGUAGE_PROTECTED`), (d) attempting to delete/rename one of the 5 seeded system roles (`SYSTEM_ROLE_PROTECTED`), or (e) attempting to deactivate or strip `super-admin` from the last active `super-admin` (`LAST_SUPER_ADMIN_PROTECTED`). |
| `422 Unprocessable Entity` | FormRequest validation failure (including category parent cycle, invalid methodology type outside `1..7`, duplicate step order, missing rejection comment, or failing the Q5 Answer Publication Completeness Gate: missing `short_answer`, `detailed_answer`, or `>= 1` methodology step).                                                                                                                                                                                                                                                       |
| `429 Too Many Requests`    | Rate-limit threshold exceeded.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |

---

## 2. Public Discovery & Reading Endpoints (`Guest`, `User`, `Admin`)

| Method & Path                                            | Purpose                                                                                                                                                                                                                                                                                       | Query / Filter Parameters                                                       | Response (`200 OK`)                                                                                             |
| :------------------------------------------------------- | :-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | :------------------------------------------------------------------------------ | :-------------------------------------------------------------------------------------------------------------- |
| `GET /api/v1/languages`                                  | List active platform languages                                                                                                                                                                                                                                                                | —                                                                               | `LanguageResource[]` (`id`, `code`, `name`, `direction`, `is_default`)                                          |
| `GET /api/v1/categories`                                 | Hierarchical category tree (`approved` translations in active `lang`)                                                                                                                                                                                                                         | `type=1\|2` (`1=Question`, `2=Answer`)                                          | Nested `CategoryResource[]`                                                                                     |
| `GET /api/v1/tags`                                       | Paginated active tags (`approved` translations in active `lang`)                                                                                                                                                                                                                              | `q`, `per_page`                                                                 | Paginated `TagResource[]`                                                                                       |
| `GET /api/v1/questions`                                  | Browse published questions strictly having an `approved` translation in active `lang` (Clarification Q3)                                                                                                                                                                                      | `category_slug`, `tag_slug`, `sort=latest\|oldest`, `page`, `per_page` (max 50) | Paginated `QuestionSummaryResource[]`                                                                           |
| `GET /api/v1/search`                                     | 4-vector search across `Questions`, `Answers`, `Tags`, `Categories` strictly in active `lang` (`< 200ms` P95)                                                                                                                                                                                 | `q` (trimmed string), `category_slug`, `tag_slug`, `page`, `per_page`           | Paginated `SearchQuestionResultResource[]` with matched vector badges (`question`, `answer`, `tag`, `category`) |
| `GET /api/v1/questions/{question}`                       | Full published question detail + approved dual-tier answers + ordered methodology steps (`1..7`) + related questions + comments. Applies **Q3 fallback**: if active `lang` lacks an approved translation, serves default language's approved translation with `meta.fallback_applied = true`. | `lang`                                                                          | `QuestionDetailResource`                                                                                        |
| `GET /api/v1/versions/{versionableType}/{versionableId}` | Revision history lineage. Guests see `approved` lineage metadata only (`FR-015`); owners and Admins also see `pending`/`rejected` entries and review comments.                                                                                                                                | `page`, `per_page`                                                              | Paginated `VersionHistoryResource[]`                                                                            |

### `QuestionDetailResource` Payload Shape

```json
{
    "data": {
        "id": 42,
        "status": "approved",
        "author": { "id": 7, "name": "Ahmad" },
        "translation": {
            "id": 108,
            "language": { "code": "ar", "direction": "rtl" },
            "title": "...",
            "body": "...",
            "reviewed_at": "2026-12-26T18:00:00Z"
        },
        "available_languages": ["ar"],
        "categories": [{ "id": 2, "slug": "aqeedah", "name": "..." }],
        "tags": [{ "id": 5, "slug": "revelation", "name": "..." }],
        "related_questions": [{ "id": 19, "title": "..." }],
        "answers": [
            {
                "id": 15,
                "author": { "id": 1, "name": "Dr. Reviewer" },
                "translation": {
                    "id": 31,
                    "language": { "code": "ar", "direction": "rtl" },
                    "short_answer": "...",
                    "detailed_answer": "...",
                    "reviewed_at": "2026-12-26T18:05:00Z"
                },
                "methodology_steps": [
                    {
                        "id": 60,
                        "step_order": 1,
                        "methodology_type": { "value": 3, "key": "Analytical" },
                        "name": "...",
                        "description": "..."
                    }
                ]
            }
        ],
        "comments": [
            {
                "id": 91,
                "language_code": "ar",
                "body": "...",
                "author": { "id": 8, "name": "Reader" },
                "created_at": "2026-12-26T18:06:00Z"
            }
        ]
    },
    "meta": {
        "active_language": {
            "code": "en",
            "direction": "ltr",
            "is_default": false
        },
        "fallback_applied": true,
        "requested_language_code": "en",
        "displayed_language_code": "ar"
    }
}
```

---

## 3. Authenticated Contributor Endpoints (`User` & `Admin`)

Client-supplied `user_id`, `role`, `status`, `reviewed_by`, or `reviewed_at` fields are **prohibited and ignored/rejected** (`FR-018`).

| Method & Path                                | Action & Validation Contract                                                                                                                                                                                                                                                                                                                                                                                                                                                                          | Success Status   |
| :------------------------------------------- | :---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | :--------------- |
| `POST /api/v1/questions`                     | `StoreQuestionRequest`: `language_id` (active), `title` (`required\|string\|max:255`), `body` (`required\|string\|min:20`), `category_ids` (`array`, must be `CategoryType::Question`), `tag_ids` (`array`). For `User`: creates `Question (pending)` + `QuestionTranslation (pending)` + `Version #1 (pending)`. For `Admin`: may publish directly as `approved` when `publish_immediately = true`.                                                                                                  | `201 Created`    |
| `DELETE /api/v1/questions/{question}`        | Soft-deletes own question **only if `answers_count === 0`** (`Admin` may soft-delete any question). Returns `409 QUESTION_HAS_ANSWERS` if a `User` tries to delete a question with answers (Q4).                                                                                                                                                                                                                                                                                                      | `204 No Content` |
| `POST /api/v1/questions/{question}/answers`  | `StoreAnswerRequest` (`answers.submit`): `language_id` (active), `short_answer` (`required\|string`), `detailed_answer` (`required\|string`), `category_ids` (`array`, `CategoryType::Answer`), `steps` (`array`, optional on `pending` submission; required `min:1` if actor holds `answers.publish` and sets `publish_immediately = true`, each with `methodology_type` `1..7`, unique `step_order >= 1`, `name`, `description`). Standard contributor submissions are always `pending` (`FR-009`). | `201 Created`    |
| `DELETE /api/v1/answers/{answer}`            | Soft-deletes an unapproved own answer or any answer when actor holds `answers.moderate` (`FR-016`, `FR-020`).                                                                                                                                                                                                                                                                                                                                                                                         | `204 No Content` |
| `POST /api/v1/questions/{question}/comments` | `StoreCommentRequest`: `language_code` (`exists:languages,code,is_active,1`), `body` (`required\|string\|max:5000`).                                                                                                                                                                                                                                                                                                                                                                                  | `201 Created`    |
| `PATCH /api/v1/comments/{comment}`           | `UpdateCommentRequest` (author or `Admin`): updates own comment or records revision snapshot when moderated.                                                                                                                                                                                                                                                                                                                                                                                          | `200 OK`         |
| `DELETE /api/v1/comments/{comment}`          | Soft-deletes own comment (author or `Admin`).                                                                                                                                                                                                                                                                                                                                                                                                                                                         | `204 No Content` |
| `POST /api/v1/versions`                      | `StoreVersionProposalRequest`: `versionable_type` (valid morph alias), `versionable_id`, `base_version_id` (`required\|exists:versions,id`), `snapshot` (`required\|array` validated per target type). Leaves live record untouched and creates sequential `Version (pending)` (`FR-011`, Q1). Also supports proposing a new `*_translation` for an untranslated active language.                                                                                                                     | `201 Created`    |
| `GET /api/v1/me/submissions`                 | Lists authenticated user's own pending/approved/rejected questions, answers, translations, and version proposals with attached `VersionComment` feedback.                                                                                                                                                                                                                                                                                                                                             | `200 OK`         |

---

## 4. Moderation, Taxonomy & Role/Permission Governance Endpoints (`Spatie Permission` Guarded)

All endpoints below enforce granular Spatie Permission middleware (`permission:...`) + resource `Policy` checks (`super-admin` passes all via `Gate::before`):

| Method & Path                                                                | Required Permission & Invariants                                                                                                                                                                                                                                     | Success / Error Codes         |
| :--------------------------------------------------------------------------- | :------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | :---------------------------- |
| `GET /api/v1/admin/moderation/versions`                                      | `versions.review.content` or `versions.review.translations` (`translator` sees translation items only; `reviewer`/`admin`/`super-admin` see all).                                                                                                                    | `200 OK`                      |
| `GET /api/v1/admin/moderation/versions/{version}/compare`                    | Matching review permission (`versions.review.content` or `versions.review.translations` for `*_translation` targets). Computes field-level diff + `has_base_conflict` (`FR-012`).                                                                                    | `200 OK`                      |
| `POST /api/v1/admin/moderation/versions/{version}/approve`                   | Matching review permission. `ApproveVersion` inside `DB::transaction` + `lockForUpdate()`. Fails with `409 STALE_BASE_VERSION` (Q2), `409 TARGET_DELETED`, or `422` if Q5 Answer Completeness Gate fails.                                                            | `200 OK` / `409` / `422`      |
| `POST /api/v1/admin/moderation/versions/{version}/reject`                    | Matching review permission. `RejectVersionRequest`: requires `comment_type` (`rejection` or `change_request`) and non-empty `body` (`min:10`) (`FR-014`).                                                                                                            | `200 OK` / `422`              |
| `POST /api/v1/admin/moderation/versions/{version}/merge-resolve`             | Matching review permission. Manual Q2 conflict resolution: creates & approves merged `Version` on latest approved `base_version_id`, and marks stale `{version}` `rejected` with mandatory `VersionComment`.                                                         | `201 Created` / `409` / `422` |
| `POST /api/v1/admin/moderation/questions/{question}/approve` / `reject`      | `questions.moderate`: Approves (optionally assigning/overriding `category_ids`, `tag_ids`, and `language_id`) or rejects (with mandatory comment) an initial `pending` Question and its initial translation.                                                         | `200 OK` / `422`              |
| `POST /api/v1/admin/moderation/answers/{answer}/approve` / `reject`          | `answers.moderate`: Approves (enforcing Q5: `short_answer` + `detailed_answer` + `>= 1` `MethodologyStep` `1..7`) or rejects (with mandatory comment) a `pending` Answer.                                                                                            | `200 OK` / `422`              |
| `POST /api/v1/admin/moderation/versions/{version}/comments`                  | Matching review permission: Adds a `general`, `change_request`, or `rejection` `VersionComment`.                                                                                                                                                                     | `201 Created`                 |
| `POST / PATCH / DELETE /api/v1/admin/languages/{language?}`                  | `languages.manage`: Manage active languages & designate single default language (`409` if attempting to deactivate/delete current default).                                                                                                                          | `200` / `201` / `409`         |
| `POST / PATCH / DELETE /api/v1/admin/categories/{category?}`                 | `categories.manage`: Manage category hierarchy & translations (validates `NoCategoryParentCycle` and `CategoryType`).                                                                                                                                                | `200` / `201` / `422`         |
| `POST / PATCH / DELETE /api/v1/admin/tags/{tag?}`                            | `tags.manage`: Manage tags & translations.                                                                                                                                                                                                                           | `200` / `201` / `204`         |
| `POST / DELETE /api/v1/admin/questions/{question}/related/{relatedQuestion}` | `related-questions.manage`: Create or remove canonical bidirectional related-question pair (`422` on self-link).                                                                                                                                                     | `201` / `204` / `422`         |
| `GET / PATCH /api/v1/admin/users/{user?}`                                    | `users.manage`: List users with roles/permissions and update `is_active` or trigger anonymization (`403` if non-`super-admin` targets a `super-admin`; `409 LAST_SUPER_ADMIN_PROTECTED` if deactivating last active `super-admin`).                                  | `200 OK` / `403` / `409`      |
| `PUT /api/v1/admin/users/{user}/authorization`                               | `users.manage` (non-`super-admin` role assignments) / `roles.manage` (`super-admin` assignments & direct permissions): Syncs Spatie roles and optional direct permissions (`FR-021`).                                                                                | `200 OK` / `403` / `409`      |
| `GET /api/v1/admin/permissions`                                              | `roles.manage`: Lists the 19 code-defined `PermissionName` capabilities grouped by domain (`read-only` catalog).                                                                                                                                                     | `200 OK`                      |
| `GET / POST / PATCH / DELETE /api/v1/admin/roles/{role?}`                    | `roles.manage`: List roles with assigned permissions, create/update custom roles, or delete custom roles (`409 SYSTEM_ROLE_PROTECTED` if attempting to rename or delete any of the 5 seeded system roles: `super-admin`, `admin`, `reviewer`, `translator`, `user`). | `200` / `201` / `204` / `409` |
