# Architecture & Non-Regression Contracts: Business Feature-Based Architecture Refactoring (`002-feature-based-architecture`)

**Date**: 2026-12-26 | **Spec**: [../spec.md](../spec.md)

---

## 1. Internal Module Boundary Contract (`App\Features\*`, `App\Shared\*`, `App\Providers\*`)

### 1.1 Top-Level `app/` Namespace Contract

1. Every PHP class under `app/` MUST reside in one of three top-level namespaces:
    - `App\Features\{FeatureName}\{Layer}\*`
    - `App\Shared\{Layer}\*`
    - `App\Providers\*`
2. Legacy top-level technical directories (`app/Actions`, `app/Concerns`, `app/Console`, `app/Enums`, `app/Http`, `app/Models`) MUST NOT exist once migration slices complete, and **zero empty directories** may exist anywhere under `app/` (`SC-002`).

### 1.2 Permitted Sub-Directories Inside a Feature (`app/Features/{FeatureName}/`)

Create **only** when populated by at least one concrete file:

- `Actions/` — Single-purpose business operations
- `Controllers/` — Thin HTTP / Inertia orchestrators (`*Controller`, ~20–40 lines per action, zero `DB` facade usage)
- `DTOs/` — Immutable `readonly` data payloads
- `Enums/` — Single-domain `TitleCase` backed PHP enums
- `Events/` / `Listeners/` / `Jobs/` / `Notifications/` — Domain async/event components
- `Exceptions/` — Domain-specific `Throwable` classes
- `Middleware/` — Feature-specific HTTP middleware (`handle` method)
- `Models/` — Eloquent models (`#[Fillable]`, `#[Hidden]`, `#[UseFactory]`, `casts()`)
- `Policies/` — Feature authorization policies (`*Policy`)
- `Requests/` — `FormRequest` validation classes (`*Request`, `rules()` method)
- `Resources/` — Eloquent `JsonResource` transformations (`*Resource`)
- `Rules/` — Domain-specific `ValidationRule` classes
- `Services/` — Cohesive multi-action or cross-vector domain services (never God services)
- `Traits/` — Feature-internal or unidirectionally shared domain traits

### 1.3 `Shared` Admission Gate (`app/Shared/`)

A component is eligible for `App\Shared` **if and only if**:

1. It is consumed by **two or more distinct `Features`** (or the global HTTP/bootstrap pipeline) **and** contains zero single-feature business workflow logic, **OR**
2. Placing it in one of two consuming features would invert the established `DAG` direction (`Clarification Q2`).

`App\Shared` MUST NEVER import any class from `App\Features\*`.

### 1.4 Cross-Feature `DAG` Import Contract (`FR-015`, Clarification Q2)

- **Allowed**: Unidirectional imports from a higher-level feature to a lower-level feature's `Models`, `Enums`, `DTOs`, `Actions`, `Services`, `Traits`, `Rules`, or `Exceptions` following the `DAG` defined in [data-model.md](../data-model.md).
- **Prohibited**:
    - Any circular dependency (`FeatureA -> ... -> FeatureA`).
    - Importing another feature's `Controllers`, `Requests`, `Policies`, or `Resources`.
    - Any import from `App\Shared\*` into `App\Features\*`.

---

## 2. External Interface & Behavioral Non-Regression Contract (`FR-016`, `SC-004`)

100% of external interfaces MUST remain byte-for-byte / contractually identical before and after refactoring:

| Surface                       | Preserved Contract                                                                                                                                                                                                                                                                                                                                                                     |
| :---------------------------- | :------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Web & Settings Routes**     | `/` (`home`), `/dashboard` (`dashboard`), `/settings` redirect, `GET\|PATCH\|DELETE /settings/profile` (`profile.edit`, `profile.update`, `profile.destroy`), `GET /settings/security` (`security.edit`), `PUT /settings/password` (`user-password.update`), `/settings/appearance` (`appearance.edit`), `/.well-known/passkey-endpoints` (`well-known.passkeys`), `/up` health check. |
| **Fortify Auth Routes**       | All `/login`, `/logout`, `/register`, `/forgot-password`, `/reset-password`, `/email/verify*`, `/user/confirm-password`, `/two-factor-challenge`, `/user/two-factor-*`, and passkey endpoints.                                                                                                                                                                                         |
| **API v1 Mount & Middleware** | `/api/v1` route prefix (`routes/api.php`), JSON exception rendering on `api/*`, and Spatie middleware aliases (`role`, `permission`, `role_or_permission`).                                                                                                                                                                                                                            |
| **Rate Limiters**             | `public-read` (`120`/min), `authenticated-write` (`30`/min), `auth` (`6`/min), plus Fortify `login` (`5`/min), `two-factor` (`5`/min), and `passkeys` (`10`/min).                                                                                                                                                                                                                      |
| **Inertia Page Keys**         | `welcome`, `dashboard`, `auth/*`, `settings/profile`, `settings/security`, `settings/appearance` (unchanged).                                                                                                                                                                                                                                                                          |
| **Database & Config**         | Zero schema/table/migration edits; `auth.providers.users.model` resolves `App\Features\Users\Models\User` seamlessly against the `users` table.                                                                                                                                                                                                                                        |
