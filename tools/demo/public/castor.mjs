// Runs Castor in PHP compiled to WebAssembly: what the page and its tests share.

const PROJECT_FILE = '/project/castor.php';

export class Interrupted extends Error {}

export class CastorRunner {
    #createPhp;
    #php;
    #interrupt;

    /**
     * @param createPhp createPhpInWorker() of php-web.mjs in the page, that
     *                  does not freeze while a task runs, createPhp() in node
     */
    constructor(createPhp) {
        this.#createPhp = createPhp;
        this.#php = this.#start();
    }

    /** The castor.php that the page starts with */
    async sample() {
        const php = await this.#php;

        return php.FS.readFile('/app/project/castor.php', { encoding: 'utf8' });
    }

    /**
     * @param {string[]} args the arguments of castor
     *
     * @return {Promise<{exitCode: number, stdout: string, stderr: string}>} rejected
     *         with Interrupted when interrupt() is called meanwhile
     */
    async run(code, args, { columns = 80, rows = 24 } = {}) {
        const interrupted = new Promise((_, reject) => {
            this.#interrupt = () => reject(new Interrupted());
        });

        try {
            return await Promise.race([interrupted, this.#run(code, args, columns, rows)]);
        } catch (error) {
            // Stuck in a loop, or aborted: its memory can not be used anymore
            const php = this.#php;
            this.#php = this.#start();
            php.then((stopped) => stopped.terminate?.(), () => {});

            throw error;
        } finally {
            this.#interrupt = undefined;
        }
    }

    /** What the last word of a command line can be */
    async complete(code, words) {
        const { exitCode, stdout } = await this.run(code, [
            '_complete', '--no-interaction', '--shell=zsh', '--api-version=1', `--current=${words.length - 1}`,
            ...words.map((word) => `--input=${word}`),
        ]);
        if (0 !== exitCode) {
            return [];
        }

        // Castor gives every value, the shells filter them
        return stdout.split('\n').map((line) => line.split('\t')[0]).filter((value) => '' !== value && value.startsWith(words.at(-1)));
    }

    interrupt() {
        this.#interrupt?.();
    }

    async #start() {
        const php = await this.#createPhp();
        for (const directory of ['/project', '/home/demo']) {
            await php.FS.mkdirTree(directory);
        }
        // Castor would run the processes through a shell that gives its size to
        // their PTY
        await php.FS.unlink('/dev/tty');

        return php;
    }

    async #run(code, args, columns, rows) {
        const php = await this.#php;
        await php.FS.writeFile(PROJECT_FILE, code);

        return php.runFile('/app/run.php', { args: [String(columns), String(rows), ...args] });
    }
}

/**
 * The words of a command line, as a shell splits them, with quotes and
 * backslashes. The last one is empty after a space: it is the one to complete.
 */
export function splitWords(line) {
    const words = [];
    let word = '';
    let quote = null;
    for (let i = 0; i < line.length; i++) {
        const character = line[i];
        if ('\\' === character && '\'' !== quote && i + 1 < line.length) {
            word += line[++i];
        } else if (null !== quote) {
            if (character === quote) {
                quote = null;
            } else {
                word += character;
            }
        } else if ('"' === character || '\'' === character) {
            quote = character;
        } else if (' ' === character) {
            words.push(word);
            word = '';
        } else {
            word += character;
        }
    }
    words.push(word);

    // Several spaces in a row do not make a word
    return words.filter((value, index) => '' !== value || index === words.length - 1);
}
