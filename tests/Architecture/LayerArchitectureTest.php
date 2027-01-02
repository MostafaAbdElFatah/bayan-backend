<?php

declare(strict_types=1);

use App\Shared\Enums\RateLimiterType;
use App\Shared\Exceptions\DomainHttpException;
use App\Shared\Traits\HasLocalizedEnum;
use BackedEnum;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\ServiceProvider;

$appPath = dirname(__DIR__, 2).'/app';
$featureDirectories = glob($appPath.'/Features/*', GLOB_ONLYDIR) ?: [];
$featureNames = array_map(basename(...), $featureDirectories);

/**
 * Collect populated sub-layer namespaces across active features.
 *
 * @param  list<string>  $featureNames
 * @return list<string>
 */
$featureLayerNamespaces = static function (string $appPath, array $featureNames, string $layer): array {
    $namespaces = [];

    foreach ($featureNames as $featureName) {
        if (is_dir("{$appPath}/Features/{$featureName}/{$layer}")) {
            $namespaces[] = "App\\Features\\{$featureName}\\{$layer}";
        }
    }

    return $namespaces;
};

arch('php preset')
    ->preset()
    ->php()
    ->group('architecture');

arch('application code does not use debug or unsafe globals')
    ->expect(['dd', 'ddd', 'dump', 'env', 'exit', 'ray'])
    ->not->toBeUsedIn('App')
    ->group('architecture');

test('app directory contains only allowed top-level architectural namespaces', function () use ($appPath): void {
    $entries = scandir($appPath);
    expect($entries)->not->toBeFalse();

    $directories = array_values(array_filter(
        $entries,
        static fn (string $entry): bool => $entry !== '.' && $entry !== '..' && is_dir("{$appPath}/{$entry}"),
    ));

    sort($directories);

    expect($directories)->toBe(['Features', 'Providers', 'Shared']);
})->group('architecture');

test('app directory contains zero empty directories', function () use ($appPath): void {
    $emptyDirectories = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($appPath, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST,
    );

    foreach ($iterator as $item) {
        if (! $item->isDir()) {
            continue;
        }

        $children = scandir($item->getPathname());

        if ($children === false || count(array_diff($children, ['.', '..'])) === 0) {
            $emptyDirectories[] = str_replace(dirname($appPath).'/', '', $item->getPathname());
        }
    }

    expect($emptyDirectories)->toBe([]);
})->group('architecture');

arch('new application files declare strict types')
    ->expect('App')
    ->toUseStrictTypes()
    ->group('architecture');

arch('shared layer does not depend on features')
    ->expect('App\Shared')
    ->not->toUse('App\Features')
    ->group('architecture');

// Unidirectional feature DAG (FR-015, Clarification Q2): Auth -> Users -> Auth\Exceptions -> Shared.
$authSubDirectories = glob($appPath.'/Features/Auth/*', GLOB_ONLYDIR) ?: [];
$forbiddenAuthTargetsForUsers = array_values(array_filter(
    array_map(
        static fn (string $dir): string => 'App\\Features\\Auth\\'.basename($dir),
        $authSubDirectories,
    ),
    static fn (string $namespace): bool => $namespace !== 'App\\Features\\Auth\\Exceptions',
));

if ($forbiddenAuthTargetsForUsers !== []) {
    arch('users feature does not depend on auth feature layers outside pure governance exceptions')
        ->expect('App\Features\Users')
        ->not->toUse($forbiddenAuthTargetsForUsers)
        ->group('architecture');
}

if (is_dir($appPath.'/Features/Auth/Exceptions')) {
    arch('auth governance exceptions remain leaf classes independent of features')
        ->expect('App\Features\Auth\Exceptions')
        ->not->toUse('App\Features')
        ->group('architecture');
}

foreach ($featureNames as $featureName) {
    $forbiddenTargets = [];

    foreach ($featureNames as $otherFeature) {
        if ($otherFeature === $featureName) {
            continue;
        }

        foreach (['Controllers', 'Requests', 'Policies'] as $boundaryLayer) {
            $forbiddenTargets[] = "App\\Features\\{$otherFeature}\\{$boundaryLayer}";
        }
    }

    if ($forbiddenTargets !== []) {
        arch("{$featureName} feature does not import another feature HTTP or policy layer")
            ->expect("App\\Features\\{$featureName}")
            ->not->toUse($forbiddenTargets)
            ->group('architecture');
    }
}

$controllerNamespaces = [
    'App\Shared\Controllers',
    ...$featureLayerNamespaces($appPath, $featureNames, 'Controllers'),
];

arch('controllers follow naming suffix and stay thin without direct DB facade usage')
    ->expect($controllerNamespaces)
    ->toHaveSuffix('Controller')
    ->not->toUse('Illuminate\Support\Facades\DB')
    ->group('architecture');

$modelNamespaces = $featureLayerNamespaces($appPath, $featureNames, 'Models');
$httpAndResourceTargets = [
    'App\Shared\Controllers',
    ...$featureLayerNamespaces($appPath, $featureNames, 'Controllers'),
    ...$featureLayerNamespaces($appPath, $featureNames, 'Requests'),
    ...$featureLayerNamespaces($appPath, $featureNames, 'Resources'),
];

if ($modelNamespaces !== []) {
    arch('feature models extend Eloquent Model and do not depend on HTTP or resource layers')
        ->expect($modelNamespaces)
        ->toExtend(Model::class)
        ->not->toUse($httpAndResourceTargets)
        ->group('architecture');
}

// RoleName and PermissionName are ratified baseline RBAC catalogs pending 001-bayan-qa-mvp T042+ consumers.
$enumNamespaces = [
    'App\Shared\Enums',
    ...$featureLayerNamespaces($appPath, $featureNames, 'Enums'),
];

$upperLayerTargetsForEnums = [
    ...$httpAndResourceTargets,
    ...$modelNamespaces,
    ...$featureLayerNamespaces($appPath, $featureNames, 'Actions'),
    ...$featureLayerNamespaces($appPath, $featureNames, 'Services'),
];

arch('enums are backed enums, use HasLocalizedEnum, and do not depend on upper application layers')
    ->expect($enumNamespaces)
    ->toBeEnums()
    ->toImplement(BackedEnum::class)
    ->toUseTrait(HasLocalizedEnum::class)
    ->not->toUse($upperLayerTargetsForEnums)
    ->group('architecture');

$requestNamespaces = $featureLayerNamespaces($appPath, $featureNames, 'Requests');

if ($requestNamespaces !== []) {
    arch('feature requests extend FormRequest, end with Request, and define rules')
        ->expect($requestNamespaces)
        ->toExtend(FormRequest::class)
        ->toHaveSuffix('Request')
        ->toHaveMethod('rules')
        ->group('architecture');
}

$actionNamespaces = $featureLayerNamespaces($appPath, $featureNames, 'Actions');
$controllerAndRequestTargets = [
    'App\Shared\Controllers',
    ...$featureLayerNamespaces($appPath, $featureNames, 'Controllers'),
    ...$featureLayerNamespaces($appPath, $featureNames, 'Requests'),
];

if ($actionNamespaces !== []) {
    arch('feature actions do not depend on controllers or requests')
        ->expect($actionNamespaces)
        ->not->toUse($controllerAndRequestTargets)
        ->group('architecture');
}

arch('service providers live exclusively in App\Providers')
    ->expect(['App\Features', 'App\Shared'])
    ->not->toExtend(ServiceProvider::class)
    ->group('architecture');

arch('translation service and its consumers do not use service locator helpers')
    ->expect(['app', 'resolve'])
    ->not->toBeUsedIn([
        'App\Shared\Localization\TranslationService',
        'App\Shared\Middleware\EnsureUserIsActive',
        'App\Features\Auth\Controllers\SecurityController',
        'App\Features\Users\Controllers\ProfileController',
        'App\Features\Versioning\Notifications',
        'App\Features\Answers\Exceptions',
        'App\Features\Auth\Exceptions',
        'App\Features\Categories\Exceptions',
        'App\Features\Languages\Exceptions',
        'App\Features\Questions\Exceptions',
        'App\Features\Versioning\Exceptions',
    ])
    ->group('architecture');

$dtoNamespaces = $featureLayerNamespaces($appPath, $featureNames, 'DTOs');

if ($dtoNamespaces !== []) {
    arch('feature DTOs are final readonly classes independent of HTTP and resource layers')
        ->expect($dtoNamespaces)
        ->classes()
        ->toBeFinal()
        ->toBeReadonly()
        ->not->toUse([
            ...$httpAndResourceTargets,
            ...$featureLayerNamespaces($appPath, $featureNames, 'Policies'),
        ])
        ->group('architecture');
}

$policyNamespaces = $featureLayerNamespaces($appPath, $featureNames, 'Policies');

if ($policyNamespaces !== []) {
    arch('feature policies end with Policy, are final, and avoid HTTP, resource, and DB facade coupling')
        ->expect($policyNamespaces)
        ->classes()
        ->toBeFinal()
        ->toHaveSuffix('Policy')
        ->not->toUse([
            ...$httpAndResourceTargets,
            'Illuminate\Support\Facades\DB',
        ])
        ->group('architecture');
}

$resourceNamespaces = $featureLayerNamespaces($appPath, $featureNames, 'Resources');

if ($resourceNamespaces !== []) {
    arch('feature resources extend JsonResource, end with Resource, and do not depend on controllers, requests, policies, actions, or DB facade')
        ->expect($resourceNamespaces)
        ->classes()
        ->toExtend(JsonResource::class)
        ->toHaveSuffix('Resource')
        ->not->toUse([
            ...$controllerAndRequestTargets,
            ...$policyNamespaces,
            ...$actionNamespaces,
            'Illuminate\Support\Facades\DB',
        ])
        ->group('architecture');
}

$ruleNamespaces = $featureLayerNamespaces($appPath, $featureNames, 'Rules');

if ($ruleNamespaces !== []) {
    arch('feature validation rules implement ValidationRule and remain independent of controllers, requests, and resources')
        ->expect($ruleNamespaces)
        ->classes()
        ->toImplement(ValidationRule::class)
        ->not->toUse($httpAndResourceTargets)
        ->group('architecture');
}

$exceptionNamespaces = $featureLayerNamespaces($appPath, $featureNames, 'Exceptions');

if ($exceptionNamespaces !== []) {
    arch('feature domain exceptions are final and extend DomainHttpException')
        ->expect($exceptionNamespaces)
        ->classes()
        ->toBeFinal()
        ->toExtend(DomainHttpException::class)
        ->group('architecture');
}

if ($modelNamespaces !== []) {
    arch('feature models remain free of business actions, services, and authorization policies')
        ->expect($modelNamespaces)
        ->not->toUse([
            ...$actionNamespaces,
            ...$featureLayerNamespaces($appPath, $featureNames, 'Services'),
            ...$policyNamespaces,
        ])
        ->group('architecture');
}

test('features contain zero speculative Repositories or Contracts anti-bloat directories (Principle I)', function () use ($appPath, $featureNames): void {
    $speculativeDirectories = [];

    foreach ($featureNames as $featureName) {
        foreach (['Repositories', 'Contracts', 'Interfaces'] as $forbiddenSubdir) {
            $candidate = "{$appPath}/Features/{$featureName}/{$forbiddenSubdir}";
            if (is_dir($candidate)) {
                $speculativeDirectories[] = "app/Features/{$featureName}/{$forbiddenSubdir}";
            }
        }
    }

    expect($speculativeDirectories)->toBe([]);
})->group('architecture');

test('all domain enums enforce strict TitleCase case names and controllers/classes obey Principle I & II boundaries', function () use ($appPath): void {
    $titleCaseViolations = [];
    $emptyConstructorViolations = [];
    $oversizedControllers = [];

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($appPath, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if (! $file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }

        $pathname = $file->getPathname();
        $relativePath = 'app/'.substr($pathname, strlen($appPath) + 1);
        $contents = (string) file_get_contents($pathname);

        if (str_contains($relativePath, '/Controllers/')) {
            $lineCount = substr_count($contents, "\n") + 1;
            if ($lineCount > 200) {
                $oversizedControllers[] = "{$relativePath} ({$lineCount} lines)";
            }
        }

        if (preg_match('/namespace\s+([^;]+);/', $contents, $nsMatch) !== 1) {
            continue;
        }

        $fqcn = $nsMatch[1].'\\'.basename($pathname, '.php');

        if (! class_exists($fqcn) && ! enum_exists($fqcn)) {
            continue;
        }

        $reflection = new ReflectionClass($fqcn);
        $constructor = $reflection->getConstructor();

        if (
            $constructor !== null
            && $constructor->getDeclaringClass()->getName() === $fqcn
            && $constructor->isPublic()
            && $constructor->getNumberOfParameters() === 0
        ) {
            $emptyConstructorViolations[] = $fqcn;
        }

        if (enum_exists($fqcn) && $fqcn !== RateLimiterType::class) {
            $enumReflection = new ReflectionEnum($fqcn);

            foreach ($enumReflection->getCases() as $case) {
                if (preg_match('/^[A-Z][a-z0-9]+(?:[A-Z][a-z0-9]+)*$/', $case->getName()) !== 1) {
                    $titleCaseViolations[] = "{$fqcn}::{$case->getName()}";
                }
            }
        }
    }

    expect($titleCaseViolations)->toBe([])
        ->and($emptyConstructorViolations)->toBe([])
        ->and($oversizedControllers)->toBe([]);
})->group('architecture');
