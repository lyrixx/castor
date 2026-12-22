<?php

// PHP can not start a process in WebAssembly. Symfony Process calls these
// functions without a leading backslash: the ones of its namespace come first.

namespace Symfony\Component\Process {
    use Castor\Demo\Shell;

    function proc_open(string|array $command, array $descriptors, ?array &$pipes, ?string $cwd = null, ?array $environment = null): object
    {
        $variables = [];
        foreach ($environment ?? [] as $pair) {
            [$name, $value] = explode('=', $pair, 2);
            $variables[$name] = $value;
        }

        $shell = new Shell($cwd ?? getcwd(), $variables);
        $exitCode = \is_array($command) ? $shell->runCommand($command) : $shell->runScript($command);

        $pipes = [];
        foreach ([1 => $shell->output, 2 => $shell->errorOutput] as $index => $content) {
            $descriptor = $descriptors[$index];
            if (\is_resource($descriptor)) {
                fwrite($descriptor, $content);
            } elseif (\in_array($descriptor[0], ['pipe', 'pty'], true)) {
                $pipes[$index] = fopen('php://memory', 'r+');
                fwrite($pipes[$index], $content);
                rewind($pipes[$index]);
            }
        }
        if (\is_array($descriptors[0]) && \in_array($descriptors[0][0], ['pipe', 'pty'], true)) {
            $pipes[0] = fopen('php://memory', 'r+');
        }

        return (object) ['exitCode' => $exitCode];
    }

    function proc_get_status(object $process): array
    {
        return [
            'command' => '',
            'pid' => 1,
            'running' => false,
            'signaled' => false,
            'stopped' => false,
            'exitcode' => $process->exitCode,
            'termsig' => 0,
            'stopsig' => 0,
        ];
    }

    function proc_close(object $process): int
    {
        return $process->exitCode;
    }

    function proc_terminate(object $process, int $signal = 15): bool
    {
        return true;
    }
}

namespace Symfony\Component\Process\Pipes {
    // The pipes are in memory, always ready
    function stream_select(?array &$read, ?array &$write, ?array &$except, ?int $seconds, ?int $microseconds = null): int
    {
        return \count($read ?? []) + \count($write ?? []);
    }
}
