# Quickstart & Incremental Refactoring Verification Guide: Business Feature-Based Architecture Refactoring (`002-feature-based-architecture`)

**Feature Spec**: [spec.md](./spec.md) | **Migration Model**: [data-model.md](./data-model.md) | **Contracts**: [contracts/architecture-boundaries.md](./contracts/architecture-boundaries.md)

---

## 1. Prerequisites

- Active branch: `refactor/feature-based-architecture`
- Runtime: PHP `8.5` (`^8.3` constraint), Node.js `22+`, Composer `2+`, SQLite `:memory:` enabled for Pest.
- Baseline green verification before starting Slice 1:
    ```bash
    composer lint:check
    composer types:check
    npm run types:check
    php artisan test --compact
    ```

---

## 2. Checkpoint Commands (Run After Every Migration Slice)

Every incremental slice (`Shared` → `Features/Users` → `Features/Auth` → `Tests & Arch` → `Docs & Spec Sync`) MUST execute and pass the following verification pipeline before advancing:

```bash
# 1. Refresh Composer autoloader & clear cached framework metadata
composer dump-autoload
php artisan config:clear

# 2. Format modified PHP files with Laravel Pint
vendor/bin/pint --dirty --format agent

# 3. Static type analysis (Larastan Level 7)
composer types:check

# 4. Regenerate Laravel Wayfinder TypeScript actions/routes & verify TypeScript strict compilation
php artisan wayfinder:generate --with-form --no-interaction
npm run types:check

# 5. Execute Pest v5 Architecture guardrails & full test suite
vendor/bin/pest --group=architecture --compact
php artisan test --compact
```

---

## 3. Final Structural & Non-Regression Acceptance Checks (`AC-001`–`AC-012`)

Upon completing all slices, run these four structural assertions to prove `SC-001`–`SC-007`:

1. **Zero Empty Directories Check (`SC-002`)**:

    ```bash
    find app tests -type d -empty
    ```

    _Expected output_: empty (`0` lines).

2. **Zero Legacy Namespace References Check (`AC-005`, `FR-014`)**:

    ```bash
    grep -rn "App\\\\Models\\\\\|App\\\\Http\\\\\|App\\\\Actions\\\\\|App\\\\Concerns\\\\\|App\\\\Enums\\\\" app bootstrap config database routes tests
    grep -rn "@/actions/App/Http/" resources/js
    ```

    _Expected output_: `0` matches across active code, routes, configs, factories, seeders, TypeScript components, and tests.

3. **Route & Middleware Parity Check (`AC-006`, `FR-016`)**:

    ```bash
    php artisan route:list --except-vendor
    ```

    _Expected output_: all application routes (`home`, `dashboard`, `profile.*`, `security.edit`, `user-password.update`, `appearance.edit`, `well-known.passkeys`, Fortify auth routes) resolve cleanly to `App\Features\{Users,Auth}\Controllers\*` with identical URIs, names, and middleware chains.

4. **Documentation & Spec Sync Check (`AC-012`, `FR-018`)**:
    - Confirm `docs/architecture/feature-based-architecture.md` exists and passes `./node_modules/.bin/vp check`.
    - Confirm `.specify/memory/constitution.md` Principle I and `specs/001-bayan-qa-mvp/{plan.md,tasks.md}` reflect `app/Features/*` and `app/Shared/*` paths consistently.
