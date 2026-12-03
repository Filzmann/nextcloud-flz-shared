# Changelog

## 0.1.0 - unreleased

- Kategorie-A-Drittpaket `packages/pdfjs` aufgenommen: zentrale gepinnte
  Quelle von `pdfjs-dist@6.2.108` (package.json/package-lock.json mit
  sha512-Integrität, dist-manifest.json mit Baumhash und Dateizahl) plus
  Build-Komponente `--component=pdfjs`, die die geprüfte Quelle byte-identisch
  in das app-lokale `js/vendor/pdfjs` eines Consumers kopiert. Consumer:
  `brstunden`, `flzrecruitment` (identischer Baumhash 1cc5509c…, durch den
  Parent-Scanner pro PURL workspace-weit erzwungen).
- Kategorie-A-Quellpakete für PHP- und Browser-Basisbausteine angelegt.
- Deterministischen app-spezifischen Namespace-/Global-Build mit Paket-Lock
  und getrenntem Browser-Ausgabeziel eingeführt.
- Reproduzierbarkeit, Isolation und Autoload-Auflösung durch fokussierte Tests
  abgesichert.
- Reinen Browser-Build mit app-lokalem Paket-Lock, Quelldigest und Lizenz für
  Consumer ohne PHP-Bundle oder PHP-Quellpaketabhängigkeit ergänzt.
- Vollständigen AGPL-3-Lizenztext mit bestehender Attribution für Quell- und
  Consumer-Bundles aufgenommen.
