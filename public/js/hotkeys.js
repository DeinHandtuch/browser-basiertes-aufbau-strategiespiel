// Tasten zum Wechseln der Seite. Welche Taste wohin führt, schreibt der Server
// in data-hotkeys. Jeder Spieler stellt sie unter Einstellungen selbst ein.
const hotkeys = JSON.parse(document.body.dataset.hotkeys);
const arrowKeys = { ArrowLeft: '←', ArrowRight: '→', ArrowUp: '↑', ArrowDown: '↓' };

document.addEventListener('keydown', (event) => {
    // defaultPrevented: Die Karte hat die Pfeiltaste schon verbraucht.
    if (event.defaultPrevented || event.repeat || event.isComposing || event.ctrlKey || event.altKey || event.metaKey
        || event.target.closest?.('textarea, select, input:not([type="checkbox"]), [contenteditable]')) {
        return;
    }
    const target = hotkeys[arrowKeys[event.key] ?? event.key.toLowerCase()];
    if (!target) {
        return;
    }
    event.preventDefault();
    // Beim Dorfwechsel nach Möglichkeit auf derselben Art Seite bleiben.
    const arrow = target.rel && document.querySelector(`.village-nav a[rel="${target.rel}"]`);
    location.href = arrow ? arrow.href : target.url;
});
