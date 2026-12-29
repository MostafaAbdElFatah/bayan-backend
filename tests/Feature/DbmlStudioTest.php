<?php

declare(strict_types=1);

use App\Features\Users\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected from dbml studio page', function (): void {
    $this->get(route('dbml.index'))
        ->assertRedirect(route('login'));
});

test('guests cannot generate dbml from database', function (): void {
    $this->postJson(route('dbml.generate'), [
        'mode' => 'default',
    ])->assertUnauthorized();
});

test('verified user can open dbml studio page without leaking credentials', function (): void {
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

test('verified user can generate dbml from the default database connection', function (): void {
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

test('generator rejects custom mode without a connection url', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson(route('dbml.generate'), [
            'mode' => 'custom',
            'driver' => 'pgsql',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['connection_url']);
});

test('generator rejects unsupported connection schemes', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson(route('dbml.generate'), [
            'mode' => 'custom',
            'connection_url' => 'file:///etc/passwd',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Unsupported connection scheme "file". Allowed: pgsql, mysql, mariadb, sqlite.');
});

test('generator rejects non-existent sqlite database file', function (): void {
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
