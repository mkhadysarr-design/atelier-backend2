<?php

namespace App\Console\Commands;

use Illuminate\Foundation\Console\ServeCommand as LaravelServeCommand;
use Symfony\Component\Process\Process;

class ServeCommand extends LaravelServeCommand
{
    protected bool $browserOpened = false;

    protected string $startupOutput = '';

    protected function handleProcessOutput()
    {
        $handleOutput = parent::handleProcessOutput();

        return function ($type, $buffer) use ($handleOutput): void {
            $handleOutput($type, $buffer);

            if (PHP_OS_FAMILY !== 'Windows' || $this->browserOpened) {
                return;
            }

            $this->startupOutput .= $buffer;

            if (! str_contains($this->startupOutput, 'Development Server (http')) {
                return;
            }

            $this->browserOpened = true;
            $host = trim($this->host(), '[]');

            if (in_array($host, ['0.0.0.0', '::'], true)) {
                $host = '127.0.0.1';
            }

            if (! filter_var($host, FILTER_VALIDATE_IP) &&
                preg_match('/\A[a-zA-Z0-9.-]+\z/', $host) !== 1) {
                $this->components->error('Could not determine a safe URL to open in the browser.');

                return;
            }

            if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                $host = '['.$host.']';
            }

            $url = sprintf('http://%s:%d', $host, $this->port());
            $process = Process::fromShellCommandline('start "" '.$url);
            $exitCode = $process->run();

            if ($exitCode !== 0) {
                $this->components->error('Could not open the browser automatically.');
            }
        };
    }
}
