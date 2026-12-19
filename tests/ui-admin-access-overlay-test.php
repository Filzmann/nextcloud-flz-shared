<?php

declare(strict_types=1);

// Provider-Tests für das UI-Element Filzmann\Shared\Ui\AdminAccessOverlay.
// Invarianten: Shell/ARIA-Vertrag (role="dialog", aria-modal, aria-labelledby,
// verstecktes Overlay), Escaping aller Texte, Freigabe-Formular mit
// targetUid/durationMinutes/enabled, Historie-Tabelle, Flags schalten die
// Bloecke scharf, id_prefix steuert alle IDs.

require_once dirname(__DIR__) . '/packages/php-runtime/src/Ui/AdminAccessOverlay.php';

use Filzmann\Shared\Ui\AdminAccessOverlay;

$render = static function (array $config, bool $showWarning, bool $showManage): string {
    return AdminAccessOverlay::render($config, $showWarning, $showManage);
};

// 1. Volle Ansicht: Shell, Warnung, Formular, Historie
$html = $render([
    'id_prefix' => 'flz-planer',
    'title' => 'Zeitlich begrenzter Admin-Vollzugriff',
    'warning_paragraphs' => ['Kein fachlicher Admin-Vollzugriff aktiv.'],
    'table_headers' => ['Ziel-Admin', 'Freigegeben von'],
    'table_caption' => 'Protokollierte Admin-Vollzugriffszeiträume',
    'table_loading' => 'Freigaben werden geladen.',
], true, true);
foreach ([
    'id="flz-planer-admin-access-overlay" class="flz-shared-overlay" hidden',
    'role="dialog" aria-modal="true" aria-labelledby="flz-planer-admin-access-overlay-title"',
    '<h2 id="flz-planer-admin-access-overlay-title">Zeitlich begrenzter Admin-Vollzugriff</h2>',
    'id="flz-planer-admin-access-overlay-close"',
    'flz-shared-overlay__warning',
    'Kein fachlicher Admin-Vollzugriff aktiv.',
    'id="flz-planer-full-access-form"',
    'name="targetUid" required maxlength="64" autocomplete="off"',
    'name="durationMinutes" required',
    '<option value="1440">24 Stunden</option>',
    'name="enabled" type="checkbox" required',
    'id="flz-planer-full-access-status" role="status" aria-live="polite"',
    'id="flz-planer-full-access-history"',
    '<caption>Protokollierte Admin-Vollzugriffszeiträume</caption>',
    '<th>Ziel-Admin</th><th>Freigegeben von</th>',
    'colspan="2"',
] as $needle) {
    if (!str_contains($html, $needle)) {
        throw new RuntimeException('UI-Element fehlt: ' . $needle);
    }
}

// 2. Flags schalten scharf: ohne Warnung ohne Warning-Block, ohne Manage ohne Formular
$minimal = $render(['id_prefix' => 'x'], false, false);
if (str_contains($minimal, 'flz-shared-overlay__warning') || str_contains($minimal, '<form')) {
    throw new RuntimeException('Flags schalten nicht scharf.');
}
if (!str_contains($minimal, 'id="x-admin-access-overlay"')) {
    throw new RuntimeException('id_prefix steuert die IDs nicht.');
}

// 3. Escaping: Texte werden HTML-escaped
$escaped = $render(['id_prefix' => 'x', 'title' => '<b>T</b>'], false, false);
if (!str_contains($escaped, '&lt;b&gt;T&lt;/b&gt;') || str_contains($escaped, '<b>T</b>')) {
    throw new RuntimeException('Texte werden nicht escaped.');
}

// 4. Heading-Level und Extra-Attribute
$h3 = $render(['id_prefix' => 'x', 'heading_level' => 3, 'section_extra_attrs' => ' data-can-manage="true"'], false, true);
if (!str_contains($h3, '<h3 id="x-full-access-heading">') || !str_contains($h3, 'data-can-manage="true"')) {
    throw new RuntimeException('heading_level/section_extra_attrs werden nicht uebernommen.');
}

echo "ui-admin-access-overlay-test: OK\n";
