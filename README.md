# FLZ Shared Packages

Dieses eigenständig versionierte Quellrepository enthält ausschließlich
zustandslose Kategorie-A-Bausteine nach ADR 0001. Es ist keine Nextcloud-App
und wird nicht als gemeinsame Laufzeit installiert.

## Pakete

- `packages/php-runtime`: Composer-Paket `filzmann/shared-runtime` mit
  `ApiResponder`, `ModelApiTrait`, `AppLogger`, den Provisioning-Services und
  den Modulen `AdminAccess` (app-lokaler zeitlich begrenzter Admin-Vollzugriff
  nach ADR 0004: Service, generischer Controller, DB-Repository mit
  injizierbarem Tabellennamen, Manager-Policy), `SuiteNavigation`
  (orgsuite-SuiteMenuCapability-Consumer-Regel: `SuiteMenuReader` +
  `StandaloneNavigationListener`) und `Permission\V1` (neutraler
  Gruppen-Berechtigungsmodell-Vertrag: Scope-/Operations-Enums,
  `GroupPermissionLine`/`GroupPermissionModel`, `GroupPermissionModelProvider`,
  `RegisterGroupPermissionModelsEvent`).
- `packages/browser`: Browser-Paket `@filzmann/shared-browser` mit
  `ApiClient`, `Model`, `Repository`, kleinen UI-Primitives und der Overlay-/Admin-Access-Komponente.
- `packages/pdfjs`: zentrale gepinnte Quelle des Drittpakets
  `pdfjs-dist@6.2.108` (Kategorie A nach ADR 0001). `dist/` enthält die
  kuratierte Browser-Teilmenge, `dist-manifest.json` pinnt Baumhash und
  Dateizahl, `package.json`/`package-lock.json` pinnen die npm-Version mit
  sha512-Integrität. Consumer bündeln die Quelle app-lokal über
  `--component=pdfjs` (siehe Build); die app-seitige Wahrheit bleibt das
  jeweilige CycloneDX-Inventar der App.

Die Paketquellen verwenden neutrale Namespaces. Der reproduzierbare Build
erzeugt je Consumer eine app-spezifisch isolierte Laufzeitkopie, beispielsweise
`OCA\FlzUrlaub\Vendor\Filzmann\Shared` und
`window.OCA.FlzUrlaub.Shared`. Ein Consumer lädt niemals dieses Repository
oder einen benachbarten Workspace-Pfad zur Laufzeit.

## Build

```bash
php scripts/build-app-bundle.php \
  --app-id=flzurlaub \
  --app-namespace=FlzUrlaub \
  --target=/absoluter/pfad/zum/php-bundle \
  --browser-target=/absoluter/pfad/zum/app-js-bundle
```

Ohne `--browser-target` wird der Browser-Build unter `<target>/browser`
erzeugt. Bestehende Ziele werden bewusst nicht überschrieben. Der Build
schreibt einen stabilen Lock mit Paketname, Version, Quell-Digest und
Zielnamespace. Consumer-Repositories übernehmen nur diese gebaute,
versionierte Produktionsabhängigkeit und halten ihren Lock mit dem Release.

Ein reiner Browser-Consumer erzeugt sein app-lokales, vollständig
lieferfähiges Artefakt einschließlich Lock und Lizenz ohne ungenutzte
PHP-Laufzeitdateien. Dieser Build benötigt weder das PHP-Quellpaket noch
Composer:

```bash
php scripts/build-app-bundle.php \
  --component=browser \
  --app-id=flzcalendar \
  --app-namespace=FlzCalendar \
  --target=/absoluter/pfad/zur/app/js/shared
```

Das gepinnte Drittpaket pdf.js wird als Kategorie-A-Build-Abhängigkeit gebündelt.
Der Build prüft die zentrale Quelle gegen `dist-manifest.json` (Baumhash und
Dateizahl), kopiert sie byte-identisch in das Ziel und verweigert bestehende
Ziele. App-Namespace und Browser-Global sind hier nicht nötig, weil die Assets
als ES-Modul ohne globalen Namen geladen werden:

```bash
php scripts/build-app-bundle.php \
  --component=pdfjs \
  --app-id=brstunden \
  --target=/absoluter/pfad/zur/app/js/vendor/pdfjs
```

## Verbraucher

Verbraucher des Browser-Pakets (app-lokales Bundle mit Lock unter
`js/shared/flz-shared.lock.json`): `brsprechstundenbuch`, `brstunden`, `brtop`,
`flz_berichte`, `flz_data_protection`, `flz_dpa`, `flz_permission_matrix`,
`flz_prognose`, `flzbqplanung`, `flzcalendar`, `flzplaner`, `flzrecruitment`,
`flzroom`, `flzurlaub`.
Davon konsumieren das Modul `l10n` (Browser-Paket 0.2.0): `brsprechstundenbuch`,
`flz_berichte`, `flzcalendar`, `flz_dpa`, `flz_prognose`.
Davon konsumieren das Modul `pdfjs-loader` (Browser-Paket 0.3.0): `brstunden`,
`flzrecruitment` (jeweils mit app-lokalem `js/vendor/pdfjs`-Asset).
Davon konsumieren das Modul `tabs` (Browser-Paket 0.4.0, `shared.ui.Tabs`):
`brtop`, `flz_data_protection`, `flz_permission_matrix`, `flzbqplanung`,
`flzrecruitment`, `flzroom`.

Verbraucher des PHP-Runtime-Pakets (app-lokales Bundle mit Lock unter
`vendor/flz-shared/flz-shared.lock.json`): `brsprechstundenbuch`, `brstunden`,
`brtop`, `flz_akut`, `flz_berichte`, `flz_dpa`, `flz_kapazitaet`,
`flz_prognose`, `flzcalendar`, `flzplaner`, `flzroom`, `flzurlaub`,
`flzrecruitment`, `flzbqplanung`, `flz_data_protection`,
`flz_permission_matrix`.
Davon konsumieren das Modul `AdminAccess` (ADR 0004): `brtop`,
`flzcalendar` (nur Repository), `flzplaner`, `flzroom`, `flzurlaub`,
`flzrecruitment`, `flzbqplanung`, `flz_data_protection`,
`flz_permission_matrix`.
Davon konsumieren das Modul `SuiteNavigation` (0.5.0): `brsprechstundenbuch`,
`brstunden`, `flz_akut`, `flz_berichte`, `flz_dpa`, `flz_kapazitaet`,
`flz_prognose`, `flzcalendar`, `flzplaner`, `flzroom`, `flzurlaub`,
`flzrecruitment`, `flzbqplanung`, `flz_permission_matrix`.

Änderungen an gemeinsamen UI-Komponenten dürfen die bewährte Bedienung dieser
Verbraucher nicht unbemerkt verändern (Bedienungsbeständigkeit, siehe
`AGENTS.md`); jede sichtbare Änderung nennt diese Verbraucherliste und wird
je Verbraucher gegen das Release-Gate „Bedienungsregression“ geprüft.

## Prüfung

```bash
php tests/run.php
composer validate --strict packages/php-runtime/composer.json
node --check packages/browser/src/api-client.js
node --check packages/browser/src/model.js
node --check packages/browser/src/repository.js
node --check packages/browser/src/ui.js
node --check packages/browser/src/overlay.js
```

Der fokussierte Test beweist deterministische Ausgabe, isolierte PHP- und
Browser-Namen, Paketdigests, Lizenzmetadaten und die Auflösung durch genau
einen app-lokalen Autoloader. Er beweist keine Nextcloud-DI- oder
Installationsmatrix; diese bleibt Aufgabe jedes Consumers.

Der reine Browser-Build wurde zusätzlich nachträglich gegen den vorherigen
Builder aus Commit `1d27fed` geprüft: Der aktuelle Verhaltenstest scheitert
dort beim Zugriff auf das bewusst fehlende PHP-Quellpaket; mit dem aktuellen
Builder besteht er. Diese reproduzierte Regression belegt die behobene
Abhängigkeit, rekonstruiert aber keinen ursprünglichen zeitlichen
Red–Green-Ablauf. Dessen fehlender historischer Nachweis bleibt ausdrücklich
eine begründete Abweichung bei der Übernahme des bestehenden Arbeitsstands.

`LICENSE` enthält die vollständigen AGPL-3-Bedingungen und die Attribution;
der Build übernimmt diese Datei unverändert in jedes Consumer-Bundle.
