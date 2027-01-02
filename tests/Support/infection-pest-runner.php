#!/usr/bin/env php
<?php

declare(strict_types=1);

use Pest\Contracts\Restarter;
use Pest\Kernel;
use Pest\Panic;
use Pest\Support\ComposerProject;
use Pest\Support\Container;
use Pest\TestSuite;
use PHPUnit\Runner\Version;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;

$argvList = $_SERVER['argv'] ?? [];

if (in_array('--version', $argvList, true)) {
    require __DIR__.'/../../vendor/autoload.php';
    fwrite(
        STDOUT,
        sprintf("PHPUnit %s by Sebastian Bergmann and contributors.\n", Version::id()),
    );
    exit(0);
}

$configXmlPath = null;
foreach ($argvList as $index => $arg) {
    if (! is_string($arg)) {
        continue;
    }

    if ($arg === '--configuration' || $arg === '-c') {
        $candidate = $argvList[$index + 1] ?? null;
        if (is_string($candidate)) {
            $configXmlPath = $candidate;
        }
    } elseif (str_starts_with($arg, '--configuration=')) {
        $configXmlPath = substr($arg, strlen('--configuration='));
    }
}

$isMutantRun = false;
if ($configXmlPath !== null && is_file($configXmlPath)) {
    $xmlContent = (string) file_get_contents($configXmlPath);
    if (preg_match('/\bbootstrap="([^"]*interceptor\.autoload\.[^"]+\.php)"/', $xmlContent, $matches) === 1) {
        $interceptorFile = $matches[1];
        if (is_file($interceptorFile)) {
            $isMutantRun = true;
            require_once $interceptorFile;
        }
    }
}

foreach ($argvList as $arg) {
    if (is_string($arg) && str_starts_with($arg, '--log-junit=')) {
        $junitPath = substr($arg, strlen('--log-junit='));
        $projectRoot = realpath(__DIR__.'/../..') ?: dirname(__DIR__, 2);

        register_shutdown_function(static function () use ($junitPath, $projectRoot): void {
            if (! is_file($junitPath)) {
                return;
            }

            $xml = (string) file_get_contents($junitPath);
            $xml = preg_replace_callback(
                '/\bfile="([^"]+\.php)(?:::[^"]*)?"/',
                static function (array $matches) use ($projectRoot): string {
                    $path = $matches[1];
                    $fullPath = str_starts_with($path, '/') ? $path : $projectRoot.'/'.$path;

                    return 'file="'.$fullPath.'"';
                },
                $xml,
            ) ?? $xml;

            $xml = preg_replace(
                [
                    '/\b(name|class)="Tests\\\\/',
                    '/\bclassname="Tests\./',
                ],
                [
                    '$1="P\\Tests\\',
                    'classname="P.Tests.',
                ],
                $xml,
            ) ?? $xml;

            file_put_contents($junitPath, $xml);
        });
    }
}

$autoloadPath = dirname(__DIR__, 2).'/vendor/autoload.php';
require_once $autoloadPath;

$_SERVER['COLLISION_PRINTER'] = 'DefaultPrinter';
$GLOBALS['_composer_autoload_path'] = $autoloadPath;
$GLOBALS['_composer_bin_dir'] ??= dirname($autoloadPath).'/bin';

$rootPath = ComposerProject::rootPath($autoloadPath);
$input = new ArgvInput;
$testSuite = TestSuite::getInstance(
    $rootPath,
    $input->getParameterOption('--test-directory', 'tests'),
);
$isDecorated = $input->getParameterOption('--colors', 'always') !== 'never';
$output = new ConsoleOutput(ConsoleOutput::VERBOSITY_NORMAL, $isDecorated);

try {
    $kernel = Kernel::boot($testSuite, $input, $output);
    $container = Container::getInstance();

    foreach (Kernel::RESTARTERS as $restarterClass) {
        $restarter = $container->get($restarterClass);
        assert($restarter instanceof Restarter);
        $restarter->maybeRestart($rootPath, $argvList);
    }

    $result = $kernel->handle($argvList, $argvList);
    $kernel->terminate();
} catch (Throwable $exception) {
    Panic::with($exception);
}

if ($isMutantRun && $result === 0) {
    fwrite(STDOUT, "\nOK (passed)\n");
}

exit($result);
