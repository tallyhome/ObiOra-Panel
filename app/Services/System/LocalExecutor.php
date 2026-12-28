<?php

declare(strict_types=1);

namespace App\Services\System;

use App\Contracts\SystemExecutorInterface;
use App\DTOs\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use InvalidArgumentException;
use Throwable;

final class LocalExecutor implements SystemExecutorInterface
{
    public function run(string $command, array $options = []): ProcessResult
    {
        $timeout = (int) ($options['timeout'] ?? 120);
        $start = microtime(true);
        $onTick = $options['on_tick'] ?? null;

        if (isset($options['argv']) && is_array($options['argv']) && $options['argv'] !== []) {
            /** @var list<string> $argv */
            $argv = array_values($options['argv']);
            $loggedCommand = implode(' ', array_map(static fn (string $part): string => escapeshellarg($part), $argv));
            $invocation = $argv;
        } else {
            $loggedCommand = $command;
            $invocation = $command;
        }

        $result = is_callable($onTick)
            ? $this->runTicking($invocation, $timeout, $onTick, $start)
            : $this->runBlocking($invocation, $timeout, $start);

        Log::channel('provisioning')->info('Command executed', [
            'command' => $loggedCommand,
            'exit_code' => $result->exitCode,
            'duration' => $result->duration,
        ]);

        return $result;
    }

    /**
     * @param  list<string>|string  $invocation
     */
    private function runBlocking(array|string $invocation, int $timeout, float $start): ProcessResult
    {
        $result = Process::timeout($timeout)->run($invocation);

        return new ProcessResult(
            successful: $result->successful(),
            exitCode: (int) $result->exitCode(),
            output: $result->output(),
            errorOutput: $result->errorOutput(),
            duration: microtime(true) - $start,
        );
    }

    /**
     * Lit les sorties pendant l'exécution pour éviter un pipe plein,
     * et prévient l'appelant tant que le processus tourne.
     *
     * @param  list<string>|string  $invocation
     * @param  callable(float, string, string): void  $onTick
     */
    private function runTicking(array|string $invocation, int $timeout, callable $onTick, float $start): ProcessResult
    {
        $invoked = Process::timeout($timeout)->start($invocation);

        try {
            while ($invoked->running()) {
                $this->safeTick($onTick, microtime(true) - $start, $invoked->latestOutput(), $invoked->latestErrorOutput());
                $until = microtime(true) + 1.5;
                while ($invoked->running() && microtime(true) < $until) {
                    $invoked->latestOutput();
                    $invoked->latestErrorOutput();
                    usleep(200_000);
                    $invoked->ensureNotTimedOut();
                }
            }

            $finished = $invoked->wait();
        } catch (ProcessTimedOutException $e) {
            try {
                $invoked->stop(3);
            } catch (Throwable) {
            }

            return new ProcessResult(
                successful: false,
                exitCode: 124,
                output: $e->result->output(),
                errorOutput: trim('Délai dépassé après '.$timeout.'s. '.$e->result->errorOutput()),
                duration: microtime(true) - $start,
            );
        } catch (Throwable $e) {
            try {
                $invoked->stop(3);
            } catch (Throwable) {
            }

            return ProcessResult::failure($e->getMessage(), 1, '', microtime(true) - $start);
        }

        return new ProcessResult(
            successful: $finished->successful(),
            exitCode: (int) $finished->exitCode(),
            output: $finished->output(),
            errorOutput: $finished->errorOutput(),
            duration: microtime(true) - $start,
        );
    }

    /**
     * @param  callable(float, string, string): void  $onTick
     */
    private function safeTick(callable $onTick, float $elapsed, string $stdout, string $stderr): void
    {
        try {
            $onTick($elapsed, $stdout, $stderr);
        } catch (Throwable $e) {
            Log::warning('Process tick callback failed', ['message' => $e->getMessage()]);
        }
    }

    public function runScript(string $path, array $args = []): ProcessResult
    {
        if (! is_file($path)) {
            throw new InvalidArgumentException("Script not found: {$path}");
        }

        $escapedArgs = implode(' ', array_map('escapeshellarg', $args));

        return $this->run("bash ".escapeshellarg($path)." {$escapedArgs}");
    }

    public function runAsUser(string $user, string $command, array $options = []): ProcessResult
    {
        return $this->run("sudo -u ".escapeshellarg($user)." {$command}", $options);
    }
}
