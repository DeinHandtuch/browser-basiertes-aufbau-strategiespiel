// Verschiebbare Karte. Der Server liefert einmal alle Dörfer der Welt, der
// Browser zeichnet daraus nur die Felder, die gerade zu sehen sind.
const page = document.querySelector('[data-map]');
const max = Number(page.dataset.max);
const form = page.querySelector('.map-jump');
const nearby = document.querySelector('.nearby');
const overview = page.querySelector('[data-overview]');
const frame = overview.querySelector('.frame');
const phone = matchMedia('(max-width: 40rem)');

// Feld in der Mitte des Ausschnitts, beim Ziehen auch mit Nachkommastellen
const center = { x: Number(page.dataset.x), y: Number(page.dataset.y) };
const villages = new Map();
const clamp = (value) => Math.min(max, Math.max(0, value));

function element(className, parent) {
    const node = document.createElement('div');
    node.className = className;
    parent?.append(node);

    return node;
}

const map = element('map live');
const header = element('layer', element('ruler top', map));
const side = element('layer', element('ruler side', map));
const viewport = element('viewport', map);
const layer = element('layer', viewport);
viewport.tabIndex = 0;
viewport.setAttribute('role', 'group');
viewport.setAttribute('aria-label', 'Karte, mit den Pfeiltasten verschieben');

let size = 0;
const drawn = { tiles: new Map(), columns: new Map(), rows: new Map() };

function createTile(x, y) {
    const village = villages.get(`${x}|${y}`);
    let tile;
    if (village) {
        const [id, , , kind, name, stage] = village;
        tile = document.createElement('a');
        tile.className = `tile village ${kind} stage-${stage}`;
        tile.href = `${page.dataset.village}/${id}`;
        tile.title = `${name} (${x}|${y})`;
        tile.setAttribute('aria-label', `${name}, ${x}|${y}`);
    } else {
        tile = document.createElement('span');
        // Dieselbe Formel wie in map/index.blade.php
        const noise = (x * 374761 + y * 668265) % 1000003;
        tile.className = `tile land-${((noise * ((noise % 1009) + 7)) % 1000003) % 8}`;
    }
    tile.style.left = `${x * size}px`;
    tile.style.top = `${y * size}px`;

    return tile;
}

function createLabel(value, edge) {
    const label = document.createElement('span');
    label.className = 'axis';
    label.textContent = value;
    label.style[edge] = `${value * size}px`;

    return label;
}

/** Legt an, was neu im Bild ist, und entfernt, was herausgewandert ist. */
function sync(known, wanted, parent) {
    for (const [key, node] of known) {
        if (!wanted.has(key)) {
            node.remove();
            known.delete(key);
        }
    }
    for (const [key, create] of wanted) {
        if (!known.has(key)) {
            const node = create();
            known.set(key, node);
            parent.append(node);
        }
    }
}

function render() {
    const half = viewport.clientWidth / 2;
    const reach = half / size;
    const visible = (middle) => {
        const from = Math.max(0, Math.floor(middle + 0.5 - reach));
        const to = Math.min(max, Math.floor(middle + 0.5 + reach));

        return Array.from({ length: to - from + 1 }, (_, i) => from + i);
    };
    const columns = visible(center.x);
    const rows = visible(center.y);

    const wanted = new Map();
    for (const y of rows) {
        for (const x of columns) {
            wanted.set(`${x}|${y}`, () => createTile(x, y));
        }
    }
    sync(drawn.tiles, wanted, layer);
    sync(drawn.columns, new Map(columns.map((x) => [x, () => createLabel(x, 'left')])), header);
    sync(drawn.rows, new Map(rows.map((y) => [y, () => createLabel(y, 'top')])), side);

    const left = Math.round(half - (center.x + 0.5) * size);
    const top = Math.round(half - (center.y + 0.5) * size);
    layer.style.transform = `translate(${left}px, ${top}px)`;
    header.style.transform = `translate(${left}px, 0)`;
    side.style.transform = `translate(0, ${top}px)`;

    for (const [name, value] of [['x', center.x - reach], ['y', center.y - reach], ['width', reach * 2], ['height', reach * 2]]) {
        frame.setAttribute(name, value);
    }
}

function rebuild() {
    size = Math.max(1, Math.floor(viewport.clientWidth / (phone.matches ? 9 : 13)));
    map.style.setProperty('--tile', `${size}px`);
    for (const known of Object.values(drawn)) {
        known.forEach((node) => node.remove());
        known.clear();
    }
    render();
}

let frameRequested = false;
function move(x, y) {
    center.x = clamp(x);
    center.y = clamp(y);
    if (!frameRequested) {
        frameRequested = true;
        requestAnimationFrame(() => {
            frameRequested = false;
            render();
        });
    }
}

// Nach dem Verschieben: Adresse, Felder und Dorfliste nachziehen.
let timer;
let latest = 0;
function settle() {
    clearTimeout(timer);
    timer = setTimeout(async () => {
        const x = Math.round(center.x);
        const y = Math.round(center.y);
        form.elements.x.value = x;
        form.elements.y.value = y;
        history.replaceState(null, '', `?x=${x}&y=${y}`);

        const request = ++latest;
        const response = await fetch(`${page.dataset.nearby}?x=${x}&y=${y}`).catch(() => null);
        if (response?.redirected) {
            location.reload(); // nicht mehr angemeldet
        } else if (response?.ok && request === latest) {
            nearby.innerHTML = await response.text();
        }
    }, 250);
}

function jump(x, y) {
    move(x, y);
    settle();
}

// --- Ziehen mit Maus oder Finger ---

let drag = null;
let dragged = false;
viewport.addEventListener('pointerdown', (event) => {
    if (event.button === 0 && event.isPrimary) {
        drag = { px: event.clientX, py: event.clientY, x: center.x, y: center.y };
        dragged = false;
    }
});
viewport.addEventListener('pointermove', (event) => {
    if (!drag || !event.isPrimary) {
        return;
    }
    const dx = event.clientX - drag.px;
    const dy = event.clientY - drag.py;
    if (!dragged) {
        if (event.buttons === 0) {
            drag = null; // außerhalb losgelassen
            return;
        }
        // Ein leicht verwackelter Klick soll das Dorf trotzdem öffnen.
        if (Math.hypot(dx, dy) < 5) {
            return;
        }
        dragged = true;
        viewport.setPointerCapture(event.pointerId);
        viewport.classList.add('dragging');
    }
    move(drag.x - dx / size, drag.y - dy / size);
});
for (const type of ['pointerup', 'pointercancel']) {
    viewport.addEventListener(type, (event) => {
        if (!event.isPrimary) {
            return;
        }
        if (drag && dragged) {
            settle();
        }
        drag = null;
        viewport.classList.remove('dragging');
    });
}
viewport.addEventListener('click', (event) => {
    if (dragged) {
        event.preventDefault();
        dragged = false;
    }
}, true);
viewport.addEventListener('dragstart', (event) => event.preventDefault());

// Auf der ganzen Seite, außer beim Ausfüllen eines Felds. Läuft vor hotkeys.js.
document.addEventListener('keydown', (event) => {
    if (!map.isConnected || event.target.closest?.('input')) {
        return;
    }
    const step = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[event.key];
    if (step && !event.ctrlKey && !event.altKey && !event.metaKey) {
        event.preventDefault();
        jump(Math.round(center.x) + step[0], Math.round(center.y) + step[1]);
    }
});

// --- Sprünge und Weltkarte ---

form.addEventListener('submit', (event) => {
    event.preventDefault();
    jump(Number(form.elements.x.value), Number(form.elements.y.value));
});
page.querySelector('[data-goto]').addEventListener('click', (event) => {
    event.preventDefault();
    jump(...event.currentTarget.dataset.goto.split('|').map(Number));
});

function follow(event) {
    const point = new DOMPoint(event.clientX, event.clientY).matrixTransform(overview.getScreenCTM().inverse());
    jump(Math.round(point.x), Math.round(point.y));
}
overview.addEventListener('pointerdown', (event) => {
    if (event.button === 0) {
        overview.setPointerCapture(event.pointerId);
        follow(event);
    }
});
overview.addEventListener('pointermove', (event) => {
    if (overview.hasPointerCapture(event.pointerId)) {
        follow(event);
    }
});

const zoom = page.querySelector('[data-zoom]');
const whole = overview.getAttribute('viewBox');
zoom.addEventListener('click', () => {
    const zoomed = overview.classList.toggle('zoomed');
    overview.setAttribute('viewBox', zoomed ? overview.dataset.settled : whole);
    zoom.textContent = zoomed ? 'Ganze Welt zeigen' : 'Heranzoomen';
});

// Erst umschalten, wenn die Dörfer da sind. Bis dahin bleibt die Karte vom Server stehen.
async function start() {
    const response = await fetch(page.dataset.villages);
    if (!response.ok || response.redirected) {
        return;
    }
    for (const village of await response.json()) {
        villages.set(`${village[1]}|${village[2]}`, village);
    }
    page.querySelector('.map').replaceWith(map);
    page.querySelector('.map-help').hidden = false;
    zoom.hidden = false;
    new ResizeObserver(rebuild).observe(viewport);
}
start();

// Beim Zurückblättern zeigt der Browser sonst eine alte Kopie der Seite.
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        location.reload();
    }
});
