# BAYAN \| بيان

**An Academic Multilingual Encyclopedia of Islam, Religions, Questions, and Evidence-Based Responses**

> Knowledge · Faith · Truth

BAYAN (`bayan-backend`) is a multilingual scholarly knowledge and Q&A platform built on **Laravel 13**, **Spatie Laravel Permission**, **Inertia.js v3**, **React 19**, **TypeScript**, and **Tailwind CSS v4**. It provides structured dual-tier answers (executive summaries + cited scholarly proofs), 7-methodology argument steps, simultaneous `< 200ms` 4-vector search across Arabic (`RTL`) and English (`LTR`), and a non-destructive polymorphic versioning and Editorial Diff Studio governed by a 5-role granular RBAC matrix.

---

## Editorial & Architectural Pillars

- **Normalized Multilingual Knowledge**: Dedicated `languages` and `*_translations` tables with strict active-language discovery, direction-aware `RTL`/`LTR` switching, and direct-link default-language fallback (`Q3`).
- **Dual-Tier Answers & 7-Type Methodology Proofs**: Every published answer passes the `EnsureAnswerPublishableService` completeness gate (`short_answer`, `detailed_answer` with `[Ref: ...]` citation anchors, and at least one ordered `ResponseMethodologyStep` across `Descriptive`, `Experimental`, `Analytical`, `Comparative`, `Historical`, `Inductive`, or `Deductive`).
- **Non-Destructive Polymorphic Versioning**: Live approved content is never overwritten in place by edit proposals; edits create sequential `versions` snapshots (`jsonb`), reviewed in the side-by-side Editorial Diff Studio with pessimistic row locking (`DB::transaction` + `lockForUpdate()`) and stale-base conflict resolution (`409 STALE_BASE_VERSION`).
- **Granular 5-Role Spatie RBAC**: Five protected baseline roles (`super-admin`, `admin`, `reviewer`, `translator`, `user`), 19 code-defined permissions, custom role matrix management, system-role protection (`409 SYSTEM_ROLE_PROTECTED`), and last-active `super-admin` lockout protection (`409 LAST_SUPER_ADMIN_PROTECTED`).

---

## Technology Stack

- **Backend**: PHP `8.3+` (`8.5` active runtime), Laravel `13.17`, `spatie/laravel-permission` `8.6`, Laravel Fortify `1.45` (2FA & WebAuthn Passkeys), Laravel Sanctum `4.5`, Laravel Wayfinder `0.1`, Scramble OpenAPI (`dedoc/scramble`).
- **Frontend**: Inertia.js `v3` (`Inertia::defer()` streaming panels), React `19.2`, TypeScript `5.7`, Tailwind CSS `v4`, Radix UI primitives, `i18next` / `react-i18next`, `vite-plus`.
- **Database**: PostgreSQL `16+` target production database (native `jsonb` + functional `GIN` full-text search indexes across 4 search vectors); SQLite `3.35+` fully supported for local development and fast `:memory:` test execution.
- **Verification**: Pest `v5.5` (`Unit`, `Feature`, `Architecture`, `Snapshots`, and Playwright `Browser` E2E), Vitest (`vp test`), Larastan Level 7, Laravel Pint, Infection PHP mutation testing, and `k6` load scripts.

---

## Repository Structure & Technical Documentation

```text
bayan-backend/
├── app/
│   ├── Features/               # Cohesive business modules (Answers, Auth, Categories, Comments,
│   │                           # Dbml, Languages, Questions, Tags, Users, Versioning)
│   ├── Providers/              # AppServiceProvider, FortifyServiceProvider, TelescopeServiceProvider
│   └── Shared/                 # Cross-feature Enums, Middleware, Localization, Base Exceptions & Resources
├── database/
│   ├── factories/              # Model factories with semantic states
│   ├── migrations/             # Reversible 24-table relational schema + PostgreSQL GIN search indexes
│   └── seeders/                # RoleAndPermissionSeeder, LanguageSeeder, TaxonomySeeder & demo datasets
├── docs/
│   ├── api/
│   │   └── v1-reference.md                 # Complete /api/v1 endpoint, permission & error-code reference
│   ├── architecture/
│   │   ├── phase1-mvp-architecture.md      # Phase 1 MVP system, 5-role RBAC & versioning architecture
│   │   ├── feature-based-architecture.md   # Backend Feature-Based DAG & Shared admission rules
│   │   ├── frontend-architecture.md        # Frontend resources/js/features & shared module rules
│   │   └── localization.md                 # Bilingual RTL/LTR locale resolution & i18n namespaces
│   └── database/
│       └── phase1-schema.md                # Normalized 24-table schema, FKs, constraints & GIN indexes
├── resources/js/
│   ├── app/                    # Inertia v3 bootstrap, layouts & providers
│   ├── features/               # Feature-scoped pages, components, Wayfinder API wrappers & Vitest tests
│   └── shared/                 # Design-system UI primitives, localization engine & shared types
├── routes/                     # web.php, api.php (/api/v1/*), settings.php
└── tests/                      # Architecture, Browser, Feature (+ Snapshots), Load (k6), Support, Unit
```

Detailed engineering references:

- [System Architecture, Spatie 5-Role RBAC & Polymorphic Versioning](docs/architecture/phase1-mvp-architecture.md)
- [Backend Feature-Based Architecture Guide](docs/architecture/feature-based-architecture.md)
- [Frontend Feature-Based Architecture Guide](docs/architecture/frontend-architecture.md)
- [Localization & RTL/LTR Guide](docs/architecture/localization.md)
- [24-Table Normalized Database & Index Reference](docs/database/phase1-schema.md)
- [HTTP REST API v1 Reference](docs/api/v1-reference.md)

---

## Local Setup & Quickstart

### Prerequisites

- PHP `8.3+` (`8.5` recommended) with `pdo_sqlite` and `pdo_pgsql` extensions (`xdebug` or `pcov` optional for coverage/mutation runs)
- Composer `2.7+`
- Node.js `22+` and `npm`
- PostgreSQL `16+` (or SQLite for zero-config local setup)

### Installation

```bash
# 1. Install PHP & frontend dependencies
composer install
npm install

# 2. Initialize environment & application key
cp -n .env.example .env
php artisan key:generate

# 3. Run migrations & seed baseline roles, languages (ar/en), taxonomy, and scholarly Q&A dataset
php artisan migrate --seed

# 4. Generate typed Wayfinder route helpers & build Vite production assets
php artisan wayfinder:generate --with-form --no-interaction
npm run build

# 5. Start the local development stack (HTTP server, queue listener, logs, and Vite HMR)
composer run dev
```

---

## Seeders & 5 Baseline Spatie RBAC Roles

Running `php artisan db:seed` executes `DatabaseSeeder`, which invokes:

1. `RoleAndPermissionSeeder` — idempotently seeds all **19** `PermissionName` capabilities and the **5** protected `RoleName` system roles.
2. `LanguageSeeder` & `TaxonomySeeder` — seeds Arabic (`ar`, `rtl`, default) and English (`en`, `ltr`) plus core theological/epistemological categories and tags.
3. `DemoKnowledgeSeeder`, `RichCommunityUsersSeeder`, `ExtendedTaxonomySeeder`, `MassiveKnowledgeCatalogSeeder`, and `EngagementAndModerationSeeder` — populates realistic bilingual Q&A entries, Q3 fallback cases, revision history, moderation queue proposals, and 65 user personas.

### Baseline Role Matrix & Local Demo Accounts (Password: `password`)

| System Role   | Key Capabilities                                                                                                        | Local Demo Email (No 2FA)                 | Local Demo Email (2FA Enabled) |
| :------------ | :---------------------------------------------------------------------------------------------------------------------- | :---------------------------------------- | :----------------------------- |
| `super-admin` | Universal `Gate::before` access, custom role & 19-permission matrix CRUD (`roles.manage`), `super-admin` governance     | `architect@bayan.local`                   | `superadmin@bayan.local`       |
| `admin`       | Direct Q&A publication (`*.publish`), languages, categories, tags, related links, and non-`super-admin` user management | `editorial.director@bayan.local`          | `admin@bayan.local`            |
| `reviewer`    | Full scholarly moderation (`questions.moderate`, `answers.moderate`, `comments.moderate`, `versions.review.content`)    | `reviewer@bayan.local`                    | —                              |
| `translator`  | Translation submission & translation-scoped Editorial Diff Studio review (`versions.review.translations`)               | `translator@bayan.local`                  | —                              |
| `user`        | Default registration role; submits pending questions/answers, comments, translations, and edit proposals                | `reader@bayan.local` / `test@example.com` | —                              |

To seed only the essential production baseline (roles, permissions, and active languages) without demo fixtures:

```bash
php artisan db:seed --class=RoleAndPermissionSeeder
php artisan db:seed --class=LanguageSeeder
```

---

## Quality Gates & Testing Commands

```bash
# Full CI quality gate (frontend lint/format check, TypeScript check, Pint check, Larastan Level 7, Pest suite)
composer ci:check

# Format PHP & frontend files
vendor/bin/pint --dirty
npm run check:fix

# Static analysis (PHPStan / Larastan + TypeScript)
composer types:check
npm run types:check

# Backend Pest v5 test suite (Unit, Feature, Architecture, Snapshots)
php artisan test --compact

# Frontend Vitest unit & component tests
./node_modules/.bin/vp test run resources/js/features resources/js/shared

# Headless Chromium Browser E2E tests (requires `npx playwright install chromium` and `npm run build`)
vendor/bin/pest tests/Browser

# Load & < 200ms P95 4-vector search benchmark (requires k6 CLI against a running server)
BASE_URL=http://127.0.0.1:8000 k6 run tests/Load/bayan-search-and-browse.k6.js
```

---

## Production Deployment Guidelines

1. **Database & Search Indexes**: Run PostgreSQL `16+` (`DB_CONNECTION=pgsql`) so `2026_12_26_000013_add_postgresql_gin_search_indexes.php` provisions all four `GIN` `to_tsvector('simple', ...)` indexes for `< 200ms` P95 search latency.
2. **Environment Hardening**: Set `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, and configure `SANCTUM_STATEFUL_DOMAINS`. In production, `AppServiceProvider` automatically enables `DB::prohibitDestructiveCommands(true)` and enforces strict 12-character uncompromised password rules.
3. **Seed Essential Reference Data**: Run `php artisan migrate --force`, then seed `RoleAndPermissionSeeder` and `LanguageSeeder`, and provision your initial active `super-admin` account.
4. **Queue Workers**: Run a supervised queue worker (`php artisan queue:work --tries=3`) so `afterCommit` editorial review notifications (`SubmissionQueuedForReviewNotification`, `SubmissionReviewedNotification`) process asynchronously.
5. **Caching & Assets**: Build frontend bundles (`npm run build` or `npm run build:ssr`) and warm Laravel & Spatie caches on each release:
    ```bash
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    php artisan permission:cache-reset
    ```

---

## License

MIT License.
