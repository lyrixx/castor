<?php

\define('CASTOR_USE_CHDIR', true);

use Castor\Attribute\AsContext;
use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;
use Castor\Context;

use function Castor\capture;
use function Castor\io;
use function Castor\parallel;
use function Castor\run;
use function Castor\variable;

#[AsTask(description: 'Says hello')]
function hello(
    string $name,
    #[AsOption(description: 'Say it louder')]
    bool $shout = false,
): void {
    $message = "Hello {$name}, from " . capture('uname') . '!';

    io()->success($shout ? strtoupper($message) : $message);
}

#[AsTask(description: 'Installs and starts the project')]
function start(): void
{
    io()->title('Starting the project');

    run(['composer', 'install']);
    run('docker compose up -d');

    io()->success('The project is ready.');
}

#[AsTask(namespace: 'qa', description: 'Runs all the checks, in parallel')]
function all(): void
{
    parallel(
        cs: static fn () => run('vendor/bin/php-cs-fixer check'),
        phpstan: static fn () => run('vendor/bin/phpstan analyse'),
        phpunit: static fn () => run('vendor/bin/phpunit'),
    );
}

#[AsTask(description: 'Deploys the project, try it with --context=production')]
function deploy(): void
{
    io()->writeln('Deploying to <info>' . variable('server') . '</info>');
}

#[AsContext(default: true)]
function staging(): Context
{
    return new Context(['server' => 'staging.example.com']);
}

#[AsContext]
function production(): Context
{
    return new Context(['server' => 'www.example.com']);
}
