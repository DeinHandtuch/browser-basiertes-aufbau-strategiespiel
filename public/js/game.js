// Zählt Rohstoffe und Restzeiten in der Anzeige weiter. Der Browser rechnet
// nur mit der Zeit seit dem Laden, eine falsch gestellte Uhr stört also nicht.
const loadedAt = Date.now();
let reloading = false;
const numbers = new Intl.NumberFormat('de-DE');

function formatDuration(ms) {
    const seconds = Math.ceil(ms / 1000);
    const pad = (value) => String(value).padStart(2, '0');

    return `${Math.floor(seconds / 3600)}:${pad(Math.floor(seconds / 60) % 60)}:${pad(seconds % 60)}`;
}

function update() {
    const elapsed = Math.max(0, Date.now() - loadedAt);

    for (const element of document.querySelectorAll('[data-resource]')) {
        const { milli, perHour, capacity } = element.dataset;
        const amount = Math.floor(Math.min(Number(capacity), Number(milli) / 1000 + Number(perHour) * elapsed / 3600000));

        const count = element.querySelector('[data-amount]');
        if (count) {
            count.textContent = numbers.format(amount);
        }
        const free = element.querySelector('[data-free]');
        if (free) {
            free.textContent = amount >= Number(capacity) ? 'voll' : `${numbers.format(Number(capacity) - amount)} frei`;
        }
        // Der Speicher im Bild füllt sich von unten.
        const fill = element.querySelector('[data-fill-height]');
        if (fill && Number(capacity) > 0) {
            const height = Number(fill.dataset.fillHeight) * Math.min(1, amount / Number(capacity));
            fill.setAttribute('height', height);
            fill.setAttribute('y', 74 - height);
        }
        const progress = element.querySelector('progress');
        if (progress) {
            progress.value = amount;
        }
        element.classList.toggle('is-full', amount >= Number(capacity));
    }

    for (const element of document.querySelectorAll('[data-countdown]')) {
        const remaining = Number(element.dataset.countdown) - elapsed;
        element.textContent = remaining > 0 ? (element.dataset.prefix ?? '') + formatDuration(remaining) : element.dataset.done;

        // Etwas ist fertig: neuen Stand holen. Kurz warten, damit der Server soweit ist.
        if (remaining <= 0 && 'reload' in element.dataset && !reloading) {
            reloading = true;
            setTimeout(() => location.reload(), 1000);
        }
    }

    for (const button of document.querySelectorAll('[data-enable-after]')) {
        button.disabled = elapsed < Number(button.dataset.enableAfter);
    }
}

// Sonnenauf- oder -untergang: Der Server zeichnet das Dorf dann neu. Nicht
// mitten im Tippen, dann eben beim nächsten Aufruf.
const scene = document.querySelector('[data-reload-after]');
if (scene) {
    setTimeout(() => {
        if (!document.activeElement?.matches('input, textarea, select')) {
            location.reload();
        }
    }, Number(scene.dataset.reloadAfter) + 1000);
}

update();
setInterval(update, 1000);

// "max."- und "alle"-Knöpfe füllen das Zahlenfeld.
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-fill]');
    if (!button) {
        return;
    }
    const input = button.dataset.target ? document.getElementById(button.dataset.target) : button.form.querySelector('.amount');
    input.value = button.dataset.fill;
    input.dispatchEvent(new Event('input', { bubbles: true }));
});

// Beim Losschicken bestimmt die langsamste gewählte Einheit die Laufzeit.
const travelTotal = document.querySelector('[data-travel-total]');
if (travelTotal) {
    const hint = travelTotal.textContent;
    const inputs = [...document.querySelectorAll('[data-travel]')];
    const showTravel = () => {
        const times = inputs.filter((input) => Number(input.value) > 0).map((input) => Number(input.dataset.travel));
        travelTotal.textContent = times.length ? formatDuration(Math.max(...times)) : hint;
    };
    document.addEventListener('input', showTravel);
    showTravel();
}

// Beim Zurückblättern zeigt der Browser sonst eine alte Kopie der Seite.
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        location.reload();
    }
});
