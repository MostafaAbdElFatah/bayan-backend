<?php

declare(strict_types=1);

namespace Tests\Support;

use Pest\Browser\Contracts\PlaywrightServer;
use Pest\Browser\Playwright\Playwright;
use Pest\Browser\Playwright\Servers\AlreadyStartedPlaywrightServer;
use Pest\Browser\ServerManager;
use Pest\Browser\Support\Port;
use RuntimeException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/**
 * Playwright >= 1.66 exits `run-server` when stdin closes and requires `--unsafe`
 * for client launch options; keeps an open InputStream for the server lifetime
 * and closes it cleanly on teardown so no orphan Chromium processes remain.
 */
final class PlaywrightKeepAliveServer implements PlaywrightServer
{
    private ?Process $process = null;

    private ?InputStream $stdin = null;

    private bool $persistedStateFile = false;

    private ?string $boundHost = null;

    private ?int $boundPort = null;

    public function start(): void
    {
        if ($this->isRunning()) {
            return;
        }

        $this->boundHost = Playwright::host() ?? ServerManager::DEFAULT_HOST;
        $this->boundPort = Port::find();
        $this->stdin = new InputStream;

        $command = sprintf(
            'exec ./node_modules/.bin/playwright run-server --host %s --port %d --unsafe',
            $this->boundHost,
            $this->boundPort,
        );

        $this->process = Process::fromShellCommandline(
            $command,
            dirname(__DIR__, 2),
            ['APP_URL' => sprintf('http://%s:%d', $this->boundHost, $this->boundPort)],
        );
        $this->process->setInput($this->stdin);
        $this->process->setTimeout(0);
        $this->process->start();

        $this->process->waitUntil(
            static fn (string $type, string $output): bool => str_contains($output, 'Listening on'),
        );

        if (! $this->isRunning()) {
            throw new RuntimeException(sprintf(
                'Playwright server failed to stay alive: %s %s',
                $this->process->getOutput(),
                $this->process->getErrorOutput(),
            ));
        }

        AlreadyStartedPlaywrightServer::persist($this->boundHost, $this->boundPort);
        $this->persistedStateFile = true;
    }

    public function stop(): void
    {
        if ($this->stdin instanceof InputStream) {
            $this->stdin->close();
            $this->stdin = null;
        }

        if ($this->process instanceof Process && $this->isRunning()) {
            $this->process->stop(timeout: 2.0);
        }

        $this->process = null;

        if ($this->persistedStateFile) {
            AlreadyStartedPlaywrightServer::markAsStopped();
            $this->persistedStateFile = false;
        }
    }

    public function flush(): void {}

    public function url(): string
    {
        if (! $this->isRunning() || $this->boundHost === null || $this->boundPort === null) {
            throw new RuntimeException('Playwright server is not running.');
        }

        return sprintf('%s:%d', $this->boundHost, $this->boundPort);
    }

    private function isRunning(): bool
    {
        return $this->process instanceof Process && $this->process->isRunning();
    }
}
