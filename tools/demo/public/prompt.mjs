import { Interrupted, splitWords } from './castor.mjs';

const PROMPT = '\x1b[33m$\x1b[0m ';

const HELP = [
    'Only Castor runs in this terminal:',
    '',
    '  castor                 lists the tasks of castor.php',
    '  castor <task> --help   shows the arguments of a task',
    '  clear                  clears the terminal',
];

/**
 * The command line of the terminal: xterm.js only gives the keys, and shows
 * what it is given.
 */
export class Prompt {
    #terminal;
    #castor;
    #code;
    #line = '';
    #cursor = 0;
    #history = [];
    #historyIndex = 0;
    #busy = true;
    // What is typed while a task runs, for the next command line
    #typedAhead = [];

    /** @param code returns the castor.php to run */
    constructor(terminal, castor, code) {
        this.#terminal = terminal;
        this.#castor = castor;
        this.#code = code;
        terminal.onData((data) => this.#read(data));
    }

    get busy() {
        return this.#busy;
    }

    /** Types a command, and runs it */
    async execute(line) {
        if (this.#busy) {
            return;
        }
        this.#replace(line);
        await this.#submit();
    }

    async open() {
        // The prompt is the start of a line, whatever the task wrote last
        await new Promise((resolve) => this.#terminal.write('', resolve));
        if (0 !== this.#terminal.buffer.active.cursorX) {
            this.#terminal.write('\r\n');
        }

        this.#busy = false;
        this.#line = '';
        this.#cursor = 0;
        this.#historyIndex = this.#history.length;
        this.#terminal.write(PROMPT);
    }

    #read(data) {
        if (this.#busy) {
            if (data.includes('\x03')) {
                this.#typedAhead = [];
                this.#castor.interrupt();
            } else {
                this.#typedAhead.push(data);
            }

            return;
        }

        switch (data) {
            case '\r': this.#submit(); return;
            case '\t': this.#complete().then(() => this.#readTypedAhead()); return;
            case '\x7f': this.#edit(Math.max(0, this.#cursor - 1), this.#cursor, ''); return;
            case '\x1b[3~': this.#edit(this.#cursor, this.#cursor + 1, ''); return;
            case '\x15': this.#edit(0, this.#cursor, ''); return;
            case '\x0b': this.#edit(this.#cursor, this.#line.length, ''); return;
            case '\x17': this.#edit(this.#line.slice(0, this.#cursor).search(/\S*\s*$/), this.#cursor, ''); return;
            case '\x1b[A': this.#browseHistory(-1); return;
            case '\x1b[B': this.#browseHistory(1); return;
            case '\x1b[D': this.#move(this.#cursor - 1); return;
            case '\x1b[C': this.#move(this.#cursor + 1); return;
            case '\x1b[H': case '\x01': this.#move(0); return;
            case '\x1b[F': case '\x05': this.#move(this.#line.length); return;
            case '\x0c': this.#terminal.clear(); return;
            case '\x03': this.#terminal.write('^C\r\n'); this.open(); return;
        }

        // Typed or pasted, on one line. The other keys do nothing
        const text = data.replace(/\x1b\[20[01]~/g, '').replace(/[\r\n]+/g, ' ');
        if (!/[\x00-\x1f]/.test(text)) {
            this.#edit(this.#cursor, this.#cursor, text);
        }
    }

    async #submit() {
        const line = this.#line.trim();
        this.#move(this.#line.length);
        this.#terminal.write('\r\n');
        this.#busy = true;

        if ('' !== line) {
            if (line !== this.#history.at(-1)) {
                this.#history.push(line);
            }
            await this.#run(splitWords(line));
        }

        await this.open();
        this.#readTypedAhead();
    }

    #readTypedAhead() {
        while (!this.#busy && this.#typedAhead.length > 0) {
            this.#read(this.#typedAhead.shift());
        }
    }

    async #run([command, ...args]) {
        if ('clear' === command) {
            this.#terminal.reset();

            return;
        }
        if ('castor' !== command) {
            this.#print(`${HELP.join('\n')}\n`);

            return;
        }

        try {
            // The page can not answer a question in the middle of a task
            const { stdout, stderr } = await this.#castor.run(this.#code(), ['--no-interaction', ...args], { columns: this.#terminal.cols, rows: this.#terminal.rows });
            this.#print(stdout);
            this.#print(stderr);
        } catch (error) {
            this.#print(error instanceof Interrupted ? '^C\n' : `\x1b[31mPHP stopped: ${error.message ?? error}\x1b[0m\n`);
        }
    }

    async #complete() {
        const words = splitWords(this.#line.slice(0, this.#cursor));
        const typed = words.at(-1);
        if (1 === words.length) {
            if ('' !== typed && 'castor'.startsWith(typed)) {
                this.#edit(this.#cursor, this.#cursor, `${'castor'.slice(typed.length)} `);
            }

            return;
        }
        if ('castor' !== words[0]) {
            return;
        }

        this.#busy = true;
        let values;
        try {
            values = await this.#castor.complete(this.#code(), words);
        } catch {
            values = [];
        }
        this.#busy = false;

        if (0 === values.length) {
            return;
        }
        const common = values.reduce((prefix, value) => {
            let length = 0;
            while (length < prefix.length && prefix[length] === value[length]) {
                length++;
            }

            return prefix.slice(0, length);
        });
        if (common.length > typed.length || 1 === values.length) {
            this.#edit(this.#cursor, this.#cursor, common.slice(typed.length) + (1 === values.length ? ' ' : ''));

            return;
        }

        const line = this.#line;
        this.#move(line.length);
        this.#print(`\n${values.join('  ')}\n`);
        await this.open();
        this.#replace(line);
    }

    #browseHistory(step) {
        const index = Math.min(this.#history.length, Math.max(0, this.#historyIndex + step));
        this.#replace(this.#history[index] ?? '');
        this.#historyIndex = index;
    }

    #replace(line) {
        this.#edit(0, this.#line.length, line);
    }

    #edit(start, end, text) {
        const line = this.#line.slice(0, start) + text + this.#line.slice(end);
        this.#move(0);
        this.#terminal.write(`\x1b[J${line}`);
        this.#line = line;
        this.#cursor = line.length;
        this.#wrapCursor();
        this.#move(start + text.length);
    }

    // The columns of the prompt, "$ ", come first. A line may take several rows
    #position(cursor) {
        const offset = 2 + cursor;

        return { row: Math.floor(offset / this.#terminal.cols), column: offset % this.#terminal.cols };
    }

    // A terminal stays on the last column, until something else is written
    #wrapCursor() {
        if (0 === this.#position(this.#cursor).column) {
            this.#terminal.write('\r\n');
        }
    }

    #move(cursor) {
        cursor = Math.min(this.#line.length, Math.max(0, cursor));
        const from = this.#position(this.#cursor);
        const to = this.#position(cursor);
        const rows = to.row - from.row;
        this.#terminal.write((rows < 0 ? `\x1b[${-rows}A` : '') + (rows > 0 ? `\x1b[${rows}B` : '') + `\x1b[${to.column + 1}G`);
        this.#cursor = cursor;
    }

    #print(text) {
        this.#terminal.write(text.replace(/\r?\n/g, '\r\n'));
    }
}
