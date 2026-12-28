<?php

declare(strict_types=1);

use App\Features\Users\Models\User;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

describe('Scramble /api/v1 OpenAPI documentation', function (): void {
    it('serves the interactive API documentation UI and OpenAPI 3.1 specification publicly in the local environment', function (): void {
        try {
            app()->detectEnvironment(static fn (): string => 'local');

            $this->get('/docs/api')
                ->assertOk()
                ->assertSee('BAYAN API v1 Documentation');

            $response = $this->getJson('/docs/api.json')
                ->assertOk()
                ->assertJsonPath('openapi', '3.1.2')
                ->assertJsonPath('info.version', '1.0.0');

            /** @var array<string, mixed> $paths */
            $paths = $response->json('paths', []);
            /** @var list<array{url?: string}> $servers */
            $servers = $response->json('servers', []);

            expect($servers)->not->toBeEmpty()
                ->and($servers[0]['url'] ?? '')->toEndWith('/api/v1');

            expect(array_keys($paths))->toContain(
                '/languages',
                '/categories',
                '/tags',
                '/questions',
                '/questions/{question}',
                '/search',
            );

            expect($paths)->not->toHaveKeys(['/', '/dashboard']);
        } finally {
            app()->detectEnvironment(static fn (): string => 'testing');
        }
    });

    it('grants the viewApiDocs gate exclusively to active super-admin accounts', function (): void {
        $activeSuperAdmin = User::factory()->superAdmin()->create();
        $inactiveSuperAdmin = User::factory()->superAdmin()->inactive()->create();
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        expect(Gate::allows('viewApiDocs'))->toBeFalse()
            ->and(Gate::forUser($activeSuperAdmin)->allows('viewApiDocs'))->toBeTrue()
            ->and(Gate::forUser($inactiveSuperAdmin)->allows('viewApiDocs'))->toBeFalse()
            ->and(Gate::forUser($admin)->allows('viewApiDocs'))->toBeFalse()
            ->and(Gate::forUser($user)->allows('viewApiDocs'))->toBeFalse();
    });

    it('returns 403 for guests and non-super-admin users requesting API documentation outside the local environment', function (): void {
        $this->get('/docs/api')->assertForbidden();
        $this->getJson('/docs/api.json')->assertForbidden();

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/docs/api')->assertForbidden();
        $this->actingAs($admin)->getJson('/docs/api.json')->assertForbidden();
    });

    it('allows an active super-admin to view API documentation outside the local environment', function (): void {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->get('/docs/api')
            ->assertOk()
            ->assertSee('BAYAN API v1 Documentation');

        $this->actingAs($superAdmin)
            ->getJson('/docs/api.json')
            ->assertOk()
            ->assertJsonPath('openapi', '3.1.2');
    });
});
