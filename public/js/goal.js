// Zeigt in der Weltverwaltung nur die Angaben zum gewählten Siegziel.
for (const select of document.querySelectorAll('[data-goal]')) {
    const update = () => {
        for (const options of select.form.querySelectorAll('[data-goal-options]')) {
            const chosen = options.dataset.goalOptions === select.value;
            options.hidden = !chosen;
            // Ausgeblendete Felder dürfen das Absenden nicht blockieren.
            options.disabled = !chosen;
        }
    };
    select.addEventListener('change', update);
    update();
}
