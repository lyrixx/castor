import { FitAddon } from './build/addon-fit.mjs';
import { createPhpInWorker } from './build/php-web.mjs';
import { Terminal } from './build/xterm.mjs';
import { CastorRunner } from './castor.mjs';
import { Prompt } from './prompt.mjs';

const editor = document.getElementById('editor');
const examples = document.querySelectorAll('#examples button');

const terminal = new Terminal({
    cursorBlink: true,
    fontFamily: 'ui-monospace, Menlo, Consolas, monospace',
    fontSize: 13,
    theme: { background: '#16181d', foreground: '#e4e4e7', cursor: '#ffc107' },
});
const fit = new FitAddon();
terminal.loadAddon(fit);
terminal.open(document.getElementById('terminal'));
fit.fit();
new ResizeObserver(() => fit.fit()).observe(document.getElementById('terminal'));

// Tab leaves the terminal with Shift, as it leaves the editor
terminal.attachCustomKeyEventHandler((event) => !('Tab' === event.key && event.shiftKey));

const castor = new CastorRunner(() => createPhpInWorker());
const prompt = new Prompt(terminal, castor, () => editor.value);

for (const example of examples) {
    example.addEventListener('click', () => {
        prompt.execute(example.textContent);
        terminal.focus();
    });
}

editor.addEventListener('keydown', (event) => {
    if ('Tab' === event.key && !event.shiftKey) {
        event.preventDefault();
        editor.setRangeText('    ', editor.selectionStart, editor.selectionEnd, 'end');
    }
});

terminal.write('Loading PHP…');
try {
    editor.value = await castor.sample();
    editor.disabled = false;
    examples.forEach((example) => { example.disabled = false; });
    terminal.write('\r\x1b[K');
    await prompt.open();
    await prompt.execute('castor');
} catch (error) {
    terminal.write(`\r\x1b[K\x1b[31mPHP does not start: ${error.message ?? error}\x1b[0m\r\n`);
}
