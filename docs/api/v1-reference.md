# BAYAN Phase 1 MVP — HTTP REST API Reference (`/api/v1`)

**Base Path**: `/api/v1`  
**Route Definition**: [`routes/api.php`](../../routes/api.php)  
**Interactive OpenAPI Docs (Local / Super-Admin)**: `/docs/api` (powered by `dedoc/scramble`, gated by `viewApiDocs`)

---

## 1. Transport, Authentication, Locale & Rate Limiting

### 1.1 Headers & Locale Resolution

- Send `Accept: application/json` (and `Content-Type: application/json` on write payloads).
- Active language is resolved by `ResolveActiveLanguage` in strict precedence order:
    1. `?lang={code}` query parameter matching an active `languages.code` (e.g., `?lang=ar`, `?lang=en`).
    2. Persisted session/cookie locale on stateful first-party requests.
    3. `Accept-Language` HTTP header matching an active `languages.code`.
    4. Active platform default language (`languages.is_default = true`, seeded as `ar`).

### 1.2 Authentication (`auth:sanctum` + `verified` + `EnsureUserIsActive`)

Protected `/api/v1` endpoints accept either:

1. **Stateful First-Party SPA Authentication**: Fortify session cookie + `X-XSRF-TOKEN` header (used by Inertia/React governance and moderation clients).
2. **Bearer Token Authentication**: `Authorization: Bearer <personal-access-token>` via Laravel Sanctum (`personal_access_tokens`).

All protected endpoints require a verified email (`verified`) and an active account (`users.is_active = true` and not soft-deleted/anonymized). Deactivated accounts immediately receive `403 Forbidden` (`ACCOUNT_INACTIVE`).

### 1.3 Rate Limiters (`AppServiceProvider::configureRateLimiting`)

| Limiter (`RateLimiterType`)    | Limit                | Keying Strategy                                | Applied Endpoints                                                          |
| :----------------------------- | :------------------- | :--------------------------------------------- | :------------------------------------------------------------------------- |
| `throttle:public-read`         | `120` requests / min | `user:{id}` when authenticated, else `ip:{ip}` | All `GET /api/v1/*` public, contributor, moderation, and admin read routes |
| `throttle:authenticated-write` | `30` requests / min  | `user:{id}` when authenticated, else `ip:{ip}` | All `POST`, `PATCH`, `PUT`, and `DELETE` `/api/v1/*` write routes          |
| `throttle:auth`                | `6` requests / min   | `{email}\|{ip}`                                | Fortify authentication / credential endpoints                              |

---

## 2. Standard Response & Error Envelopes

### 2.1 Resource & Paginated Envelopes

Single resources and paginated lists wrap payloads under `data`, with localization metadata under `meta` (pagination limits are clamped to `1..50`, default `15`):

```json
{
    "data": { "id": 1, "...": "..." },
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

### 2.2 Status Codes & Domain Error Codes (`DomainHttpException`)

Validation errors (`422`) return Laravel's standard `{"message": "...", "errors": {"field": ["..."]}}` structure. Domain invariant violations extend `App\Shared\Exceptions\DomainHttpException` and return deterministic machine-readable `code` identifiers:

```json
{
    "code": "STALE_BASE_VERSION",
    "message": "This revision is based on an outdated approved version and must be resolved before approval."
}
```

| HTTP Status                | Domain `code`                | Trigger Condition                                                                                                                              |
| :------------------------- | :--------------------------- | :--------------------------------------------------------------------------------------------------------------------------------------------- |
| `401 Unauthorized`         | —                            | Missing or invalid session / Sanctum bearer token on a protected route.                                                                        |
| `403 Forbidden`            | `ACCOUNT_INACTIVE`           | Authenticated user has `is_active = false` or is soft-deleted/anonymized.                                                                      |
| `403 Forbidden`            | —                            | Missing required Spatie `PermissionName`, policy ownership denial, or non-`super-admin` targeting a `super-admin`.                             |
| `404 Not Found`            | —                            | Unknown ID, soft-deleted item on public surface, or unapproved (`pending`/`rejected`) item requested by a non-owner reader.                    |
| `409 Conflict`             | `STALE_BASE_VERSION`         | Approving a `Version` whose `base_version_id` no longer matches the target's latest approved version (`Q2`).                                   |
| `409 Conflict`             | `TARGET_DELETED`             | Approving or merge-resolving a `Version` whose target entity has been soft-deleted.                                                            |
| `409 Conflict`             | `VERSION_NOT_PENDING`        | Attempting to approve, reject, or merge-resolve an already-reviewed `Version`.                                                                 |
| `409 Conflict`             | `QUESTION_HAS_ANSWERS`       | Standard `user` attempting to delete an own `Question` that already has one or more `Answers` (`Q4`).                                          |
| `409 Conflict`             | `CATEGORY_HAS_CHILDREN`      | Attempting to delete a `Category` that still has child subcategories.                                                                          |
| `409 Conflict`             | `DEFAULT_LANGUAGE_PROTECTED` | Attempting to deactivate or delete the platform's active default `Language`.                                                                   |
| `409 Conflict`             | `LANGUAGE_IN_USE`            | Attempting to delete a `Language` referenced by existing translations.                                                                         |
| `409 Conflict`             | `SYSTEM_ROLE_PROTECTED`      | Attempting to delete, rename, or mutate baseline permissions on any of the 5 `RoleName` system roles.                                          |
| `409 Conflict`             | `LAST_SUPER_ADMIN_PROTECTED` | Attempting to deactivate, anonymize, or strip `super-admin` from the last active `super-admin`.                                                |
| `422 Unprocessable Entity` | `UNPUBLISHABLE_ANSWER`       | Answer publication or approval fails the Q5 completeness gate (`short_answer` + `detailed_answer` + `>= 1` approved `MethodologyStep` `1..7`). |
| `429 Too Many Requests`    | —                            | Rate-limit threshold exceeded.                                                                                                                 |

---

## 3. Public Discovery & Reading Endpoints (`throttle:public-read`)

No authentication required. Only `approved`, non-deleted records are exposed.

| Method | Endpoint                                             | Query Parameters                                                                     | Description & Status                                                                                                                                                                                                                                                              |
| :----- | :--------------------------------------------------- | :----------------------------------------------------------------------------------- | :-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET`  | `/api/v1/languages`                                  | —                                                                                    | Lists active languages (`id`, `code`, `name`, `direction`, `is_default`). (`200 OK`)                                                                                                                                                                                              |
| `GET`  | `/api/v1/categories`                                 | `lang`, `type` (`1` Question, `2` Answer)                                            | Hierarchical category tree with approved translations in the active language. (`200 OK`)                                                                                                                                                                                          |
| `GET`  | `/api/v1/tags`                                       | `lang`, `q`, `page`, `per_page`                                                      | Paginated tags with approved translations in the active language. (`200 OK`)                                                                                                                                                                                                      |
| `GET`  | `/api/v1/questions`                                  | `lang`, `category_slug`, `tag_slug`, `sort` (`latest`\|`oldest`), `page`, `per_page` | Paginated published questions strictly having an `approved` translation in the active language (`Q3`). (`200 OK`)                                                                                                                                                                 |
| `GET`  | `/api/v1/search`                                     | `lang`, `q`, `category_slug`, `tag_slug`, `page`, `per_page`                         | Simultaneous 4-vector search (`Questions`, `Answers`, `Tags`, `Categories`) strictly in the active language (`< 200ms` P95), returning matched vector badges. (`200 OK`)                                                                                                          |
| `GET`  | `/api/v1/questions/{question}`                       | `lang`                                                                               | Full published question detail, dual-tier answers, ordered methodology steps, citations, related questions, and comments. Applies **Q3 default-language fallback** (`meta.fallback_applied = true`) when the requested language lacks an approved translation. (`200 OK` / `404`) |
| `GET`  | `/api/v1/versions/{versionableType}/{versionableId}` | `page`, `per_page`                                                                   | Revision history for a valid morph alias and ID. Public callers see `approved` lineage metadata only (`FR-015`); owners and reviewers also see their `pending`/`rejected` entries and comments. (`200 OK` / `404`)                                                                |

---

## 4. Authenticated Contributor Endpoints (`auth:sanctum`, `verified`)

Client-supplied privilege or audit fields (`user_id`, `status`, `role`, `roles`, `permissions`, `reviewed_by`, `reviewed_at`) are rejected with `422` (`FR-018`).

| Method   | Endpoint                                | Required Spatie Permission(s)               | Behavior & Status Codes                                                                                                                                                                                                                                                                     |
| :------- | :-------------------------------------- | :------------------------------------------ | :------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `GET`    | `/api/v1/me/submissions`                | _(authenticated)_                           | Paginated list of the caller's own submitted questions, answers, and version proposals with review status and `VersionComment` feedback. (`200 OK`)                                                                                                                                         |
| `POST`   | `/api/v1/questions`                     | `questions.submit` \| `questions.publish`   | Submits a question (`language_id`, `title`, `body`, optional `category_ids`, `tag_ids`). Stored as `pending` (`Version #1`), or `approved` immediately when caller holds `questions.publish` and passes `publish_immediately = true`. (`201 Created` / `422`)                               |
| `DELETE` | `/api/v1/questions/{question}`          | `questions.submit` \| `questions.moderate`  | Soft-deletes own unanswered question, or any question if caller holds `questions.moderate`. Returns `409 QUESTION_HAS_ANSWERS` if a standard owner deletes an answered question. (`204 No Content` / `403` / `409`)                                                                         |
| `POST`   | `/api/v1/questions/{question}/answers`  | `answers.submit` \| `answers.publish`       | Submits a dual-tier answer (`language_id`, `short_answer`, `detailed_answer`, optional `category_ids`, `steps`). Stored as `pending`, or `approved` immediately when caller holds `answers.publish`, sets `publish_immediately = true`, and passes Q5 completeness. (`201 Created` / `422`) |
| `DELETE` | `/api/v1/answers/{answer}`              | `answers.submit` \| `answers.moderate`      | Soft-deletes own unapproved answer, or any answer when caller holds `answers.moderate`. (`204 No Content` / `403`)                                                                                                                                                                          |
| `POST`   | `/api/v1/questions/{question}/comments` | `comments.create`                           | Appends a discussion comment (`body`, max `5000` chars) to an approved question. (`201 Created` / `404` / `422`)                                                                                                                                                                            |
| `PATCH`  | `/api/v1/comments/{comment}`            | `comments.create` \| `comments.moderate`    | Updates own comment (or moderated comment) and records a revision snapshot. (`200 OK` / `403` / `422`)                                                                                                                                                                                      |
| `DELETE` | `/api/v1/comments/{comment}`            | `comments.create` \| `comments.moderate`    | Soft-deletes own comment, or any comment when caller holds `comments.moderate`. (`204 No Content` / `403`)                                                                                                                                                                                  |
| `POST`   | `/api/v1/versions`                      | `versions.propose` \| `translations.submit` | Creates a non-destructive `pending` `Version` proposal (`versionable_type`, `versionable_id`, `base_version_id`, `snapshot`) or proposes a new locale translation without mutating live approved content. (`201 Created` / `403` / `422`)                                                   |

---

## 5. Editorial Moderation & Diff Studio Endpoints (`/api/v1/admin/moderation/*`)

`VersionPolicy` enforces fine-grained target scoping: callers with only `versions.review.translations` (`translator`) may inspect and act strictly on `*_translation` versions, while callers with `versions.review.content` (`reviewer`, `admin`, `super-admin`) may review all 9 versionable types.

| Method | Endpoint                                                    | Required Permission(s)                                      | Behavior & Status Codes                                                                                                                                                                                                                                  |
| :----- | :---------------------------------------------------------- | :---------------------------------------------------------- | :------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET`  | `/api/v1/admin/moderation/versions`                         | `versions.review.content` \| `versions.review.translations` | Lists moderation queue items automatically scoped to the caller's review permissions, filterable by `status` and `versionable_type`. (`200 OK`)                                                                                                          |
| `GET`  | `/api/v1/admin/moderation/versions/{version}/compare`       | `versions.review.content` \| `versions.review.translations` | Computes `VersionDiffResource` field-by-field comparison against `base_version` and current live state, including `has_base_conflict`. (`200 OK` / `403`)                                                                                                |
| `POST` | `/api/v1/admin/moderation/versions/{version}/approve`       | `versions.review.content` \| `versions.review.translations` | Atomically promotes `version.snapshot` to the live entity inside `DB::transaction` + `lockForUpdate()`. Enforces stale-base check (`409 STALE_BASE_VERSION`) and Q5 answer completeness (`422 UNPUBLISHABLE_ANSWER`). (`200 OK` / `403` / `409` / `422`) |
| `POST` | `/api/v1/admin/moderation/versions/{version}/reject`        | `versions.review.content` \| `versions.review.translations` | Rejects a pending version; requires `comment_type` (`rejection` or `change_request`) and `body` (`min:10`). (`200 OK` / `403` / `409` / `422`)                                                                                                           |
| `POST` | `/api/v1/admin/moderation/versions/{version}/merge-resolve` | `versions.review.content` \| `versions.review.translations` | Resolves a stale-base conflict (`Q2`) by creating and approving a merged `Version` against the latest approved base while rejecting the stale `{version}` with mandatory feedback (`body`, `snapshot`). (`201 Created` / `403` / `409` / `422`)          |
| `POST` | `/api/v1/admin/moderation/versions/{version}/comments`      | `versions.review.content` \| `versions.review.translations` | Appends a `general`, `change_request`, or `rejection` `VersionComment` to `{version}`. (`201 Created` / `403` / `422`)                                                                                                                                   |
| `POST` | `/api/v1/admin/moderation/questions/{question}/approve`     | `questions.moderate`                                        | Approves an initial `pending` Question and its initial translation (optionally syncing `category_ids` and `tag_ids`). (`200 OK` / `409` / `422`)                                                                                                         |
| `POST` | `/api/v1/admin/moderation/questions/{question}/reject`      | `questions.moderate`                                        | Rejects an initial `pending` Question with mandatory feedback (`comment_type`, `body`). (`200 OK` / `409` / `422`)                                                                                                                                       |
| `POST` | `/api/v1/admin/moderation/answers/{answer}/approve`         | `answers.moderate`                                          | Approves an initial `pending` Answer after verifying `EnsureAnswerPublishableService` (`Q5`). (`200 OK` / `409` / `422`)                                                                                                                                 |
| `POST` | `/api/v1/admin/moderation/answers/{answer}/reject`          | `answers.moderate`                                          | Rejects an initial `pending` Answer with mandatory feedback (`comment_type`, `body`). (`200 OK` / `409` / `422`)                                                                                                                                         |

---

## 6. Taxonomy, Language, User & Spatie Role Governance Endpoints (`/api/v1/admin/*`)

| Method   | Endpoint                                                       | Required Permission(s)           | Behavior & Status Codes                                                                                                                                                                                              |
| :------- | :------------------------------------------------------------- | :------------------------------- | :------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET`    | `/api/v1/admin/languages`                                      | `languages.manage`               | Lists all configured platform languages (active and inactive). (`200 OK`)                                                                                                                                            |
| `POST`   | `/api/v1/admin/languages`                                      | `languages.manage`               | Creates a new language (`code`, `name`, `direction`, `is_active`). (`201 Created` / `422`)                                                                                                                           |
| `PATCH`  | `/api/v1/admin/languages/{language}`                           | `languages.manage`               | Updates language metadata or active status (`409 DEFAULT_LANGUAGE_PROTECTED` if deactivating current default). (`200 OK` / `409` / `422`)                                                                            |
| `POST`   | `/api/v1/admin/languages/{language}/default`                   | `languages.manage`               | Atomically promotes an active language to the sole platform default. (`200 OK` / `422`)                                                                                                                              |
| `DELETE` | `/api/v1/admin/languages/{language}`                           | `languages.manage`               | Deletes an unused non-default language (`409 DEFAULT_LANGUAGE_PROTECTED` or `409 LANGUAGE_IN_USE`). (`204 No Content` / `409`)                                                                                       |
| `GET`    | `/api/v1/admin/categories`                                     | `categories.manage`              | Lists full category hierarchy with all translations across languages. (`200 OK`)                                                                                                                                     |
| `POST`   | `/api/v1/admin/categories`                                     | `categories.manage`              | Creates a typed category (`type`, `slug`, optional `parent_id`, `translations`) recording `Version #1`. (`201 Created` / `422`)                                                                                      |
| `PATCH`  | `/api/v1/admin/categories/{category}`                          | `categories.manage`              | Updates category parent/slug/translations (`NoCategoryParentCycle` prevents self/ancestor cycles and type mismatches). (`200 OK` / `422`)                                                                            |
| `DELETE` | `/api/v1/admin/categories/{category}`                          | `categories.manage`              | Deletes a leaf category (`409 CATEGORY_HAS_CHILDREN` if child categories exist). (`204 No Content` / `409`)                                                                                                          |
| `GET`    | `/api/v1/admin/tags`                                           | `tags.manage`                    | Paginated admin tag catalog with all locale translations. (`200 OK`)                                                                                                                                                 |
| `POST`   | `/api/v1/admin/tags`                                           | `tags.manage`                    | Creates a tag and initial localized translations (`Version #1`). (`201 Created` / `422`)                                                                                                                             |
| `PATCH`  | `/api/v1/admin/tags/{tag}`                                     | `tags.manage`                    | Updates tag slug and localized translations. (`200 OK` / `422`)                                                                                                                                                      |
| `DELETE` | `/api/v1/admin/tags/{tag}`                                     | `tags.manage`                    | Deletes a tag and detaches pivot assignments. (`204 No Content`)                                                                                                                                                     |
| `POST`   | `/api/v1/admin/questions/{question}/related`                   | `related-questions.manage`       | Links two questions using `related_question_id` in the JSON body (normalized to `(min_id, max_id)`; `422` on self-link). (`201 Created` / `422`)                                                                     |
| `POST`   | `/api/v1/admin/questions/{question}/related/{relatedQuestion}` | `related-questions.manage`       | Path-parameter variant linking `{question}` and `{relatedQuestion}` canonically. (`201 Created` / `422`)                                                                                                             |
| `DELETE` | `/api/v1/admin/questions/{question}/related/{relatedQuestion}` | `related-questions.manage`       | Removes the canonical bidirectional link regardless of parameter order. (`204 No Content`)                                                                                                                           |
| `GET`    | `/api/v1/admin/users`                                          | `users.manage`                   | Paginated user directory filterable by `q`, `role`, and `is_active`, including assigned roles and direct permissions. (`200 OK`)                                                                                     |
| `PATCH`  | `/api/v1/admin/users/{user}`                                   | `users.manage`                   | Activates/deactivates a user (revoking sessions) or anonymizes an account (`403` if non-`super-admin` targets a `super-admin`; `409 LAST_SUPER_ADMIN_PROTECTED`). (`200 OK` / `403` / `409`)                         |
| `PUT`    | `/api/v1/admin/users/{user}/authorization`                     | `users.manage` \| `roles.manage` | Syncs Spatie `roles[]` and optional direct `permissions[]` (`roles.manage` / `super-admin` required to grant `super-admin` or direct permissions; flushes `PermissionRegistrar`). (`200 OK` / `403` / `409` / `422`) |
| `GET`    | `/api/v1/admin/permissions`                                    | `roles.manage`                   | Read-only catalog of all 19 code-defined `PermissionName` capabilities grouped by domain. (`200 OK`)                                                                                                                 |
| `GET`    | `/api/v1/admin/roles`                                          | `roles.manage`                   | Lists all system and custom Spatie roles with assigned permissions, `is_system` flags, and user counts. (`200 OK`)                                                                                                   |
| `POST`   | `/api/v1/admin/roles`                                          | `roles.manage`                   | Creates a custom role (`name`, `permissions[]` validated against `PermissionName`). (`201 Created` / `422`)                                                                                                          |
| `PATCH`  | `/api/v1/admin/roles/{role}`                                   | `roles.manage`                   | Updates custom role name/permissions (`409 SYSTEM_ROLE_PROTECTED` on the 5 baseline system roles). (`200 OK` / `409` / `422`)                                                                                        |
| `DELETE` | `/api/v1/admin/roles/{role}`                                   | `roles.manage`                   | Deletes a custom role (`409 SYSTEM_ROLE_PROTECTED` on the 5 baseline system roles). (`204 No Content` / `409`)                                                                                                       |
