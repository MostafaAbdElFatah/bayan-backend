# Quickstart & End-to-End Validation Guide: BAYAN Phase 1 MVP (`001-bayan-qa-mvp`)

**Feature Spec**: [spec.md](./spec.md) | **Data Model**: [data-model.md](./data-model.md) | **Contracts**: [http-api-v1.md](./contracts/http-api-v1.md) · [inertia-ui-contracts.md](./contracts/inertia-ui-contracts.md)

---

## 1. Prerequisites & Environment Setup

- **PHP**: `8.3+` (`8.5` active runtime) with `pdo_sqlite` and `pdo_pgsql` extensions (+ `pcov` or `xdebug` for coverage verification in Phase 8).
- **Database**:
    - Local development / fast test suite: SQLite (`database/database.sqlite` or `:memory:` in `phpunit.xml`).
    - Production parity & `< 200ms` GIN 4-vector search benchmark: PostgreSQL `16+`.
- **Node.js**: `22+` with `npm` (`vite-plus` toolchain).

```bash
# 1. Install dependencies & initialize environment (no new packages without explicit approval)
composer install
npm install
cp -n .env.example .env
php artisan key:generate

# 2. Run reversible migrations & repeatable seeders (seeds ar [default, rtl] + en [ltr], 5 Spatie roles [super-admin, admin, reviewer, translator, user] + 19 permissions, taxonomy, sample approved Q&A)
php artisan migrate --seed

# 3. Regenerate typed Wayfinder routes & build frontend assets
php artisan wayfinder:generate --with-form --no-interaction
npm run build
```

---

## 2. Mandatory Quality Gate Commands (Run at Every Phase Checkpoint)

Per Constitution Principle V and the Mandatory Pre-Completion Quality Gate, every phase MUST verify:

```bash
# 1. Format modified PHP files with Laravel Pint
vendor/bin/pint --dirty --format agent

# 2. Static analysis (Larastan Level 7 + TypeScript strict check)
composer types:check
npm run types:check

# 3. Execute Pest v5 test suites (Unit, Feature, Architecture)
php artisan test --compact

# 4. Run narrowest group/filter during iterative development
vendor/bin/pest --group=architecture
vendor/bin/pest --filter=VersionApprovalConflictTest

# 5. Full CI verification pipeline
composer ci:check
```

---

## 3. End-to-End Acceptance Verification Scenarios

Once all approved implementation phases complete, validate the six User Stories and five Clarifications end-to-end:

1. **Multilingual Discovery, 4-Vector Search & Q3 Fallback (`US1`, `FR-001`–`FR-004`)**:
    - Switch active language to `ar` (`dir="rtl"`): verify `GET /api/v1/questions?lang=ar` and `/questions?lang=ar` return only `approved` Arabic items and match queries across question text, answer text, tag names, and category names.
    - Switch active language to `en` (`dir="ltr"`): verify an Arabic-only approved question is omitted from `/api/v1/questions?lang=en` and `/api/v1/search?lang=en&q=...`, while opening `/api/v1/questions/{id}?lang=en` directly returns the Arabic default-language content with `meta.fallback_applied = true` (never exposing pending drafts).
2. **Pending Moderation Gate on User Questions & Answers (`US2`, `US3`, Q1, `FR-008`, `FR-009`)**:
    - Authenticate as a standard `User`, submit `POST /api/v1/questions` and `POST /api/v1/questions/{id}/answers`: confirm both are stored as `pending`, visible under `GET /api/v1/me/submissions`, and return `404` / zero hits to Guests.
3. **Answer Publication Completeness Gate (`US3`, Q5, `FR-010`, `SC-002`)**:
    - As `Admin`, attempt to approve a `pending` Answer (or directly publish an Admin Answer) that lacks `short_answer`, `detailed_answer`, or at least one `ResponseMethodologyStep` (`1..7`): verify `422 Unprocessable Entity` blocks publication. Add a valid step (`1..7`) and approve: verify `200 OK`, reviewer attribution, and immediate public visibility.
4. **Non-Destructive Versioning & Q2 Concurrent Conflict Resolution (`US4`, `US5`, `FR-011`–`FR-015`)**:
    - Submit two competing `POST /api/v1/versions` edit proposals (`V2` and `V3`) referencing the same `base_version_id = V1`.
    - As `Admin`, approve `V2`: verify live record updates atomically inside `DB::transaction`.
    - Attempt to approve `V3`: verify `409 Conflict` (`STALE_BASE_VERSION`) blocks silent overwrite.
    - Attempt to reject `V3` without a comment: verify `422`. Resolve either by rejecting `V3` with a `change_request` comment or calling `merge-resolve` to create `V4` based on `V2`.
5. **Soft Deletion, Answered-Question Lock & Account Anonymization (`US6`, Q4, `FR-020`)**:
    - As `User`, delete an unanswered own Question (`204 No Content`), then attempt to delete an own Question that has an Answer: verify `409 Conflict` (`QUESTION_HAS_ANSWERS`), while `Admin` soft-delete succeeds and preserves `versions` history.
    - Delete a contributor's profile who owns historical versions/content: verify the `users` row is anonymized and deactivated (`is_active = false`, `anonymized_at != null`), all Spatie roles/permissions are detached, and zero foreign keys or revision attributions break.
6. **Granular 5-Role Spatie Permission Enforcement & Lockout Guards (`US6`, `FR-016`, `FR-018`, `FR-021`, `SC-009`)**:
    - Register a new user: verify automatic assignment of `user` role and rejection/stripping of any injected `roles`/`permissions` fields.
    - Sign in as `translator`: verify access to translation moderation (`versions.review.translations`) and `403 Forbidden` on non-translation question/answer approval, taxonomy, and user/role endpoints.
    - Sign in as `reviewer`: verify full moderation & Diff Studio access (`questions.moderate`, `answers.moderate`, `versions.review.content`) and `403 Forbidden` on language, user, and role administration.
    - Sign in as `super-admin`: create and delete a custom role, verify attempting to delete any of the 5 system roles returns `409 SYSTEM_ROLE_PROTECTED`, and verify attempting to deactivate or strip `super-admin` from the last active `super-admin` returns `409 LAST_SUPER_ADMIN_PROTECTED`.
