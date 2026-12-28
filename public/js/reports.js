// Auswahl in der Berichteliste. Ohne JavaScript lassen sich die Berichte
// einzeln ankreuzen, nur "Alle auswählen" fehlt dann.
const form = document.getElementById('report-list');
if (form) {
    const all = form.querySelector('[data-all]');
    const button = form.querySelector('[data-delete]');
    const boxes = [...form.querySelectorAll('input[name="ids[]"]')];

    const show = () => {
        const count = boxes.filter((box) => box.checked).length;
        all.checked = count === boxes.length;
        all.indeterminate = count > 0 && count < boxes.length;
        button.disabled = count === 0;
        button.textContent = count === 0 ? 'Auswahl löschen' : `Auswahl löschen (${count})`;
    };

    all.closest('label').hidden = false;
    all.addEventListener('change', () => {
        boxes.forEach((box) => { box.checked = all.checked; });
        show();
    });
    form.addEventListener('change', show);
    // Der Browser stellt Häkchen beim Zurückblättern wieder her.
    window.addEventListener('pageshow', (event) => event.persisted ? location.reload() : show());
}
