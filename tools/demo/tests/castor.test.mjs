import assert from 'node:assert/strict';
import { test } from 'node:test';

import createPhp from '../public/build/php-web.mjs';
import { CastorRunner, splitWords } from '../public/castor.mjs';

const castor = new CastorRunner(() => createPhp());
const sample = await castor.sample();

async function run(code, ...args) {
    const { exitCode, stdout, stderr } = await castor.run(code, ['--no-interaction', ...args]);

    return { exitCode, stderr, stdout: stdout.replace(/\x1b\[[\d;]*m/g, '') };
}

test('it lists the tasks of the sample', async () => {
    const { exitCode, stdout, stderr } = await run(sample, 'list');

    assert.equal(exitCode, 0);
    assert.equal(stderr, '');
    for (const task of ['deploy', 'hello', 'qa:all', 'start']) {
        assert.match(stdout, new RegExp(`^  ${task} `, 'm'));
    }
});

test('it captures the output of a simulated process', async () => {
    const { stdout } = await run(sample, 'hello', 'Ada', '--shout');

    assert.match(stdout, /HELLO ADA, FROM WEBASSEMBLY!/);
});

test('it runs simulated processes', async () => {
    const { exitCode, stdout } = await run(sample, 'start');

    assert.equal(exitCode, 0);
    assert.match(stdout, /Generating autoload files[\s\S]+Container web[\s\S]+The project is ready/);
});

test('it runs named jobs with parallel()', async () => {
    const { exitCode, stdout, stderr } = await run(sample, 'qa:all');

    assert.equal(exitCode, 0, stdout + stderr);
    assert.match(stdout, /42 tests/);
});

test('it uses the context asked for', async () => {
    assert.match((await run(sample, 'deploy')).stdout, /staging\.example\.com/);
    assert.match((await run(sample, 'deploy', '--context=production')).stdout, /www\.example\.com/);
});

test('it fails when a process is not simulated', async () => {
    const { exitCode, stderr } = await run(`<?php
        define('CASTOR_USE_CHDIR', true);
        #[Castor\\Attribute\\AsTask]
        function fail(): void { Castor\\run('echo before && ruby -v || nope'); }
    `, 'fail');

    assert.equal(exitCode, 1);
    assert.match(stderr, /ruby: not simulated in this demo[\s\S]+nope: not simulated in this demo[\s\S]+exit code 127/);
});

test('it gives the output of a simulated process to a callback', async () => {
    const { exitCode, stdout } = await run(`<?php
        define('CASTOR_USE_CHDIR', true);
        #[Castor\\Attribute\\AsTask]
        function show(): void { Castor\\run(['ls'], callback: fn (string $type, string $bytes) => Castor\\io()->write("<{$bytes}>")); }
    `, 'show');

    assert.equal(exitCode, 0);
    assert.match(stdout, /<castor\.php\n>/);
});

test('it runs a castor.php changed right after a run', async () => {
    const code = (text) => `<?php
        define('CASTOR_USE_CHDIR', true);
        #[Castor\\Attribute\\AsTask]
        function show(): void { Castor\\io()->write('${text}'); }
    `;

    assert.equal((await run(code('one'), 'show')).stdout, 'one');
    assert.equal((await run(code('two'), 'show')).stdout, 'two');
});

test('it completes the tasks, and their options', async () => {
    assert.deepEqual(await castor.complete(sample, ['castor', 'he']), ['help', 'hello']);
    assert.ok((await castor.complete(sample, ['castor', 'hello', '--'])).includes('--shout'));
});

test('it finds the files of Castor that are not PHP', async () => {
    const { exitCode, stdout } = await run(sample, 'completion', 'bash');

    assert.equal(exitCode, 0);
    assert.match(stdout, /_sf_castor/);
});

test('it splits a command line as a shell does', () => {
    assert.deepEqual(splitWords(`castor hello "Ada  L" it\\'s 'a b'`), ['castor', 'hello', 'Ada  L', "it's", 'a b']);
    assert.deepEqual(splitWords('castor  '), ['castor', '']);
});
