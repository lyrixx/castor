<?php

// Runs Castor in PHP compiled to WebAssembly, as the "castor" command does:
//
//     run.php <columns> <rows> [<arguments of castor>...]

[, $columns, $rows] = $argv;
$arguments = \array_slice($argv, 3);

$_SERVER['argv'] = ['castor', ...$arguments];
$_SERVER['argc'] = \count($_SERVER['argv']);
$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_FILENAME'] = 'castor';

$environment = [
    'CASTOR_CACHE_DIR' => '/tmp/castor',
    'CASTOR_DISABLE_VERSION_CHECK' => '1',
    'CASTOR_GENERATE_STUBS' => '0',
    // No PTY: the simulated processes write on the output of Castor
    'CASTOR_STDIO_INHERITED' => '1',
    'COLUMNS' => $columns,
    'FORCE_COLOR' => '1',
    'HOME' => '/home/demo',
    'LINES' => $rows,
    'USER' => 'demo',
];
foreach ($environment as $name => $value) {
    putenv("{$name}={$value}");
    $_SERVER[$name] = $value;
}

// Only the php command defines them
\define('STDIN', fopen('php://stdin', 'r'));
\define('STDOUT', fopen('php://stdout', 'w'));
\define('STDERR', fopen('php://stderr', 'w'));

require __DIR__ . '/src/Fiber.php';
require __DIR__ . '/src/Shell.php';
require __DIR__ . '/src/process.php';

chdir('/project');

require __DIR__ . '/castor/bin/castor';
