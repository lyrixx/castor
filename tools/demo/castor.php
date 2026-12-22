<?php

namespace castor\demo;

use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;
use PhpWasm\Opcache;
use PhpWasm\Stack;
use PhpWasm\Target;
use Symfony\Component\Console\Input\InputOption;

use function Castor\context;
use function Castor\finder;
use function Castor\fs;
use function Castor\io;
use function Castor\run;
use function Castor\serve_php;
use function PhpWasm\check_stack;
use function PhpWasm\test_page;

#[AsTask(description: 'Build the online demo: Castor in PHP compiled to WebAssembly, and its page')]
function build(
    #[AsOption(description: 'Given to "docker buildx bake --set", for a cache', mode: InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY)]
    array $set = [],
): void {
    io()->title('Building the online demo');

    load_builder();
    if (!is_dir(__DIR__ . '/node_modules')) {
        run(['npm', 'ci', '--ignore-scripts', '--no-audit', '--no-fund'], context: context()->withWorkingDirectory(__DIR__));
    }

    embed();
    \PhpWasm\build([stack()], $set);

    $build = __DIR__ . '/public/build';
    foreach (['addon-fit/lib/addon-fit.mjs', 'xterm/css/xterm.css', 'xterm/lib/xterm.mjs'] as $file) {
        fs()->copy(__DIR__ . "/node_modules/@xterm/{$file}", $build . '/' . basename($file), true);
    }
    fs()->copy(__DIR__ . '/../../doc/assets/logo_CASTOR_mascot.svg', "{$build}/logo.svg", true);

    io()->success('The demo is built, run "castor castor:demo:serve" to try it.');
}

#[AsTask(description: 'Check that Castor works in what is built, from node')]
function check(): void
{
    io()->title('Checking the online demo');

    build_if_missing();
    check_stack(stack());
    test_page(__DIR__ . '/tests/castor.test.mjs');
}

#[AsTask(description: 'Serve the online demo on 127.0.0.1')]
function serve(): void
{
    build_if_missing();

    $server = serve_php(__DIR__ . '/public');
    io()->success("The demo is on {$server->url}, CTRL+C stops it.");
    $server->wait();
}

function build_if_missing(): void
{
    load_builder();
    if (!is_file(stack()->artifact(Target::Web, 'wasm'))) {
        build();
    }
}

function load_builder(): void
{
    if (!is_file(__DIR__ . '/vendor/autoload.php')) {
        run(['composer', 'install'], context: context()->withWorkingDirectory(__DIR__));
    }

    require_once __DIR__ . '/vendor/autoload.php';
}

function stack(): Stack
{
    return Stack::named('castor-demo')
        ->php('8.6.0')
        ->extensions('ctype', 'filter', 'mbstring', 'tokenizer')
        ->embed(__DIR__ . '/build/embed', at: '/app')
        ->opcache(Opcache::Runtime)
        ->targets(Target::Web)
        ->outputDir(__DIR__ . '/public/build')
    ;
}

/**
 * What PHP runs: the files of app/, the project of the page, and Castor without
 * its dev dependencies.
 */
function embed(): void
{
    $root = __DIR__ . '/../..';
    $embed = __DIR__ . '/build/embed';
    $castor = "{$embed}/castor";

    fs()->remove($embed);
    fs()->mirror(__DIR__ . '/app', $embed);
    fs()->mirror(__DIR__ . '/project', "{$embed}/project");
    fs()->mirror("{$root}/src", "{$castor}/src");
    foreach (['bin/castor', 'composer.json', 'composer.lock'] as $file) {
        fs()->copy("{$root}/{$file}", "{$castor}/{$file}");
    }

    $replaced = 0;
    foreach (finder()->files()->in("{$castor}/src")->name('*.php')->contains('\Fiber') as $file) {
        // See app/src/Fiber.php
        fs()->dumpFile($file->getPathname(), str_replace('\Fiber', '\Castor\Demo\Fiber', $file->getContents(), $count));
        $replaced += $count;
    }
    if (0 === $replaced) {
        throw new \LogicException('Castor does not use \Fiber anymore: the demo does not have to replace it.');
    }

    run(['composer', 'install', '--no-dev', '--no-scripts', '--classmap-authoritative'], context: context()->withWorkingDirectory($castor));

    // The page downloads all of it: only the PHP files, and the other ones that
    // Castor reads. bin/castor is PHP, Symfony looks for composer.json and
    // installed.json to find the root of the project, and its vendors
    fs()->remove(
        finder()->files()->in($castor)->ignoreDotFiles(false)
            ->notName(['*.php', 'completion.*', '*.flf'])
            ->notPath(['{^bin/castor$}', '{^composer\.json$}', '{^vendor/composer/installed\.json$}'])
    );
}
