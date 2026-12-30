// Auswahl in Listen zum Löschen. Ohne JavaScript lassen sich die Einträge
// einzeln ankreuzen, nur "Alle auswählen" fehlt dann. Die Kästchen werden jedes
// Mal neu gesucht, weil live.js die Liste austauschen kann.
function showSelection(changed) {
    for (const form of document.querySelectorAll('form[data-select]')) {
        const all = form.querySelector('[data-all]');
        const button = form.querySelector('[data-delete]');
        const boxes = [...form.elements].filter((element) => element.name === 'ids[]');

        if (changed === all) {
            boxes.forEach((box) => { box.checked = all.checked; });
        }
        const count = boxes.filter((box) => box.checked).length;
        all.checked = count > 0 && count === boxes.length;
        all.indeterminate = count > 0 && count < boxes.length;
        all.closest('label').hidden = false;
        button.disabled = count === 0;
        button.textContent = count === 0 ? 'Auswahl löschen' : `Auswahl löschen (${count})`;
    }
}

document.addEventListener('change', (event) => showSelection(event.target));
document.addEventListener('live', () => showSelection());
// Der Browser stellt Häkchen beim Zurückblättern wieder her.
window.addEventListener('pageshow', (event) => event.persisted ? location.reload() : showSelection());
