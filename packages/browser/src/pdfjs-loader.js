(function() {
    'use strict';

    window.OCA = window.OCA || {};
    window.OCA.__APP_NAMESPACE__ = window.OCA.__APP_NAMESPACE__ || {};
    window.OCA.__APP_NAMESPACE__.Shared = window.OCA.__APP_NAMESPACE__.Shared || {};
    const shared = window.OCA.__APP_NAMESPACE__.Shared;

    // Lädt die app-lokale pdfjs-Kopie (js/vendor/pdfjs, gebaut via
    // --component=pdfjs) und konfiguriert den Worker samt Font-/CMap-URLs.
    function assetUrl(path) {
        if (!window.OC?.linkTo) {
            throw new Error('Die lokale PDF.js-Adresse konnte nicht erzeugt werden.');
        }
        return window.OC.linkTo('__APP_ID__', `js/vendor/pdfjs/${path}`);
    }

    let pdfModulePromise = null;

    shared.pdfjs = {
        assetUrl,
        load(options = {}) {
            if (!options.fresh && pdfModulePromise) {
                return pdfModulePromise;
            }
            pdfModulePromise = import(assetUrl('pdf.min.mjs')).then((module) => {
                module.GlobalWorkerOptions.workerSrc = assetUrl('pdf.worker.min.mjs');
                module.GlobalWorkerOptions.standardFontDataUrl = assetUrl('standard_fonts/');
                module.GlobalWorkerOptions.cMapUrl = assetUrl('cmaps/');
                module.GlobalWorkerOptions.cMapPacked = true;
                return module;
            });
            return pdfModulePromise;
        },
    };
})();
