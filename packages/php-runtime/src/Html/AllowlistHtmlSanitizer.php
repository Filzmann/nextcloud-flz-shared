<?php

declare(strict_types=1);

namespace Filzmann\Shared\Html;

/**
 * Serverseitiger HTML-Sanitizer für Rich-Text-Felder mit strikter Allowlist.
 *
 * Erlaubt ist eine strikte Tag-Allowlist; alle anderen Tags, alle Attribute
 * außer a[href] (nur http/https/mailto) sowie Event-Handler und style werden
 * entfernt. Script-/Style-Inhalte werden inklusive Inhalt entfernt. Nie
 * ungefiltertes HTML persistieren.
 */
final class AllowlistHtmlSanitizer {
    private const ALLOWED_TAGS = [
        'p', 'br', 'b', 'strong', 'i', 'em', 'u', 's',
        'ul', 'ol', 'li', 'a',
        'h1', 'h2', 'h3', 'blockquote', 'code', 'pre',
    ];

    private const ALLOWED_SCHEMES = ['http', 'https', 'mailto'];

    /**
     * @param string|null $html Roher HTML-Input (z. B. aus dem RTE-Feld)
     */
    public static function sanitize(?string $html): string {
        if (null === $html || '' === $html) {
            return '';
        }
        // Script-/Style-Inhalte komplett entfernen (inkl. Inhalt), nicht nur Tags.
        $html = (string)preg_replace('/<\s*(script|style)\b[^>]*>[\s\S]*?<\s*\/\s*\1\s*>/i', '', $html);
        $html = (string)preg_replace('/<\s*(script|style)\b[^>]*\/?>/i', '', $html);
        // Tag-artige Sequenzen durchgehen: nicht erlaubte Tags verwerfen,
        // erlaubte Tags neu mit gefilterten Attributen aufbauen.
        $result = (string)preg_replace_callback(
            '/<\s*(\/?)([a-zA-Z][a-zA-Z0-9]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/',
            static function (array $m): string {
                $closing = $m[1];
                $tag = strtolower($m[2]);
                if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                    return '';
                }
                if ('' !== $closing) {
                    return '</' . $tag . '>';
                }
                $attrs = $m[3];
                if ('a' === $tag) {
                    if ((string)preg_match_all('/href\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $attrs, $hm, PREG_SET_ORDER) > 0) {
                        foreach ($hm as $h) {
                            $url = trim($h[2] ?? $h[3] ?? $h[4] ?? '');
                            $scheme = strtolower((string)preg_replace('/^([a-zA-Z][a-zA-Z0-9+.-]*):.*/', '$1', $url));
                            if (in_array($scheme, self::ALLOWED_SCHEMES, true) && '' !== $url) {
                                return '<a href="' . htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
                            }
                        }
                    }
                    // a ohne gültiges href: Attribut verwerfen, Tag als harmloses <a> behalten.
                }
                // br ist void, alle anderen erlaubten Tags Keep-Opening ohne Attribute.
                return '<' . $tag . '>';
            },
            $html
        );
        return trim($result);
    }
}
