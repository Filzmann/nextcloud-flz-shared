<?php

declare(strict_types=1);

namespace Filzmann\Shared\Ui;

/**
 * Gemeinsames Admin-Access-Overlay (ADR 0004) als UI-Element.
 *
 * Rendert die Shell (flz-shared-overlay > panel > head > content), den
 * Warnungsblock, das Freigabe-Formular und die Historie-Tabelle. Texte,
 * IDs und Zusatzflags bleiben app-spezifisch und werden ueber $config
 * bzw. $flags geliefert, damit bestehende Oberflaechen unveraendert bleiben.
 */
final class AdminAccessOverlay
{
    /**
     * @param array $config Texte und Schalter:
     *  - id_prefix (string, z. B. 'flz-planer')
     *  - title (string) Ueberschrift des Overlays
     *  - close_label (string) aria-label/title des Schliessen-Buttons
     *  - close_icon (string, default '×'), close_icon_html (string, raw, z. B. span-wrappedes Icon)
     *  - heading_level (2|3, default 2) fuer Titel, section_heading_level (default heading_level)
     *  - warning_paragraphs (string[]) HTML-freie Absaetze des Warnungsblocks
     *  - manage_heading (string)
     *  - manage_text (string)
     *  - field_uid_label, field_duration_label, duration_options (array value=>label),
     *    field_enabled_label, submit_label
     *  - status_id_suffix (string, default 'full-access-status')
     *  - history_tbody_id_suffix (string, default 'full-access-history')
     *  - table_caption (string), table_headers (string[]), table_loading (string)
     *  - section_class, button_class, heading_level (2|3), extra_section_html (string, default '')
     *  - section_id (string, default 'full-access'; '' = ohne id-Attribut), form_class (string, default '')
     *  - section_content_wrap_class (string, default '') umschliesst den Section-Inhalt nach der Ueberschrift
     *  - status_class (string, default '')
     *  - close_button_class (string, default ''), table_wrap_class (string, default 'flz-shared-overlay__table-wrap'),
     *    table_class (string, default 'flz-shared-overlay__table'; '' = ohne class-Attribut),
     *    table_wrap_extra_attrs (string, raw, default ''), section_extra_attrs (string, default '')
     *  - show_form / show_history (bool, default = $showManage) fuer getrennte Formular-/Historie-Schalter
     *  - status_position ('before_table' default | 'after_table')
     * @param bool $showWarning zeigt den Warnungsblock
     * @param bool $showManage zeigt den Freigabebereich (Formular + Historie)
     */
    public static function render(array $config, bool $showWarning, bool $showManage): string
    {
        $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $prefix = (string)($config['id_prefix'] ?? 'app');
        $id = static fn(string $name): string => $prefix . '-' . $name;

        $title = (string)($config['title'] ?? 'Zeitlich begrenzter Admin-Vollzugriff');
        $closeLabel = (string)($config['close_label'] ?? 'Schließen');
        $closeIcon = (string)($config['close_icon'] ?? '×');
        $sectionClass = (string)($config['section_class'] ?? '');
        $buttonClass = (string)($config['button_class'] ?? 'primary');
        $headingLevel = (int)($config['heading_level'] ?? 2) === 3 ? 3 : 2;
        $sectionHeadingLevel = (int)($config['section_heading_level'] ?? $headingLevel) === 3 ? 3 : 2;
        $sectionClassAttr = $sectionClass !== '' ? ' class="' . $e($sectionClass) . '"' : '';
        $buttonClassAttr = $buttonClass !== '' ? ' class="' . $e($buttonClass) . '"' : '';
        $closeButtonClass = (string)($config['close_button_class'] ?? '');
        $closeButtonClassAttr = $closeButtonClass !== '' ? ' class="' . $e($closeButtonClass) . '"' : '';
        $tableWrapClass = (string)($config['table_wrap_class'] ?? 'flz-shared-overlay__table-wrap');
        $tableClass = (string)($config['table_class'] ?? 'flz-shared-overlay__table');
        $tableClassAttr = $tableClass !== '' ? ' class="' . $e($tableClass) . '"' : '';
        $tableWrapExtraAttrs = (string)($config['table_wrap_extra_attrs'] ?? '');
        $sectionExtraAttrs = (string)($config['section_extra_attrs'] ?? '');
        $sectionId = (string)($config['section_id'] ?? 'full-access');
        $sectionIdAttr = $sectionId !== '' ? ' id="' . $e($id($sectionId)) . '"' : '';
        $formClass = (string)($config['form_class'] ?? '');
        $formClassAttr = $formClass !== '' ? ' class="' . $e($formClass) . '"' : '';
        $sectionContentWrapClass = (string)($config['section_content_wrap_class'] ?? '');
        $statusClass = (string)($config['status_class'] ?? '');
        $statusClassAttr = $statusClass !== '' ? ' class="' . $e($statusClass) . '"' : '';

        $html = '<div id="' . $e($id('admin-access-overlay')) . '" class="flz-shared-overlay" hidden>'
            . '<div class="flz-shared-overlay__panel" role="dialog" aria-modal="true" aria-labelledby="' . $e($id('admin-access-overlay-title')) . '">'
            . '<div class="flz-shared-overlay__head">'
            . '<h' . $headingLevel . ' id="' . $e($id('admin-access-overlay-title')) . '">' . $e($title) . '</h' . $headingLevel . '>'
            . '<button type="button" id="' . $e($id('admin-access-overlay-close')) . '"' . $closeButtonClassAttr . ' aria-label="' . $e($closeLabel) . '" title="' . $e($closeLabel) . '">'
            . (isset($config['close_icon_html']) ? (string)$config['close_icon_html'] : $e($closeIcon)) . '</button>'
            . '</div>'
            . '<div class="flz-shared-overlay__content">';

        if ($showWarning) {
            $html .= '<div class="flz-shared-overlay__warning">';
            if (isset($config['warning_html'])) {
                // App-konstantes Markup (z. B. <strong>-Auszeichnung) wird 1:1 uebernommen.
                $html .= (string)$config['warning_html'];
            } else {
                foreach ((array)($config['warning_paragraphs'] ?? []) as $paragraph) {
                    $html .= '<p>' . $e((string)$paragraph) . '</p>';
                }
            }
            $html .= '</div>';
        }

        if ($showManage) {
            $showForm = (bool)($config['show_form'] ?? true);
            $showHistory = (bool)($config['show_history'] ?? true);
            $statusHtml = '<p id="' . $e($id((string)($config['status_id_suffix'] ?? 'full-access-status'))) . '"' . $statusClassAttr . ' role="status" aria-live="polite"></p>';
            $historyHtml = '<div class="' . $e($tableWrapClass) . '"' . $tableWrapExtraAttrs . '><table' . $tableClassAttr . '>'
                . '<caption>' . $e((string)($config['table_caption'] ?? '')) . '</caption>'
                . '<thead><tr>';
            foreach ((array)($config['table_headers'] ?? []) as $header) {
                $historyHtml .= '<th>' . $e((string)$header) . '</th>';
            }
            $colspan = max(1, count((array)($config['table_headers'] ?? [])));
            $historyHtml .= '</tr></thead>'
                . '<tbody id="' . $e($id((string)($config['history_tbody_id_suffix'] ?? 'full-access-history'))) . '"><tr><td colspan="' . $colspan . '">' . $e((string)($config['table_loading'] ?? '')) . '</td></tr></tbody>'
                . '</table></div>';

            $html .= '<section' . $sectionIdAttr . $sectionClassAttr . $sectionExtraAttrs . ' aria-labelledby="' . $e($id('full-access-heading')) . '">'
                . '<h' . $sectionHeadingLevel . ' id="' . $e($id('full-access-heading')) . '">' . $e((string)($config['manage_heading'] ?? 'Freigabesteuerung')) . '</h' . $sectionHeadingLevel . '>';
            if ($sectionContentWrapClass !== '') {
                $html .= '<div class="' . $e($sectionContentWrapClass) . '">';
            }
            $html .= '<p>' . $e((string)($config['manage_text'] ?? '')) . '</p>';
            if ($showForm) {
                $html .= '<form id="' . $e($id('full-access-form')) . '"' . $formClassAttr . '>'
                    . '<label>' . $e((string)($config['field_uid_label'] ?? 'Admin-Benutzerkennung')) . ' <input name="targetUid" required maxlength="64" autocomplete="off"></label>'
                    . '<label>' . $e((string)($config['field_duration_label'] ?? 'Dauer'))
                    . '<select name="durationMinutes" required>';
                foreach ((array)($config['duration_options'] ?? ['60' => '1 Stunde', '240' => '4 Stunden', '480' => '8 Stunden', '1440' => '24 Stunden']) as $value => $label) {
                    $html .= '<option value="' . $e((string)$value) . '">' . $e((string)$label) . '</option>';
                }
                $html .= '</select></label>'
                    . '<label><input id="' . $e($id('full-access-enabled')) . '" name="enabled" type="checkbox" required> ' . $e((string)($config['field_enabled_label'] ?? 'Vollzugriff für diesen Zeitraum aktivieren')) . '</label>'
                    . '<button type="submit"' . $buttonClassAttr . '>' . $e((string)($config['submit_label'] ?? 'Freigabe aktivieren')) . '</button>'
                    . '</form>';
            }
            if (($config['status_position'] ?? 'before_table') === 'after_table') {
                if ($showHistory) {
                    $html .= $historyHtml;
                }
                $html .= $statusHtml;
            } else {
                $html .= $statusHtml;
                if ($showHistory) {
                    $html .= $historyHtml;
                }
            }
            if ($sectionContentWrapClass !== '') {
                $html .= '</div>';
            }
            $html .= '</section>';
        }

        $extra = (string)($config['extra_section_html'] ?? '');
        if ($extra !== '') {
            $html .= $extra;
        }

        $html .= '</div></div></div>';
        return $html;
    }
}
