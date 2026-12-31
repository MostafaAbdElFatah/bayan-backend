<?php

declare(strict_types=1);

namespace App\Features\Dbml\Controllers;

use App\Features\Dbml\Requests\GenerateDbmlRequest;
use App\Features\Dbml\Services\DatabaseSchemaToDbmlService;
use App\Shared\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class DbmlStudioController extends Controller
{
    public function index(DatabaseSchemaToDbmlService $service): Response
    {
        abort_unless(app()->isLocal(), HttpResponse::HTTP_NOT_FOUND);

        return Inertia::render('dbml', [
            'defaultConnection' => $service->describeDefaultConnection(),
        ]);
    }

    public function generate(
        GenerateDbmlRequest $request,
        DatabaseSchemaToDbmlService $service,
    ): JsonResponse {
        abort_unless(app()->isLocal(), HttpResponse::HTTP_NOT_FOUND);

        /** @var array{
         *     mode: 'default'|'custom',
         *     connection_url?: string|null,
         *     driver?: string|null,
         *     schema?: string|null,
         *     include_system_tables?: bool,
         *     include_indexes?: bool,
         * } $validated
         */
        $validated = $request->validated();

        try {
            $result = $service->generate($validated);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        }

        return response()->json($result);
    }
}
