// Holt Neues ohne Neuladen: Nachrichten, Berichte, Angriffe und Lieferungen.
//
// Alle paar Sekunden fragt die Seite nach einem kurzen Stand. Ist er anders als
// der, mit dem sie geladen wurde, holt sie sich selbst noch einmal und tauscht nur
// die Stellen mit data-live aus. Formulare liegen außerhalb, Getipptes bleibt also.
const live = document.body.dataset;
let known = JSON.parse(live.news);
let busy = false;
let stopped = false;
let leaving = false;

const load = (url, accept) => fetch(url, { headers: { Accept: accept, 'X-Live': '1' }, cache: 'no-store' });

// Neu laden geht nur, wenn dabei kein angefangener Text verloren geht.
function reloadPage() {
    const typing = document.activeElement?.matches('input, textarea, select')
        || [...document.querySelectorAll('main textarea, main input[type="text"], main input:not([type])')].some((field) => field.value !== field.defaultValue);
    if (!typing) {
        stopped = true;
        location.reload();
    }
}

async function check() {
    if (busy || stopped || leaving || document.hidden) {
        return;
    }
    busy = true;
    try {
        const response = await load(`${live.newsUrl}?welt=${known.world}`, 'application/json');
        if (response.status === 401) {
            stopped = true; // abgemeldet
        } else if (response.redirected || response.status === 409) {
            reloadPage(); // gesperrt, besiegt oder neu angemeldet
        } else if (response.ok) {
            const news = await response.json();
            if (news.world === known.world && JSON.stringify(news) !== JSON.stringify(known)) {
                await refresh(news);
            }
        }
    } catch {
        // Kein Netz oder der Server startet gerade neu: beim nächsten Mal wieder.
    } finally {
        busy = false;
    }
}

async function refresh(news) {
    const response = await load(location.href.split('#')[0], 'text/html');
    if (response.redirected || response.status === 404) {
        known = news;
        reloadPage(); // etwa ein Dorf, das gerade erobert wurde
        return;
    }
    if (!response.ok) {
        return; // beim nächsten Mal noch einmal
    }
    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
    // Inzwischen hat der Spieler etwas abgeschickt, die nächste Seite kommt schon.
    if (leaving || !page.body.dataset.news) {
        return;
    }
    const before = known;
    known = JSON.parse(page.body.dataset.news);
    if (known.world !== before.world) {
        known = news; // ein anderer Tab hat die Welt gewechselt
        return;
    }
    for (const old of document.querySelectorAll('[data-live]')) {
        const fresh = page.querySelector(`[data-live="${old.dataset.live}"]`);
        if (fresh) {
            swap(old, document.importNode(fresh, true));
        }
    }
    document.dispatchEvent(new Event('live'));
    announce(before);
}

function swap(old, fresh) {
    // Häkchen, aufgeklappte Texte und die Stelle, an der die Tastatur gerade steht
    for (const box of old.querySelectorAll('input[type="checkbox"]:checked')) {
        const same = fresh.querySelector(`input[name="${CSS.escape(box.name)}"][value="${CSS.escape(box.value)}"]`);
        if (same) {
            same.checked = true;
        }
    }
    old.querySelectorAll('details').forEach((details, i) => {
        const same = fresh.querySelectorAll('details')[i];
        if (same) {
            same.open = details.open;
        }
    });
    const focused = old.contains(document.activeElement) ? document.activeElement : null;
    const key = ['href', 'value', 'action'].find((name) => focused?.getAttribute(name));

    // game.js zählt sonst ab dem Laden der Seite.
    for (const element of fresh.querySelectorAll('[data-countdown], [data-resource]')) {
        element.dataset.since = Date.now();
    }
    old.replaceWith(fresh);

    if (key) {
        [...fresh.querySelectorAll(focused.tagName)].find((element) => element.getAttribute(key) === focused.getAttribute(key))?.focus({ preventScroll: true });
    }
}

// Kurzer Hinweis unten am Rand, auch auf Seiten, die das Neue selbst nicht zeigen.
function announce(before) {
    if (known.lastAttack > before.lastAttack && known.attackUrl) {
        note(known.attacks === 1 ? 'Ein Angriff ist auf dem Weg zu dir!' : `${known.attacks} Angriffe sind auf dem Weg zu dir!`, known.attackUrl, true);
    }
    if (known.lastReport > before.lastReport && known.reports > 0) {
        note('Neuer Bericht', live.reportsUrl);
    }
    if (known.lastMessage > before.lastMessage && known.messages > 0) {
        note('Neue Nachricht', live.messagesUrl);
    }
}

function note(text, url, bad = false) {
    const link = document.createElement('a');
    link.href = url;
    link.textContent = text;
    link.classList.toggle('bad', bad);
    const box = document.getElementById('live-notes');
    // Derselbe Hinweis einmal genügt.
    [...box.children].find((other) => (bad ? other.classList.contains('bad') : other.textContent === text))?.remove();
    box.append(link);
    setTimeout(() => link.remove(), 12000);
}

document.addEventListener('submit', (event) => { leaving = !event.defaultPrevented; });
window.addEventListener('pageshow', () => { leaving = false; });
document.addEventListener('visibilitychange', check);
setInterval(check, Number(live.newsSeconds) * 1000);
