(function() {
    'use strict';

    window.OCA = window.OCA || {};
    window.OCA.__APP_NAMESPACE__ = window.OCA.__APP_NAMESPACE__ || {};
    window.OCA.__APP_NAMESPACE__.Shared = window.OCA.__APP_NAMESPACE__.Shared || {};
    const shared = window.OCA.__APP_NAMESPACE__.Shared;

    // ARIA-Tabs (WAI-ARIA-Tab-Pattern): Klick + ArrowLeft/ArrowRight/Home/End,
    // aria-selected/tabindex-Roving, Panel-Umschaltung ueber aria-controls.
    // Optionen: root, tablistSelector, tabSelector, hash (Initialwahl per
    // Location-Hash), onChange(tab).
    class Tabs {
        constructor(options = {}) {
            this.root = options.root || document;
            this.tablistSelector = options.tablistSelector || '[role="tablist"]';
            this.tabSelector = options.tabSelector || '[role="tab"]';
            this.useHash = options.hash === true;
            this.onChange = typeof options.onChange === 'function' ? options.onChange : null;
            this.tabs = [];
            this.refresh();
        }

        refresh() {
            this.tabs = Array.from(this.root.querySelectorAll(this.tablistSelector + ' ' + this.tabSelector));
            for (const tab of this.tabs) {
                if (tab.dataset.flzSharedTabsBound === '1') {
                    continue;
                }
                tab.dataset.flzSharedTabsBound = '1';
                tab.addEventListener('click', () => this.activate(tab, false));
                tab.addEventListener('keydown', (event) => this.onKeydown(event, tab));
            }
            if (this.tabs.length > 0 && !this.tabs.some((tab) => tab.getAttribute('aria-selected') === 'true')) {
                const hashTarget = this.useHash ? this.hashTarget(window.location?.hash || '') : null;
                const selected = (hashTarget && this.tabs.find((tab) => {
                    const panel = this.panelFor(tab);
                    return panel && (panel === hashTarget || panel.contains(hashTarget));
                })) || this.tabs[0];
                this.activate(selected, false);
            }
        }

        panelFor(tab) {
            const panelId = tab.getAttribute('aria-controls');
            return panelId ? this.root.getElementById(panelId) : null;
        }

        hashTarget(hash) {
            if (!hash.startsWith('#') || hash.length < 2) {
                return null;
            }
            try {
                return this.root.getElementById(decodeURIComponent(hash.slice(1)));
            } catch (error) {
                return null;
            }
        }

        activate(target, focus = false) {
            for (const tab of this.tabs) {
                const selected = tab === target;
                tab.setAttribute('aria-selected', selected ? 'true' : 'false');
                tab.setAttribute('tabindex', selected ? '0' : '-1');
                const panel = this.panelFor(tab);
                if (panel) {
                    panel.hidden = !selected;
                }
            }
            if (focus) {
                target.focus();
            }
            if (this.onChange) {
                this.onChange(target);
            }
        }

        onKeydown(event, tab) {
            const index = this.tabs.indexOf(tab);
            if (index < 0) {
                return;
            }
            let targetIndex = null;
            if (event.key === 'ArrowLeft') {
                targetIndex = (index - 1 + this.tabs.length) % this.tabs.length;
            } else if (event.key === 'ArrowRight') {
                targetIndex = (index + 1) % this.tabs.length;
            } else if (event.key === 'Home') {
                targetIndex = 0;
            } else if (event.key === 'End') {
                targetIndex = this.tabs.length - 1;
            }
            if (targetIndex === null) {
                return;
            }
            event.preventDefault();
            this.activate(this.tabs[targetIndex], true);
        }
    }

    shared.ui = shared.ui || {};
    shared.ui.Tabs = Tabs;
})();
