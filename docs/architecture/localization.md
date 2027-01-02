# Application Localization Guide

This guide documents BAYAN's centralized localization architecture, translation file organization, request locale resolution pipeline, fallback behavior, and day-to-day usage conventions.

## 1. Translation Directory Structure

BAYAN uses Laravel's native PHP translation files under `lang/`, organized by domain so adding 20+ platform languages requires only adding a new locale directory without modifying application logic:

```text
lang/
├── en/
│   ├── answers.php
│   ├── auth.php
│   ├── comments.php
│   ├── common.php
│   ├── questions.php
│   ├── users.php
│   └── validation.php
│
└── ar/
    ├── answers.php
    ├── auth.php
    ├── comments.php
    ├── common.php
    ├── questions.php
    ├── users.php
    └── validation.php
```

### Domain File Responsibilities

| File             | Scope                                                                                                                                                                                        |
| :--------------- | :------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `auth.php`       | Authentication credentials, throttling, account status (`account_inactive`), password updates, and RBAC governance conflicts (`system_role_protected`, `last_super_admin_protected`).        |
| `users.php`      | User profile updates, account deletion, activation, deactivation, anonymization, and role synchronization messages.                                                                          |
| `questions.php`  | Question submission, moderation status updates, and deletion protection (`has_answers_deletion_protected`).                                                                                  |
| `answers.php`    | Answer submission, moderation status updates, and publication completeness gate errors (`unpublishable`).                                                                                    |
| `comments.php`   | Comment creation, editing, deletion, and lookup messages.                                                                                                                                    |
| `common.php`     | Cross-cutting generic messages (`saved`, `deleted`, `not_found`, `conflict`, `server_error`), default-language protection, version conflict messages, and moderation notification templates. |
| `validation.php` | Standard Laravel validation rule lines and localized human-readable field names under `attributes`.                                                                                          |

## 2. Locale Configuration & Request Resolution

### Environment & Application Configuration

Default and fallback locales are configured in `config/app.php` via environment variables:

```ini
APP_LOCALE=en
APP_FALLBACK_LOCALE=en
```

- `config('app.locale')`: Default locale (`en`) used when no active platform languages are seeded yet or in console/unit contexts.
- `config('app.fallback_locale')`: Fallback locale (`en`) used whenever a translation file or key does not exist in the active locale.

### Per-Request Locale Selection

`App\Shared\Middleware\ResolveActiveLanguage` runs on both `web` and `api` middleware groups (registered before `EnsureUserIsActive` in `bootstrap/app.php`) and delegates candidate selection to `App\Shared\Localization\ActiveLanguageResolver`.

For every incoming request, the active locale is resolved against active records in the `languages` table (cached via `AvailableLanguageProvider`) in this deterministic precedence order:

1. **Query parameter**: `?lang=ar` or `?lang=en` (persisted into `session('locale')` on stateful web requests when valid).
2. **HTTP header**: `X-Locale: ar` (ideal for stateless `/api/v1/*` clients).
3. **Session**: `session('locale')` on stateful web requests.
4. **Cookie**: `locale` cookie.
5. **Default platform language**: The active `languages` row marked `is_default = true`.
6. **Configuration fallback**: `config('app.locale')` (`en`) -> `config('app.fallback_locale')` (`en`) when no active `languages` records exist.

Once resolved, `ResolveActiveLanguage` calls `app()->setLocale($active['code'])` and attaches `active_language` and `available_languages` to `$request->attributes` (shared with Inertia pages by `HandleInertiaRequests`).

### Programmatic Locale Switching

In queued jobs, console commands, or tests where no HTTP request is active, switch the locale explicitly:

```php
app()->setLocale('ar');
```

## 3. How Fallback Locale Works

Laravel's translator resolves `__('domain.key')` in two stages:

1. Look up `key` inside `lang/{active_locale}/{domain}.php`.
2. If either the file `lang/{active_locale}/{domain}.php` or the specific `key` is missing, automatically look up `key` inside `lang/{fallback_locale}/{domain}.php` (`lang/en/{domain}.php`).

**Practical example in BAYAN**: `LanguageSeeder` seeds 25 active platform languages (such as `ar`, `en`, `fr`, `es`, `de`, `tr`, `ur`, `id`). When a client requests `X-Locale: fr` before `lang/fr/*.php` files have been authored, `app()->getLocale()` becomes `'fr'`, and all UI/system messages (`__('auth.account_inactive')`, validation errors, domain exceptions) seamlessly fall back to English (`lang/en/*.php`) without throwing errors or returning raw translation keys.

## 4. How to Add a New Language

1. **Copy the English baseline directory**:

    ```sh
    cp -R lang/en lang/fr
    ```

2. **Translate all string values** in `lang/fr/{answers,auth,comments,common,questions,users,validation}.php` while keeping every array key and `:placeholder` token (such as `:attribute`, `:seconds`, `:version`) unchanged.
3. **Ensure the language is active in persistent storage**: Verify the ISO code exists with `is_active = true` in `database/seeders/LanguageSeeder.php` (or create/activate it through the Languages management flow).
4. **Verify key parity**: Run the localization test suite to confirm zero missing keys or mismatched placeholders:

    ```sh
    php artisan test --compact tests/Feature/Shared/Localization/ApplicationLocalizationTest.php
    ```

    > Note: When adding a third `lang/{locale}` directory, add its locale code to the parity assertion in `tests/Feature/Shared/Localization/ApplicationLocalizationTest.php` so CI enforces key consistency across every translated UI locale.

## 5. How to Add New Translation Keys

1. **Pick the authoritative domain file**: Place domain-specific messages in `auth.php`, `users.php`, `questions.php`, `answers.php`, or `comments.php`. Use `common.php` only for genuinely cross-cutting messages shared by multiple features.
2. **Reuse before adding**: Search `lang/en/` first to avoid duplicate keys with different names for the same meaning.
3. **Use descriptive `snake_case` keys**: Name keys by semantic outcome (`profile_updated`, `account_inactive`, `has_answers_deletion_protected`) rather than UI location.
4. **Parameterize dynamic values**: Use `:placeholder` syntax instead of string concatenation:

    ```php
    // lang/en/common.php
    'queued_subject' => 'Pending review: :type #:id (v:version)',

    // lang/ar/common.php
    'queued_subject' => 'بانتظار المراجعة: :type #:id (الإصدار :version)',
    ```

5. **Add the key to both `lang/en/` and `lang/ar/`** (and any additional `lang/{locale}/` directories) in the same change so key-parity tests pass.

## 6. Practical Usage Across Layers

### Controllers (Inertia Flash & JSON API Responses)

```php
// Inertia toast flash
Inertia::flash('toast', [
    'type' => 'success',
    'message' => __('users.profile_updated'),
]);

// API error response keeping machine-readable error code independent of translated text
return response()->json([
    'message' => __('questions.has_answers_deletion_protected'),
    'code' => 'QUESTION_HAS_ANSWERS',
], Response::HTTP_CONFLICT);
```

### Middleware (Strict Types & Intelephense Compatibility)

Because Laravel types `__()` as `string|array|null`, narrow the result with `is_string()` when passing into strictly typed `string` return values or parameters under `declare(strict_types=1);`:

```php
private const string INACTIVE_MESSAGE_KEY = 'auth.account_inactive';

private const string INACTIVE_CODE = 'ACCOUNT_INACTIVE';

private function jsonResponse(): JsonResponse
{
    return response()->json([
        'message' => $this->inactiveMessage(),
        'code' => self::INACTIVE_CODE,
    ], Response::HTTP_FORBIDDEN);
}

private function inactiveMessage(): string
{
    $message = __(self::INACTIVE_MESSAGE_KEY);

    return is_string($message) ? $message : self::INACTIVE_MESSAGE_KEY;
}
```

### Validation (`FormRequest` & `validation.php`)

Standard validation rules automatically resolve localized messages and field labels from `lang/{locale}/validation.php` (`attributes` array). Add new input field names to `attributes` in `lang/en/validation.php` and `lang/ar/validation.php`:

```php
// lang/en/validation.php
'attributes' => [
    'short_answer' => 'short answer',
],

// lang/ar/validation.php
'attributes' => [
    'short_answer' => 'الإجابة المختصرة',
],
```

When a `FormRequest` requires an endpoint-specific validation message, reference a translation key in `messages()`:

```php
/**
 * @return array<string, string>
 */
public function messages(): array
{
    $message = __('answers.unpublishable');

    return [
        'steps.min' => is_string($message) ? $message : 'answers.unpublishable',
    ];
}
```

### Services, Actions, Domain Exceptions & Notifications

Keep machine-readable `ERROR_CODE` constants decoupled from user-facing translated messages:

```php
final class QuestionHasAnswersDeletionException extends RuntimeException implements ShouldntReport
{
    public const string ERROR_CODE = 'QUESTION_HAS_ANSWERS';

    public const string TRANSLATION_KEY = 'questions.has_answers_deletion_protected';

    public function __construct(
        public readonly ?int $questionId = null,
        ?string $message = null,
        ?Throwable $previous = null,
    ) {
        $translated = $message ?? __(self::TRANSLATION_KEY);

        parent::__construct(
            is_string($translated) ? $translated : self::TRANSLATION_KEY,
            Response::HTTP_CONFLICT,
            $previous,
        );
    }
}
```

### Blade Templates

Use `{{ __('domain.key') }}` (which automatically escapes HTML entities) and reflect the active locale on the root `<html>` element:

```blade
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <body>
        <p>{{ __('common.saved') }}</p>
    </body>
</html>
```
