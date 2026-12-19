import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';

const browserRoot = process.argv[2];
const appNamespace = process.argv[3];
const appId = process.argv[4];
if (!browserRoot) {
    throw new Error('Das Browser-Bundle-Verzeichnis fehlt.');
}
if (!appNamespace || !appId) {
    throw new Error('Zielnamespace und App-ID des Browser-Bundles fehlen.');
}

const requests = [];
const noticeElement = { className: '', hidden: true, textContent: '' };
const window = {
    fetch: async (url, options) => {
        requests.push({ url, options });
        return {
            ok: true,
            status: 200,
            text: async () => '{"ok":true}',
        };
    },
};
window.window = window;
window.OC = {
    generateUrl: path => `/index.php${path}`,
    requestToken: 'synthetic-token',
    linkTo: (app, file) => `/index.php/apps/${app}/${file}`,
};

const makeElement = (id = '') => ({
    id,
    children: [],
    dataset: {},
    attributes: {},
    listeners: {},
    hidden: false,
    disabled: false,
    focused: false,
    textContent: '',
    className: '',
    append(...nodes) { this.children.push(...nodes); },
    appendChild(node) { this.children.push(node); },
    replaceChildren() { this.children = []; },
    addEventListener(type, callback) { (this.listeners[type] = this.listeners[type] || []).push(callback); },
    setAttribute(name, value) { this.attributes[name] = String(value); },
    getAttribute(name) { return name in this.attributes ? this.attributes[name] : null; },
    focus() { this.focused = true; },
    closest() { return this._closest ?? null; },
});
const elements = { notice: noticeElement };
const appendedStyles = [];
const docListeners = {};
const document = {
    documentElement: { dataset: { locale: 'de_DE' }, lang: 'de_DE' },
    getElementById: id => elements[id] ?? null,
    createElement: () => makeElement(),
    querySelectorAll: () => [],
    addEventListener: (type, callback) => { (docListeners[type] = docListeners[type] || []).push(callback); },
    head: { appendChild(node) { appendedStyles.push(node); } },
};
class FakeFormData {
    constructor(form) { this.form = form; }
    get(name) { return this.form._fields?.[name] ?? null; }
}

const context = vm.createContext({
    document,
    encodeURIComponent,
    Error,
    Intl,
    Date,
    JSON,
    Number,
    OC: window.OC,
    String,
    FormData: FakeFormData,
    window,
});

for (const file of ['api-client.js', 'model.js', 'repository.js', 'ui.js', 'overlay.js', 'l10n.js', 'pdfjs-loader.js', 'tabs.js', 'app-shell.js', 'components.js']) {
    const source = readFileSync(resolve(browserRoot, file), 'utf8');
    vm.runInContext(source, context, { filename: file });
}

const shared = window.OCA?.[appNamespace]?.Shared;
if (!shared?.api?.ApiClient || !shared?.models?.Model || !shared?.repositories?.Repository || !shared?.ui?.Notice) {
    throw new Error('Das isolierte Browser-Bundle stellt nicht alle Kategorie-A-Primitives bereit.');
}
if (!shared?.ui?.Overlay || !shared?.ui?.AdminAccessOverlay) {
    throw new Error('Das isolierte Browser-Bundle stellt keine Overlay-/Admin-Access-Komponente bereit.');
}
if (!shared?.appShell?.css || !shared.appShell.css.includes('.flz-app-shell') || !shared.appShell.css.includes('.flz-tabs')) {
    throw new Error('Das isolierte Browser-Bundle stellt kein App-Shell-/Tab-Basis-CSS bereit.');
}
if (!shared?.components?.css || !shared.components.css.includes('.flz-table') || !shared.components.css.includes('.flz-details') || !shared.components.css.includes('.flz-buttonset') || !shared.components.css.includes('.flz-box') || !shared.components.css.includes('.flz-icon-btn')) {
    throw new Error('Das isolierte Browser-Bundle stellt kein Komponenten-Basis-CSS bereit.');
}
if (!Array.isArray(shared?.components?.icons) || !shared.components.icons.includes('add') || !shared.components.icons.includes('delete') || !shared.components.icons.includes('checkmark')) {
    throw new Error('Das Komponenten-Bundle stellt keine konforme Icon-Namen-Menge bereit.');
}
if ('LocalBase' in window) {
    throw new Error('Das Browser-Bundle erzeugt weiterhin ein window.LocalBase-Global.');
}

// l10n-Modul: App-Global + Shared-Export, t/n mit und ohne window.t/n.
const l10n = shared.l10n;
const legacyGlobal = window[appNamespace]?.l10n;
if (!l10n || legacyGlobal !== l10n) {
    throw new Error('Das gebündelte l10n-Modul stellt weder Shared.l10n noch das App-Global bereit.');
}
if (l10n.t('Hallo {name}', { name: 'Welt' }) !== 'Hallo Welt') {
    throw new Error('l10n.t interpoliert ohne window.t nicht.');
}
if (l10n.n('{count} Eintrag', '{count} Einträge', 1) !== '1 Eintrag'
    || l10n.n('{count} Eintrag', '{count} Einträge', 3) !== '3 Einträge') {
    throw new Error('l10n.n wählt ohne window.n nicht die richtige Form.');
}
window.t = (app, message, parameters) => `${app}:${message}:${JSON.stringify(parameters)}`;
window.n = (app, singular, plural, count) => `${app}:${count === 1 ? singular : plural}`;
if (l10n.t('Hallo', { a: 1 }) !== `flzexample:Hallo:{"a":1}`.replace('flzexample', appId)) {
    throw new Error('l10n.t nutzt window.t nicht mit appId.');
}
if (l10n.n('a', 'b', 2) !== `${appId}:b`) {
    throw new Error('l10n.n nutzt window.n nicht mit appId.');
}
delete window.t;
delete window.n;
if (typeof l10n.date(new Date(2026, 0, 2)) !== 'string' || typeof l10n.time(new Date(2026, 0, 2, 3, 4)) !== 'string') {
    throw new Error('l10n.date/time liefern keine formatierten Strings.');
}
if (l10n.lower('ÄÖÜ') !== 'äöü') {
    throw new Error('l10n.lower nutzt nicht die Locale.');
}

// pdfjs-loader: assetUrl mit appId, load() lazy (import wird im Test nicht ausgefuehrt).
if (typeof shared.pdfjs?.load !== 'function' || typeof shared.pdfjs?.assetUrl !== 'function') {
    throw new Error('Das gebündelte pdfjs-loader-Modul fehlt.');
}
if (shared.pdfjs.assetUrl('pdf.min.mjs') !== `/index.php/apps/${appId}/js/vendor/pdfjs/pdf.min.mjs`) {
    throw new Error('pdfjs.assetUrl nutzt nicht die app-spezifische js/vendor/pdfjs-Adresse.');
}
if (shared.pdfjs.assetUrl('cmaps/') !== `/index.php/apps/${appId}/js/vendor/pdfjs/cmaps/`) {
    throw new Error('pdfjs.assetUrl bildet die CMap-URL nicht korrekt.');
}

// tabs.js: ARIA-Tablist-Verhalten gegen das Fake-DOM.
const panel = makeElement('p1');
panel.hidden = true;
const panel2 = makeElement('p2');
const tab1 = makeElement('t1');
tab1.setAttribute('role', 'tab');
tab1.setAttribute('aria-controls', 'p1');
tab1.setAttribute('aria-selected', 'true');
const tab2 = makeElement('t2');
tab2.setAttribute('role', 'tab');
tab2.setAttribute('aria-controls', 'p2');
tab2.setAttribute('aria-selected', 'false');
const tablist = makeElement('tl');
tablist.setAttribute('role', 'tablist');
tablist.querySelectorAll = () => [tab1, tab2];
tab1.listeners = {}; tab2.listeners = {};
elements['p1'] = panel; elements['p2'] = panel2; elements['tl'] = tablist;
document.querySelectorAll = (sel) => (sel === '[role="tablist"] [role="tab"]' ? [tab1, tab2] : []);
let changed = null;
const tabs = new shared.ui.Tabs({ root: document, onChange: (tab) => { changed = tab.id; } });
if (tabs.tabs.length !== 2) {
    throw new Error('Tabs findet die role=tab-Elemente nicht.');
}
tabs.activate(tab2, false);
if (tab2.getAttribute('aria-selected') !== 'true' || tab1.getAttribute('aria-selected') !== 'false'
    || tab2.getAttribute('tabindex') !== '0' || tab1.getAttribute('tabindex') !== '-1'
    || panel2.hidden !== false || panel.hidden !== true || changed !== 't2') {
    throw new Error('Tabs.activate schaltet aria-selected/tabindex/panel/onChange nicht korrekt.');
}
tab2.listeners.keydown[0]({ key: 'ArrowRight', preventDefault() {} });
if (tab1.getAttribute('aria-selected') !== 'true' || !tab1.focused) {
    throw new Error('Tabs-Tastaturnavigation (ArrowRight) rotiert nicht korrekt.');
}
tab1.listeners.keydown[0]({ key: 'End', preventDefault() {} });
if (tab2.getAttribute('aria-selected') !== 'true') {
    throw new Error('Tabs-Tastaturnavigation (End) springt nicht auf den letzten Tab.');
}

const client = new shared.api.ApiClient({ appId });
const response = await client.request('/api/ping', { method: 'POST', body: '{}' });
if (response.ok !== true || requests.length !== 1) {
    throw new Error('Der gebündelte ApiClient erhält keine erfolgreiche Antwort.');
}
if (requests[0].url !== `/index.php/apps/${appId}/api/ping`
    || requests[0].options.headers.requesttoken !== 'synthetic-token') {
    throw new Error('Der gebündelte ApiClient bewahrt URL- und CSRF-Vertrag nicht.');
}

const notice = new shared.ui.Notice('notice', {
    baseClass: 'notice',
    typeClassPrefix: 'notice--',
});
notice.success('Bereit');
if (noticeElement.textContent !== 'Bereit' || noticeElement.hidden || noticeElement.className !== 'notice notice--success') {
    throw new Error('Die gebündelte Notice bewahrt den sichtbaren Erfolgszustand nicht.');
}

// Generisches Overlay: Styles-Injektion, Öffnen per Trigger, Escape, Fokus.
elements['ov'] = makeElement('ov');
elements['ov'].hidden = true;
elements['trig'] = makeElement('trig');
elements['close'] = makeElement('close');
let opened = 0;
const overlay = new shared.ui.Overlay({ overlayId: 'ov', triggerId: 'trig', closeId: 'close', onOpen: () => { opened += 1; } });
const overlayStyles = appendedStyles.filter((node) => node.textContent.includes('.flz-shared-overlay'));
const appShellStyles = appendedStyles.filter((node) => node.textContent.includes('.flz-app-shell'));
if (overlayStyles.length !== 1) {
    throw new Error('Die Overlay-Styles werden nicht genau einmal injiziert.');
}
if (appShellStyles.length !== 1 || !appShellStyles[0].textContent.includes('.flz-tabs')) {
    throw new Error('Die App-Shell-Styles werden nicht genau einmal injiziert.');
}
const componentStyles = appendedStyles.filter((node) => node.textContent.includes('.flz-table'));
if (componentStyles.length !== 1 || !componentStyles[0].textContent.includes('.flz-box')) {
    throw new Error('Die Komponenten-Styles werden nicht genau einmal injiziert.');
}
await elements['trig'].listeners.click[0]({ target: elements['trig'] });
if (elements['ov'].hidden !== false || elements['trig'].getAttribute('aria-expanded') !== 'true' || !elements['close'].focused || opened !== 1) {
    throw new Error('Das Overlay öffnet nicht korrekt.');
}
await docListeners.keydown[0]({ key: 'Escape' });
if (elements['ov'].hidden !== true || elements['trig'].getAttribute('aria-expanded') !== 'false' || !elements['trig'].focused) {
    throw new Error('Escape schließt das Overlay nicht korrekt.');
}

// AdminAccessOverlay: Historie beim Öffnen laden, Erteilen, Widerrufen.
const calls = [];
const grant = { targetUid: 'admin1', grantedBy: 'dpo1', startsAt: '2020-01-01T00:00:00Z', endsAt: '2099-01-01T00:00:00Z', revokedAt: null };
const adminApi = {
    getState: async () => { calls.push(['GET']); return { history: [grant] }; },
    activate: async (uid, minutes) => { calls.push(['POST', uid, minutes]); },
    revoke: async (uid) => { calls.push(['DELETE', uid]); },
};
elements['aa-ov'] = makeElement('aa-ov');
elements['aa-ov'].hidden = true;
elements['aa-trig'] = makeElement('aa-trig');
elements['aa-close'] = makeElement('aa-close');
const form = makeElement('aa-form');
form._fields = { enabled: 'on', targetUid: ' admin1 ', durationMinutes: '60' };
form.elements = { enabled: { checked: true } };
elements['aa-form'] = form;
const history = makeElement('aa-history');
elements['aa-history'] = history;
const status = makeElement('aa-status');
elements['aa-status'] = status;
new shared.ui.AdminAccessOverlay({
    overlayId: 'aa-ov', triggerId: 'aa-trig', closeId: 'aa-close',
    formId: 'aa-form', historyId: 'aa-history', statusId: 'aa-status', api: adminApi,
});
if (calls.length !== 0) throw new Error('Vor dem Öffnen des Overlays wird nichts geladen.');
await elements['aa-trig'].listeners.click[0]({ target: elements['aa-trig'] });
if (JSON.stringify(calls) !== JSON.stringify([['GET']]) || history.children.length !== 1) {
    throw new Error('Das Öffnen lädt die Freigabehistorie nicht genau einmal.');
}
const revokeButton = history.children[0].children[5].children[0];
if (!revokeButton || revokeButton.textContent !== 'Widerrufen' || revokeButton.dataset.revokeUid !== 'admin1') {
    throw new Error('Aktive Freigabe bietet keinen Widerrufen-Button.');
}
await form.listeners.submit[0]({ preventDefault() {} });
revokeButton._closest = revokeButton;
await history.listeners.click[0]({ target: revokeButton });
if (JSON.stringify(calls) !== JSON.stringify([['GET'], ['POST', 'admin1', 60], ['GET'], ['DELETE', 'admin1'], ['GET']])) {
    throw new Error('AdminAccessOverlay ruft die API nicht im erwarteten Vertrag auf.');
}
if (status.textContent !== 'Der Vollzugriff wurde widerrufen.' || status.getAttribute('role') !== 'status') {
    throw new Error('AdminAccessOverlay bestätigt den Widerruf nicht verständlich.');
}

console.log('isolated browser runtime contract passed');
