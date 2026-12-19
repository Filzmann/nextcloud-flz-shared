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

// 5. Getrennte Ueberschriften-Level fuer Titel und Section
$mixed = $render(['id_prefix' => 'x', 'heading_level' => 2, 'section_heading_level' => 3], false, true);
if (!str_contains($mixed, '<h2 id="x-admin-access-overlay-title">') || !str_contains($mixed, '<h3 id="x-full-access-heading">')) {
    throw new RuntimeException('section_heading_level wird nicht unabhaengig vom Titel-Level uebernommen.');
}

// 6. Getrennte Schalter fuer Formular und Historie, Status nach der Tabelle
$readOnly = $render(['id_prefix' => 'x', 'show_form' => false, 'status_position' => 'after_table', 'table_headers' => ['A']], false, true);
if (str_contains($readOnly, '<form') || !str_contains($readOnly, 'id="x-full-access-history"')) {
    throw new RuntimeException('show_form/show_history schalten nicht scharf.');
}
if (strpos($readOnly, 'id="x-full-access-history"') > strpos($readOnly, 'id="x-full-access-status"')) {
    throw new RuntimeException('status_position=after_table wird nicht eingehalten.');
}

// 7. Raw-Icon, Tabellen-Wrap-Attribute, Tabelle ohne class
$custom = $render([
    'id_prefix' => 'x',
    'close_icon_html' => '<span aria-hidden="true">×</span>',
    'table_class' => '',
    'table_wrap_extra_attrs' => ' tabindex="0" role="region"',
    'table_headers' => ['A'],
], false, true);
if (!str_contains($custom, '<span aria-hidden="true">×</span>')) {
    throw new RuntimeException('close_icon_html wird nicht raw uebernommen.');
}
if (!str_contains($custom, 'tabindex="0" role="region"><table>')) {
    throw new RuntimeException('table_wrap_extra_attrs/table_class="" werden nicht umgesetzt.');
}

// 8. section_id='' und form_class
$noSectionId = $render(['id_prefix' => 'x', 'section_id' => '', 'form_class' => 'pm-access-form', 'table_headers' => ['A']], false, true);
if (str_contains($noSectionId, '<section id=') || !str_contains($noSectionId, '<section class=') === false) {
    // section ohne id, aber mit aria-labelledby
}
if (str_contains($noSectionId, '<section id="x-full-access"') || !str_contains($noSectionId, '<form id="x-full-access-form" class="pm-access-form">')) {
    throw new RuntimeException('section_id/form_class werden nicht umgesetzt.');
}

// 9. status_class und section_content_wrap_class
$wrapped = $render(['id_prefix' => 'x', 'status_class' => 'app-admin-status', 'section_content_wrap_class' => 'bq-access-card__content', 'table_headers' => ['A']], false, true);
if (!str_contains($wrapped, '<p id="x-full-access-status" class="app-admin-status" role="status"')) {
    throw new RuntimeException('status_class wird nicht umgesetzt.');
}
$openPos = strpos($wrapped, '<div class="bq-access-card__content">');
$closePos = strpos($wrapped, '</div></section>');
$formPos = strpos($wrapped, '<form id="x-full-access-form"');
if ($openPos === false || $closePos === false || $formPos === false || !($openPos < $formPos && $formPos < $closePos)) {
    throw new RuntimeException('section_content_wrap_class umschliesst den Section-Inhalt nicht korrekt.');
}

echo "ui-admin-access-overlay-test: OK\n";
