(function() {
    window.OCA = window.OCA || {};
    window.OCA.__APP_NAMESPACE__ = window.OCA.__APP_NAMESPACE__ || {};
    window.OCA.__APP_NAMESPACE__.Shared = window.OCA.__APP_NAMESPACE__.Shared || {};
    const shared = window.OCA.__APP_NAMESPACE__.Shared;

    // Basis-CSS fuer wiederkehrende Komponenten (form follows function):
    // Tabellen, einklappbare Bereiche, Button-Reihen, Boxen/Cards.
    // Apps duerfen einzelne Deklarationen lokal ueberschreiben.
    const COMPONENTS_STYLE_ID = 'flz-shared-components-styles';
    const COMPONENTS_CSS = [
        '.flz-table-wrap{overflow-x:auto;}',
        '.flz-table{width:100%;border-collapse:collapse;}',
        '.flz-table th,.flz-table td{border:1px solid var(--color-border);padding:4px 8px;text-align:left;vertical-align:top;}',
        '.flz-table-wrap .flz-table thead th{position:sticky;top:0;background:var(--color-main-background);}',
        '.flz-details summary{cursor:pointer;}',
        '.flz-details summary:focus-visible{outline:3px solid var(--color-primary-element);outline-offset:2px;}',
        '.flz-buttonset{display:inline-flex;flex-wrap:wrap;align-items:center;gap:8px;}',
        '.flz-box{border:1px solid var(--color-border);border-radius:var(--border-radius,6px);padding:12px;background:var(--color-main-background);}',
        '.flz-icon-btn{display:inline-flex;align-items:center;justify-content:center;padding:0;cursor:pointer;}',
        '.flz-icon-btn:focus-visible{outline:3px solid var(--color-primary-element);outline-offset:2px;}',
        '.flz-icon-btn--danger:hover,.flz-icon-btn--danger:focus-visible{color:var(--color-error);}',
    ].join('\n');

    // Konforme Icon-Benennung: Nextcloud-Core-Klassen "icon icon-<name>".
    // Erlaubte Aktions-Icons (kanonische Menge, form follows function):
    const ICONS = ['add', 'checkmark', 'delete', 'rename', 'info', 'close', 'user', 'calendar-dark', 'search', 'arrow-previous', 'arrow-next'];


    function injectComponentStyles() {
        if (typeof document === 'undefined' || !document.head || !document.createElement || !document.getElementById) {
            return;
        }
        if (document.getElementById(COMPONENTS_STYLE_ID)) {
            return;
        }
        const style = document.createElement('style');
        style.id = COMPONENTS_STYLE_ID;
        style.textContent = COMPONENTS_CSS;
        document.head.appendChild(style);
    }

    shared.components = {
        styleId: COMPONENTS_STYLE_ID,
        css: COMPONENTS_CSS,
        icons: ICONS,
        inject: injectComponentStyles,
    };
    injectComponentStyles();
})();
