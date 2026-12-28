// Tastenfelder: Die gedrückte Taste übernehmen, auch Pfeiltasten.
const arrows = { ArrowLeft: '←', ArrowRight: '→', ArrowUp: '↑', ArrowDown: '↓' };

for (const input of document.querySelectorAll('[data-key]')) {
    input.addEventListener('focus', () => input.select());
    input.addEventListener('keydown', (event) => {
        if (event.ctrlKey || event.altKey || event.metaKey) {
            return;
        }
        const key = arrows[event.key] ?? (/^[a-zäöüß0-9]$/i.test(event.key) ? event.key.toLowerCase() : null);
        if (key) {
            event.preventDefault();
            input.value = key;
            input.select();
        } else if (event.key === 'Backspace' || event.key === 'Delete') {
            event.preventDefault();
            input.value = '';
        }
    });
}

// Dunkler Modus: erst mitschicken, wenn der Regler bewegt wurde.
const dark = document.querySelector('[data-dark]');
const theme = dark.form.elements.theme;
if ('system' in dark.dataset) {
    dark.checked = matchMedia('(prefers-color-scheme: dark)').matches;
}
dark.addEventListener('change', () => {
    theme.disabled = false;
    theme.value = dark.checked ? 'dark' : 'light';
});
