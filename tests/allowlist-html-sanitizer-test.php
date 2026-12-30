<?php

declare(strict_types=1);

// Charakterisierungstest (ausdrücklich als solcher deklariert, sofort grün):
// Er sichert das beobachtete Allowlist-Verhalten des Kategorie-A-Moduls
// Filzmann\Shared\Html\AllowlistHtmlSanitizer vor der Umstellung der Consumer
// (flzbqplanung Mail-Template Z63, flzibf Kurzbeschreibung) auf das gebündelte
// Vendor-Modul. Die erwarteten Ausgaben sind byte-gleiche Goldens der bisherigen
// app-lokalen Implementierung IbfHtmlSanitizer (Vergleich über 18 Inputs inkl.
// manipuliertem HTML: byte-identisch). Beweiswert: Allowlist-Verhalten und
// Negativfälle (script/on*/javascript:/Nicht-Allowlist-Tags) des Provider-Moduls.
// Blind: Bundle-Build und app-seitige Aufrufe (dafür Consumer-Tests der Apps).

require_once dirname(__DIR__) . '/packages/php-runtime/src/Html/AllowlistHtmlSanitizer.php';

use Filzmann\Shared\Html\AllowlistHtmlSanitizer;

function hsAssertSame(string $expected, string $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('AllowlistHtmlSanitizer-Test fehlgeschlagen: ' . $label . ' — erwartet ' . var_export($expected, true) . ', erhalten ' . var_export($actual, true));
    }
}

function hsAssertNotContains(string $needle, string $haystack, string $label): void
{
    if (str_contains($haystack, $needle)) {
        throw new RuntimeException('AllowlistHtmlSanitizer-Test fehlgeschlagen: ' . $label . ' — unerwartet enthalten: ' . $needle);
    }
}

// Grenzfälle: null/leer -> leer, reiner Klartext bleibt ohne Tags erhalten.
hsAssertSame('', AllowlistHtmlSanitizer::sanitize(null), 'null -> leer');
hsAssertSame('', AllowlistHtmlSanitizer::sanitize(''), 'leer -> leer');
hsAssertSame('Nur < Klartext & „Text“', AllowlistHtmlSanitizer::sanitize('Nur < Klartext & „Text“'), 'Klartext bleibt byte-gleich');

// Byte-gleiche Goldens der bisherigen Implementierung (Allowlist bleibt stabil).
hsAssertSame(
    '<p>Hallo <b>fett</b> <i>kursiv</i> <a href="https://example.org">ok</a><a>bad</a><a href="mailto:team@example.org">mail</a><ul><li>Punkt</li></ul></p>',
    AllowlistHtmlSanitizer::sanitize(
        '<p onclick="evil()">Hallo <b>fett</b> <i>kursiv</i> <script>alert(1)</script>'
        . '<img src=x onerror="evil()">'
        . '<a href="https://example.org" target="_blank">ok</a>'
        . '<a href="javascript:evil()">bad</a>'
        . '<a href="mailto:team@example.org">mail</a>'
        . '<ul><li>Punkt</li></ul></p><style>body{display:none}</style>'
    ),
    'Golden: Erlaubte Tags stabil, Attribute bis auf a[href] entfernt'
);
hsAssertSame(
    '<h1>H1</h1><h2>H2</h2><h3>H3</h3><blockquote>q</blockquote><pre><code>c</code></pre><br><u>u</u><s>s</s><strong>st</strong><em>e</em>',
    AllowlistHtmlSanitizer::sanitize('<h1>H1</h1><h2>H2</h2><h3>H3</h3><blockquote>q</blockquote><pre><code>c</code></pre><br><u>u</u><s>s</s><strong>st</strong><em>e</em>'),
    'Golden: volle Allowlist byte-gleich'
);

// Negativfälle (manipuliertes HTML): script/style inkl. Inhalt, Event-Handler,
// javascript:/data:/vbscript:-URLs, Nicht-Allowlist-Tags.
$dirty = '<SCRIPT>alert(1)</SCRIPT><style>*{display:none}</style>'
    . '<img src=x onerror="evil()"><div><span>x</span></div><iframe src="https://x"></iframe>'
    . '<a href="JaVaScRiPt:alert(1)">x</a><a href="data:text/html;base64,xx">z</a><a href="vbscript:x">v</a>'
    . '<a href="https://ex.example" onclick="x()" onmouseover="y">l</a>';
$clean = AllowlistHtmlSanitizer::sanitize($dirty);
hsAssertNotContains('<script', strtolower($clean), 'script-Tag entfernt (case-insensitive)');
hsAssertNotContains('alert(1)', $clean, 'script-Inhalt entfernt');
hsAssertNotContains('<style', strtolower($clean), 'style-Tag entfernt');
hsAssertNotContains('display:none', $clean, 'style-Inhalt entfernt');
hsAssertNotContains('onerror', $clean, 'onerror entfernt');
hsAssertNotContains('onclick', $clean, 'onclick entfernt');
hsAssertNotContains('onmouseover', $clean, 'onmouseover entfernt');
hsAssertNotContains('<img', $clean, 'img nicht in Allowlist');
hsAssertNotContains('<div', $clean, 'div nicht in Allowlist');
hsAssertNotContains('<span', $clean, 'span nicht in Allowlist');
hsAssertNotContains('<iframe', $clean, 'iframe nicht in Allowlist');
hsAssertNotContains('javascript:', strtolower($clean), 'javascript:-URL entfernt');
hsAssertNotContains('data:', strtolower($clean), 'data:-URL entfernt');
hsAssertNotContains('vbscript:', strtolower($clean), 'vbscript:-URL entfernt');
// a mit gültigem href behält genau das gefilterte href; alle anderen Attribute
// (auch Event-Handler am selben Tag) werden verworfen.
hsAssertSame(
    '<a href="https://ex.example">l</a>',
    AllowlistHtmlSanitizer::sanitize('<a href="https://ex.example" onclick="x()" onmouseover="y">l</a>'),
    'Golden: gültiges href bleibt, Event-Handler-Attribute desselben Tags werden verworfen'
);
hsAssertSame(
    '<a href="https://ok.example/path?q=1#f">y</a>',
    AllowlistHtmlSanitizer::sanitize('<a href="  https://ok.example/path?q=1#f" >y</a>'),
    'Golden: href mit umgebenden Leerzeichen wird getrimmt'
);
hsAssertSame(
    '<a>bad</a>',
    AllowlistHtmlSanitizer::sanitize('<a href="javascript:evil()">bad</a>'),
    'Golden: a mit javascript:-href wird zu harmlosem <a>'
);
