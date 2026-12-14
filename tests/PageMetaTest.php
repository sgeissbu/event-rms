<?php
declare(strict_types=1);

use App\Service\PageMeta;
use App\Service\Theme;

return [
    'Favicon ist ein SVG-Data-URI in den Vereinsfarben' => function (): void {
        $uri = PageMeta::favicon('TSV', '#1D4ED8', '#F59E0B');
        assert_true(str_starts_with($uri, 'data:image/svg+xml,'), 'Data-URI fehlt');
        $svg = rawurldecode(substr($uri, strlen('data:image/svg+xml,')));
        assert_true(str_contains($svg, 'fill="#1D4ED8"'), 'Hintergrundfarbe fehlt: ' . $svg);
        assert_true(str_contains($svg, 'fill="#F59E0B"'), 'Textfarbe fehlt: ' . $svg);
    },
    'Ungültige Farben fallen auf Fallback zurück' => function (): void {
        $svg = rawurldecode(substr(PageMeta::favicon('AB', 'krumm', 'nein'), strlen('data:image/svg+xml,')));
        assert_true(str_contains($svg, 'fill="' . Theme::FALLBACK_PRIMARY . '"'), 'Fallback-Hintergrund fehlt: ' . $svg);
        assert_true(str_contains($svg, 'fill="#FFFFFF"'), 'Fallback-Textfarbe fehlt: ' . $svg);
    },
    'Initialen werden auf 2 Zeichen gekürzt, Schriftgrösse passt sich an' => function (): void {
        $zwei = rawurldecode(substr(PageMeta::favicon('ABCDEFG', '#1D4ED8', '#FFFFFF'), strlen('data:image/svg+xml,')));
        assert_true(str_contains($zwei, '>AB</text>'), 'Initialen nicht gekürzt: ' . $zwei);
        assert_true(str_contains($zwei, 'font-size="28"'), 'font-size 28 fehlt: ' . $zwei);
        $eins = rawurldecode(substr(PageMeta::favicon('A', '#1D4ED8', '#FFFFFF'), strlen('data:image/svg+xml,')));
        assert_true(str_contains($eins, '>A</text>'), 'Einzel-Initial fehlt: ' . $eins);
        assert_true(str_contains($eins, 'font-size="34"'), 'font-size 34 fehlt: ' . $eins);
    },
    'Sonderzeichen in den Initialen werden XML-escaped' => function (): void {
        $svg = rawurldecode(substr(PageMeta::favicon('<&', '#1D4ED8', '#FFFFFF'), strlen('data:image/svg+xml,')));
        assert_true(!str_contains($svg, '<&'), 'Rohes <& steht im SVG: ' . $svg);
        assert_true(str_contains($svg, '&lt;&amp;'), 'Kein XML-Escaping: ' . $svg);
    },
    'Ohne Anlass wird nur der Vereinsname beschrieben' => function (): void {
        assert_same('Turnverein Sonnberg', PageMeta::description(null, 'Turnverein Sonnberg'));
    },
    'Mit Tagline lautet die Beschreibung «Verein: tagline»' => function (): void {
        $event = ['tagline' => 'Frühlingslauf mit Applaus', 'starts_at' => '2026-03-28 13:30:00', 'location' => 'Sportplatz'];
        assert_same(
            'Turnverein Sonnberg: Frühlingslauf mit Applaus',
            PageMeta::description($event, 'Turnverein Sonnberg')
        );
    },
    'Ohne Tagline folgen Datum und Ort, ohne Ort kein « · »' => function (): void {
        $event = ['starts_at' => '2026-03-28 13:30:00', 'location' => 'Sportplatz'];
        assert_same(
            'Turnverein Sonnberg: Samstag, 28. März 2026, 13:30 Uhr · Sportplatz',
            PageMeta::description($event, 'Turnverein Sonnberg')
        );
        $ohneOrt = ['starts_at' => '2026-03-28 13:30:00'];
        assert_same(
            'Turnverein Sonnberg: Samstag, 28. März 2026, 13:30 Uhr',
            PageMeta::description($ohneOrt, 'Turnverein Sonnberg')
        );
    },
    'Sehr langer Text wird auf höchstens 200 Zeichen gekürzt' => function (): void {
        $event = ['tagline' => str_repeat('x', 300), 'starts_at' => '2026-03-28 13:30:00'];
        $text = PageMeta::description($event, 'Turnverein Sonnberg');
        assert_true(mb_strlen($text) <= 200, 'Zu lang: ' . mb_strlen($text) . ' Zeichen');
        assert_same('…', mb_substr($text, -1), 'Endet nicht auf «…»');
    },
];
