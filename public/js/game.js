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
    // live.js fügt später Teile ein, die einen eigenen Anfang haben.
    const elapsedFor = (element) => Math.max(0, Date.now() - Number(element.dataset.since ?? loadedAt));

    for (const element of document.querySelectorAll('[data-resource]')) {
        const { milli, perHour, capacity } = element.dataset;
        const amount = Math.floor(Math.min(Number(capacity), Number(milli) / 1000 + Number(perHour) * elapsedFor(element) / 3600000));

        const count = element.querySelector('[data-amount]');
        if (count) {
            count.textContent = numbers.format(amount);
        }
        element.querySelector('progress').value = amount;
        element.classList.toggle('is-full', amount >= Number(capacity));
    }

    for (const element of document.querySelectorAll('[data-countdown]')) {
        const remaining = Number(element.dataset.countdown) - elapsedFor(element);
        element.textContent = remaining > 0 ? (element.dataset.prefix ?? '') + formatDuration(remaining) : element.dataset.done;

        // Etwas ist fertig: neuen Stand holen. Kurz warten, damit der Server soweit ist.
        if (remaining <= 0 && 'reload' in element.dataset && !reloading) {
            reloading = true;
            setTimeout(() => location.reload(), 1000);
        }
    }

    for (const button of document.querySelectorAll('[data-enable-after]')) {
        button.disabled = elapsedFor(button) < Number(button.dataset.enableAfter);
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
document.addEventListener('live', update);

// "max."- und "alle"-Knöpfe füllen das Zahlenfeld, "alle" leert es beim zweiten Klick wieder.
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-fill]');
    if (!button) {
        return;
    }
    const input = button.dataset.target ? document.getElementById(button.dataset.target) : button.form.querySelector('.amount');
    input.value = 'toggle' in button.dataset && input.value === button.dataset.fill ? '' : button.dataset.fill;
    input.dispatchEvent(new Event('input', { bubbles: true }));
});

// Beim Ausbilden zeigen Kosten, Bevölkerung und Dauer die Summe für die eingegebene Anzahl.
function showCosts(input) {
    const box = input.closest('[data-costs]');
    if (!box) {
        return;
    }
    const typed = Math.floor(Number(input.value));
    const count = typed > 0 ? typed : 1;
    box.querySelector('[data-count]').textContent = numbers.format(count);
    for (const element of box.querySelectorAll('[data-each]')) {
        element.textContent = numbers.format(Number(element.dataset.each) * count);
    }
    for (const element of box.querySelectorAll('[data-each-ms]')) {
        element.textContent = formatDuration(Number(element.dataset.eachMs) * count);
    }
    // Rot, wenn es mehr sind, als gerade möglich ist
    box.querySelector('.cost').classList.toggle('over', count > Number(input.max));
}
document.addEventListener('input', (event) => showCosts(event.target));
document.querySelectorAll('[data-costs] .amount').forEach(showCosts);

// Rohstoffe senden: Ein eigenes Dorf aus der Liste trägt seine Koordinaten ein.
const destinations = document.querySelector('[data-destinations]');
if (destinations) {
    const select = destinations.querySelector('select');
    const { x, y } = select.form.elements;
    // Passen die Koordinaten zu keinem eigenen Dorf, steht die Liste auf "auswählen".
    const showDestination = () => {
        select.value = `${Number(x.value)}|${Number(y.value)}`;
        if (x.value === '' || y.value === '' || select.selectedIndex < 0) {
            select.value = '';
        }
    };
    select.addEventListener('change', () => {
        [x.value, y.value] = select.value ? select.value.split('|') : ['', ''];
    });
    x.addEventListener('input', showDestination);
    y.addEventListener('input', showDestination);
    destinations.hidden = false;
    showDestination();
}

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
