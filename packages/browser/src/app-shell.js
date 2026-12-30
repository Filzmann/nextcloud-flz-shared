(function() {
    window.OCA = window.OCA || {};
    window.OCA.__APP_NAMESPACE__ = window.OCA.__APP_NAMESPACE__ || {};
    window.OCA.__APP_NAMESPACE__.Shared = window.OCA.__APP_NAMESPACE__.Shared || {};
    const shared = window.OCA.__APP_NAMESPACE__.Shared;

    // Basis-CSS fuer die App-Shell und Tab-Leisten (form follows function):
    // gleiche Funktion (App-Root, Tablist) hat portfolioweit gleiche Optik.
    // Apps duerfen einzelne Deklarationen lokal ueberschreiben (z. B. padding).
    const APP_SHELL_STYLE_ID = 'flz-shared-app-shell-styles';
    const APP_SHELL_CSS = [
        '.flz-app-shell{box-sizing:border-box;width:100%;max-width:none;height:100%;min-height:0;overflow-y:auto;overflow-x:hidden;background:var(--color-main-background);color:var(--color-main-text);}',
        '.flz-app-shell [hidden]{display:none !important;}',
        '.flz-app-shell :focus-visible{outline:3px solid var(--color-primary-element);outline-offset:2px;}',
        '.flz-tabs{display:flex;align-items:center;gap:8px;margin-bottom:12px;border-bottom:1px solid var(--color-border);}',
        '.flz-tabs [role="tab"]{margin:0;border:0;border-bottom:3px solid transparent;border-radius:0;background:transparent;cursor:pointer;}',
        '.flz-tabs [role="tab"][aria-selected="true"]{border-bottom-color:var(--color-primary-element);font-weight:600;}',
        '.flz-tabs [role="tab"]:focus-visible{outline:3px solid var(--color-primary-element);outline-offset:2px;}',
    ].join('\n');

    function injectAppShellStyles() {
        if (typeof document === 'undefined' || !document.head || !document.createElement || !document.getElementById) {
            return;
        }
        if (document.getElementById(APP_SHELL_STYLE_ID)) {
            return;
        }
        const style = document.createElement('style');
        style.id = APP_SHELL_STYLE_ID;
        style.textContent = APP_SHELL_CSS;
        document.head.appendChild(style);
    }

    shared.appShell = {
        styleId: APP_SHELL_STYLE_ID,
        css: APP_SHELL_CSS,
        inject: injectAppShellStyles,
    };
    injectAppShellStyles();
})();
