<?php

declare(strict_types=1);

use App\Features\Dbml\Services\DatabaseSchemaToDbmlService;
use App\Features\Users\Models\User;
use Illuminate\Support\Facades\Session;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Execute a callback inside a simulated `local` environment and restore `testing` afterwards.
 *
 * Because switching `app['env']` to `local` activates Laravel's `web` CSRF verification,
 * an active session token is attached automatically to `X-CSRF-TOKEN`.
 *
 * @template TReturn
 *
 * @param  callable(): TReturn  $callback
 * @return TReturn
 */
function withLocalEnvironment(callable $callback): mixed
{
    Session::start();
    test()->withHeader('X-CSRF-TOKEN', csrf_token());

    try {
        app()->detectEnvironment(static fn (): string => 'local');

        return $callback();
    } finally {
        app()->detectEnvironment(static fn (): string => 'testing');
    }
}

test('dbml studio routes return 404 outside the local environment even for verified users and super-admins', function (): void {
    $verifiedUser = User::factory()->create();
    $superAdmin = User::factory()->superAdmin()->create();

    $this->get(route('dbml.index'))->assertNotFound();
    $this->postJson(route('dbml.generate'), ['mode' => 'default'])->assertNotFound();

    foreach ([$verifiedUser, $superAdmin] as $actor) {
        $this->actingAs($actor)
            ->get(route('dbml.index'))
            ->assertNotFound();

        $this->actingAs($actor)
            ->postJson(route('dbml.generate'), ['mode' => 'default'])
            ->assertNotFound();
    }

    expect(fn (): array => app(DatabaseSchemaToDbmlService::class)->generate(['mode' => 'default']))
        ->toThrow(RuntimeException::class, 'DBML schema introspection is restricted to the local environment.');
});

test('guests are redirected from dbml studio page in local environment', function (): void {
    withLocalEnvironment(function (): void {
        $this->get(route('dbml.index'))
            ->assertRedirect(route('login'));
    });
});

test('guests cannot generate dbml from database in local environment', function (): void {
    withLocalEnvironment(function (): void {
        $this->postJson(route('dbml.generate'), [
            'mode' => 'default',
        ])->assertUnauthorized();
    });
});

test('verified user can open dbml studio page without leaking credentials in local environment', function (): void {
    withLocalEnvironment(function (): void {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('dbml.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dbml')
                ->has('defaultConnection.driver')
                ->has('defaultConnection.database')
                ->missing('defaultConnection.password')
                ->missing('defaultConnection.username')
            );
    });
});

test('verified user can generate dbml from the default database connection in local environment', function (): void {
    withLocalEnvironment(function (): void {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->postJson(route('dbml.generate'), [
                'mode' => 'default',
                'include_system_tables' => false,
                'include_indexes' => true,
            ]);

        $response->assertOk()
            ->assertJsonStructure([
                'dbml',
                'stats' => [
                    'driver',
                    'database',
                    'tables',
                    'columns',
                    'references',
                    'enums',
                ],
            ]);

        $dbml = (string) $response->json('dbml');

        expect($dbml)
            ->toContain('diagram_type: erd')
            ->toContain('Table users {')
            ->toContain('(question_id, tag_id) [pk]')
            ->toContain('Ref: categories.parent_id >? categories.id')
            ->toContain('Ref: answers.question_id > questions.id')
            ->not->toContain('is_default boolean [not null, unique')
            ->not->toContain('Table migrations {');

        expect((int) $response->json('stats.tables'))->toBeGreaterThan(0);
    });
});

test('generator rejects custom mode without a connection url in local environment', function (): void {
    withLocalEnvironment(function (): void {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('dbml.generate'), [
                'mode' => 'custom',
                'driver' => 'pgsql',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['connection_url']);
    });
});

test('generator rejects unsupported connection schemes and pdo dsn parameter injection in local environment', function (): void {
    withLocalEnvironment(function (): void {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('dbml.generate'), [
                'mode' => 'custom',
                'connection_url' => 'file:///etc/passwd',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Unsupported connection scheme "file". Allowed: pgsql, mysql, mariadb, sqlite.');

        $this->actingAs($user)
            ->postJson(route('dbml.generate'), [
                'mode' => 'custom',
                'connection_url' => 'pgsql://user:pass@127.0.0.1:5432/bayan;sslrootcert=/etc/passwd',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Invalid database name in connection URL.');

        $this->actingAs($user)
            ->postJson(route('dbml.generate'), [
                'mode' => 'custom',
                'connection_url' => 'pgsql://user:pass@127.0.0.1:5432/bayan?sslmode=require;options=-c',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Invalid PostgreSQL sslmode option in connection URL.');
    });
});

test('generator rejects non-existent sqlite database file in local environment', function (): void {
    withLocalEnvironment(function (): void {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('dbml.generate'), [
                'mode' => 'custom',
                'driver' => 'sqlite',
                'connection_url' => '/tmp/definitely-does-not-exist-dbml-test.sqlite',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The specified SQLite database file does not exist.');
    });
});
