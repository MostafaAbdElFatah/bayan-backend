# Inertia v3 + Wayfinder UI Contract: BAYAN Phase 1 MVP (`001-bayan-qa-mvp`)

**Frontend Stack**: Inertia.js `v3` (`@inertiajs/react`), React `19.2`, TypeScript `5.7`, Tailwind CSS `v4`, Radix UI primitives, Laravel Wayfinder (`@/actions/...`, `@/routes/...`).

---

## 1. Global Shared Props (`HandleInertiaRequests::share`)

Every Inertia response shares typed global props so RTL/LTR directionality, locale switching, and RBAC navigation render deterministically without extra XHR round-trips:

```typescript
export interface SharedLanguage {
    id: number;
    code: string;
    name: string;
    direction: 'rtl' | 'ltr';
    is_default: boolean;
}

export interface SharedInertiaProps {
    name: string;
    auth: {
        user: {
            id: number;
            name: string;
            email: string;
            roles: string[]; // Spatie roles, e.g. ['super-admin' | 'admin' | 'reviewer' | 'translator' | 'user']
            permissions: string[]; // Effective Spatie permissions (role + direct)
            is_active: boolean;
            unread_notifications_count: number;
        } | null;
    };
    locale: {
        active: SharedLanguage;
        available: SharedLanguage[];
    };
    flash: {
        toast?: {
            type: 'success' | 'error' | 'warning' | 'info';
            message: string;
        };
    };
    sidebarOpen: boolean;
}
```

- **Document Directionality Rule**: Root layout sets `<html lang={locale.active.code} dir={locale.active.direction}>` so Arabic (`rtl`) and English (`ltr`) mirror natively across Tailwind CSS v4 logical utilities.
- **Routing Rule**: All links and `<Form>` actions MUST import generated Wayfinder named functions from `@/actions/...` or `@/routes/...`—hardcoded URL strings are prohibited (`AGENTS.md` Wayfinder rules).

---

## 2. Page Component Contracts (`resources/js/features/<feature>/pages/`)

| Inertia Page Component       | Route Name & Path                                                | Access                                                                                                           | Key Props & Deferred Props                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| :--------------------------- | :--------------------------------------------------------------- | :--------------------------------------------------------------------------------------------------------------- | :------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `questions/index.tsx`        | `questions.index` (`/questions`) & `home` (`/`)                  | Public                                                                                                           | `questions` (paginated approved items in `locale.active`), `categories` (tree), `tags`, `filters` (`q`, `category`, `tag`, `sort`), `matchedVectors` (when `q` present).                                                                                                                                                                                                                                                                                                                                             |
| `questions/show.tsx`         | `questions.show` (`/questions/{question}`)                       | Public (approved) / Owner & Admin (pending/rejected)                                                             | `question` (translation + categories + tags), `fallbackNotice` (`{ applied: boolean; requestedCode: string; displayedCode: string }` per Q3), `answers` (short & detailed tiers + ordered `methodology_steps` `1..7`), `relatedQuestions` (`Inertia::defer()` with pulsing skeleton), `comments` + `revisionSummary` (`Inertia::defer()` with pulsing skeleton).                                                                                                                                                     |
| `questions/create.tsx`       | `questions.create` (`/questions/create`)                         | `auth`, `verified`                                                                                               | Submits via Wayfinder `<Form {...store.form()}>` with live dynamic language detection (`locale.available`); regular contributors see only `title` and `body`, while actors holding `questions.moderate` or `questions.publish` (`reviewer`, `admin`, `super-admin`) receive `canAssignEditorialMetadata`, `languages`, `questionCategories`, and `tags` to optionally assign taxonomy and an explicit `language_id` override. Displays clear banner that submissions remain `pending` until editorial approval (Q1). |
| `submissions/index.tsx`      | `submissions.index` (`/my/submissions`)                          | `auth`, `verified`                                                                                               | User's own `questions`, `answers`, and `versions` grouped by `pending` / `approved` / `rejected` with reviewer `VersionComment` feedback.                                                                                                                                                                                                                                                                                                                                                                            |
| `versions/history.tsx`       | `versions.history` (`/versions/{type}/{id}`)                     | Public (approved lineage) / Auth & Admin (full permitted scope)                                                  | Chronological version timeline (`version_number`, `status`, `submitted_by`, `reviewed_by`, `reviewed_at`, permitted comments).                                                                                                                                                                                                                                                                                                                                                                                       |
| `admin/moderation/index.tsx` | `admin.moderation.index` (`/admin/moderation`)                   | `auth`, `permission:versions.review.content\|versions.review.translations\|questions.moderate\|answers.moderate` | Paginated pending `questions`, `answers`, and `versions` queue scoped to actor's permissions (`translator` sees translation proposals; `reviewer`/`admin`/`super-admin` see full queue).                                                                                                                                                                                                                                                                                                                             |
| `admin/moderation/show.tsx`  | `admin.moderation.show` (`/admin/moderation/versions/{version}`) | `auth`, matching review permission                                                                               | **Editorial Diff Studio**: `baseSnapshot`, `proposedSnapshot`, `fieldDiffs`, `hasBaseConflict` (Q2 conflict resolution controls), `answerPublishabilityCheck` (Q5 completeness status), and `versionComments`.                                                                                                                                                                                                                                                                                                       |
| `admin/taxonomy/index.tsx`   | `admin.taxonomy.index` (`/admin/taxonomy`)                       | `auth`, `permission:languages.manage\|categories.manage\|tags.manage\|related-questions.manage`                  | Management tabs for `Languages` (default language lock), hierarchical `Categories` (`Question` / `Answer` types), `Tags`, and `Related Questions`.                                                                                                                                                                                                                                                                                                                                                                   |
| `admin/users/index.tsx`      | `admin.users.index` (`/admin/users`)                             | `auth`, `permission:users.manage`                                                                                | User listing with multi-role & optional direct-permission assignments (`Spatie Permission`) and `is_active` / anonymization controls.                                                                                                                                                                                                                                                                                                                                                                                |
| `admin/roles/index.tsx`      | `admin.roles.index` (`/admin/roles`)                             | `auth`, `permission:roles.manage`                                                                                | **Roles & Permissions Matrix**: inspects the 5 protected system roles (`super-admin`, `admin`, `reviewer`, `translator`, `user`), creates/updates/deletes custom roles, and maps the 19 code-defined `PermissionName` capabilities.                                                                                                                                                                                                                                                                                  |
