<?php

namespace Castor\Demo;

/**
 * What the processes run by Castor do in the demo: a few commands of a shell on
 * the files of the page, and the output of some development tools.
 */
final class Shell
{
    private const TOOLS = [
        'composer install' => <<<'TXT'
            Installing dependencies from lock file (including require-dev)
            Package operations: 3 installs, 0 updates, 0 removals
              - Installing psr/log (3.0.2): Extracting archive
              - Installing symfony/console (v8.2.2): Extracting archive
              - Installing symfony/process (v8.2.2): Extracting archive
            Generating autoload files
            TXT,
        'docker compose up' => <<<'TXT'
             ✔ Network project_default  Created
             ✔ Container database       Started
             ✔ Container web            Started
            TXT,
        'php-cs-fixer' => 'Found 0 of 42 files that can be fixed in 0.128 seconds',
        'phpstan' => ' [OK] No errors',
        'phpunit' => 'OK (42 tests, 128 assertions)',
    ];

    public private(set) string $output = '';
    public private(set) string $errorOutput = '';

    /**
     * @param array<string, string> $environment
     */
    public function __construct(
        private string $directory,
        private array $environment,
    ) {
    }

    /**
     * Commands separated by "&&", "||", ";" or a new line, with quotes and
     * variables. No pipe, no redirection.
     */
    public function runScript(string $script): int
    {
        $exitCode = 0;
        $operator = ';';
        $words = [];
        foreach ([...$this->tokenize($script), ['operator', ';']] as [$type, $value]) {
            if ('word' === $type) {
                $words[] = $value;

                continue;
            }
            if (!\in_array($value, ['&&', '||', ';', "\n"], true)) {
                $this->errorOutput .= "sh: \"{$value}\" is not simulated in this demo\n";

                return 2;
            }

            $skipped = ('&&' === $operator && 0 !== $exitCode) || ('||' === $operator && 0 === $exitCode);
            if ($words && !$skipped) {
                if ('exit' === $words[0]) {
                    return (int) ($words[1] ?? $exitCode);
                }
                $exitCode = $this->runCommand($words);
            }
            $operator = $value;
            $words = [];
        }

        return $exitCode;
    }

    /**
     * @param non-empty-list<string> $command
     */
    public function runCommand(array $command): int
    {
        while (preg_match('/^(\w+)=(.*)$/s', $command[0] ?? '', $matches)) {
            $this->environment[$matches[1]] = $matches[2];
            array_shift($command);
        }
        if (!$command) {
            return 0;
        }

        $name = basename($command[0]);
        $arguments = \array_slice($command, 1);
        $files = array_values(array_filter($arguments, static fn (string $argument): bool => !str_starts_with($argument, '-')));

        return match ($name) {
            'cat' => $this->cat($files),
            'cd' => $this->cd($files[0] ?? $this->environment['HOME']),
            'date' => $this->write(date(str_starts_with($arguments[0] ?? '', '+') ? $this->dateFormat(substr($arguments[0], 1)) : 'D M j H:i:s T Y')),
            'echo' => $this->echo($arguments),
            'env' => $this->write(implode("\n", array_map(static fn (string $name, string $value): string => "{$name}={$value}", array_keys($this->environment), $this->environment))),
            'false' => 1,
            'hostname' => $this->write('demo'),
            'ls' => $this->ls($files[0] ?? '.'),
            'pwd' => $this->write($this->directory),
            // The page shows the output once the task is done
            'sleep', 'true' => 0,
            'uname' => $this->write('WebAssembly'),
            'whoami' => $this->write($this->environment['USER']),
            default => $this->tool($name, $arguments),
        };
    }

    private function tool(string $name, array $arguments): int
    {
        $line = implode(' ', [$name, ...$arguments]);
        foreach (self::TOOLS as $tool => $output) {
            if ($line === $tool || str_starts_with($line, "{$tool} ")) {
                return $this->write($output);
            }
        }

        $this->errorOutput .= "sh: {$name}: not simulated in this demo\n";

        return 127;
    }

    private function cat(array $files): int
    {
        $exitCode = 0;
        foreach ($files as $file) {
            if (is_file($path = $this->path($file))) {
                $this->output .= file_get_contents($path);
            } else {
                $this->errorOutput .= "cat: {$file}: No such file or directory\n";
                $exitCode = 1;
            }
        }

        return $exitCode;
    }

    private function cd(string $directory): int
    {
        if (!is_dir($path = $this->path($directory))) {
            $this->errorOutput .= "cd: {$directory}: No such file or directory\n";

            return 1;
        }
        $this->directory = realpath($path);

        return 0;
    }

    private function dateFormat(string $format): string
    {
        return strtr($format, ['%Y' => 'Y', '%m' => 'm', '%d' => 'd', '%H' => 'H', '%M' => 'i', '%S' => 's', '%F' => 'Y-m-d', '%T' => 'H:i:s', '%s' => 'U']);
    }

    private function echo(array $arguments): int
    {
        if ('-n' === ($arguments[0] ?? null)) {
            $this->output .= implode(' ', \array_slice($arguments, 1));

            return 0;
        }

        return $this->write(implode(' ', $arguments));
    }

    private function ls(string $directory): int
    {
        $path = $this->path($directory);
        if (!file_exists($path)) {
            $this->errorOutput .= "ls: cannot access '{$directory}': No such file or directory\n";

            return 2;
        }
        $files = is_dir($path) ? array_diff(scandir($path), ['.', '..']) : [$directory];
        $files = array_filter($files, static fn (string $file): bool => !str_starts_with($file, '.'));

        return $files ? $this->write(implode("\n", $files)) : 0;
    }

    private function path(string $path): string
    {
        return str_starts_with($path, '/') ? $path : "{$this->directory}/{$path}";
    }

    private function write(string $line): int
    {
        $this->output .= "{$line}\n";

        return 0;
    }

    /**
     * @return list<array{'operator'|'word', string}>
     */
    private function tokenize(string $script): array
    {
        $tokens = [];
        $word = null;
        preg_match_all('/\'[^\']*\'|"(?:\\\.|[^"\\\])*"|\\\.|&&|\|\||[;|&<>\n]|[ \t]+|[^\s\'"\\\;|&<>]+|./s', $script, $matches);
        foreach ($matches[0] as $part) {
            if ('' === trim($part, " \t") || preg_match('/^(&&|\|\||[;|&<>\n])$/', $part)) {
                if (null !== $word) {
                    $tokens[] = ['word', $word];
                    $word = null;
                }
                if ('' !== trim($part, " \t")) {
                    $tokens[] = ['operator', $part];
                }

                continue;
            }

            $word .= match ($part[0]) {
                '\'' => substr($part, 1, -1),
                '"' => $this->expand(preg_replace('/\\\(["\\\])/', '$1', substr($part, 1, -1))),
                '\\' => substr($part, 1),
                default => $this->expand($part),
            };
        }
        if (null !== $word) {
            $tokens[] = ['word', $word];
        }

        return $tokens;
    }

    private function expand(string $text): string
    {
        return preg_replace_callback('/\$(?:\{(\w+)\}|(\w+))/', fn (array $matches): string => $this->environment[$matches[2] ?? $matches[1]] ?? '', $text);
    }
}
