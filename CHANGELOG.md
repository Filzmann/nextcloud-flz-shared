# Changelog

## 0.12.0 - unreleased

- PHP-Runtime `AdminAccess`: Lese-/Verwaltungs-Rechte für die Freigabe-Historie getrennt (beauftragt 2026-12-29, Simon) — neues optionales Interface `TemporaryAdminAccessHistoryViewerPolicy::canViewGrantHistory()`; `TemporaryAdminAccessService::state()` liefert `history` nur noch bei entsprechendem Recht und meldet `canManageGrants` separat (Policies ohne das neue Interface erben das Verhalten implizit von `canManageGrants()`); `activate()`/`revoke()` bleiben Manager-only. `TemporaryAdminAccessController::status()` bildet die History robust ab. `GroupTemporaryAdminAccessManagerPolicy` implementiert das Viewer-Interface (Historie einsehbar für dieselbe Gruppe wie Verwaltung — auf Gruppenebene ist keine feinere Trennung konfigurierbar). Provider-Tests in `tests/admin-access-test.php` um Viewer-/Manager-Kombinationen ergänzt; `php tests/run.php` grün. Paketversion 0.11.0 → 0.12.0.

## 0.11.0 - unreleased

- PHP-Runtime `Permission\V1\GroupPermissionLine`: genau eine Operation pro Zeile (beauftragt 2026-12-29, Simon) — Berechtigungen sind einzeln getrennt; kombinierte Operationen (z. B. [read, write]) werden fail-closed abgelehnt. Transportformat bleibt `operations` mit genau einem Eintrag. Contract-Test um den Negativfall ergänzt; `php tests/run.php` grün.

- PHP-Runtime: neue neutrale Vertragsbausteine gegen app-übergreifende Duplikate (Audit KISS/DRY, beauftragt von Simon):
  - `Organization\V1\TeamGroupCodec`: kanonische Team-Erkennung für Assistenzteam-Gruppen (Präfix z. B. „ASN-“, Kürzel aus Unicode-Buchstaben/Ziffern, optionaler Familien-Suffix wie „-Urlaub“).
  - `Organization\V1\OrganizationDefinitionSnapshot`: read-only Projektion der flz_organization-V1-Definition (Hydration, Rollen-/Bereichs-Zugriffe, Team-Codec-Delegation) für Consumer wie flzplaner/flzurlaub.
  - `Organization\V1\OrganizationSnapshotClient`: fail-closed Consumer des flz_organization-V1-Runtime-Vertrags (ersetzt die app-lokalen `UnifiedOrganizationSnapshotSource`-Kopien in flzbqplanung/flzibf als dünne Delegaten).
  - `Dpa\V1\DpaDMarkClient`: fail-closed Consumer des flz_dpa-V1-Vertrags „dpa-d-marked“ (ersetzt drei app-lokale Kopien in flzplaner/flzcalendar/flz_akut).
  - `Capacity\V1\CapacityQueryClient`: fail-closed Client für flz_kapazitaet-V1 CapacityQueryEvent (within/partial/outside/unknown).
  - `Permission\V1\StoredRoleList`: JSON-Codec für gespeicherte Organigramm-Rollenlisten (fail-closed decode/isValid, kanonische Sortierung).
  - Tests: `tests/organization-snapshot-contract-test.php`, `tests/dpa-capacity-client-test.php`, `tests/organization-snapshot-client-test.php`; `tests/run.php` grün. Paketversion 0.10.0 → 0.11.0.

## 0.10.0 - unreleased

- PHP-Runtime: neues neutrales Vertragsmodul `Permission\V1` — gemeinsamer Gruppen-Berechtigungsmodell-Vertrag V1 (systemweit beauftragt 2026-12-29, Simon): `Contract` (NAME/VERSION `1.0`/CAPABILITY `group-permission-model`, fail-closed `supports()`), `PermissionScope` (own/group/foreign), `PermissionOperation` (read/write/execute/delete; beide Enums mit kanonischer Legacy-Map und fail-closed `fromString()`), `GroupPermissionLine` (Objekttyp, Label, Detail, Scope, Operationen, serialisierbarer Bedingungsbaum, Quelle, Vertrauensstufe; verlustfreier `toArray()`/`fromArray()`-Roundtrip), `GroupPermissionModel` (App-ID + Zeilen, Vertragsprüfung fail-closed), `GroupPermissionModelProvider` (Deskriptor + `collectModel()`) und `RegisterGroupPermissionModelsEvent` (Registrierung fail-closed bei falscher Version/Capability/doppelter App-ID). Damit liefern Apps ihr own/group/foreign-Berechtigungsmodell standardisiert aus; Consumer (z. B. flz_permission_matrix) rendern daraus Berechtigungszeilen. Provider-Contract-Test `tests/group-permission-model-contract-test.php` (Roundtrips, Negativfälle, Event-Registrierung); `tests/run.php` grün. Paketversion 0.9.3 → 0.10.0.

## 0.7.0 - unreleased

- PHP-Runtime: neues Modul `Html` mit `AllowlistHtmlSanitizer` (Kategorie A nach
  ADR-0001: zwei semantisch gleiche Consumer — flzbqplanung Mail-Template Z63,
  flzibf Kurzbeschreibung). Strikte Tag-Allowlist; alle Attribute außer `a[href]`
  (nur http/https/mailto), Event-Handler, `style` sowie `script`-/`style`-Inhalte
  werden entfernt. Byte-gleiche Ausgabe zur bisherigen app-lokalen
  Implementierung `IbfHtmlSanitizer` (Vergleich über 18 Inputs inkl.
  manipuliertem HTML). Charakterisierender Contract-Test
  `tests/allowlist-html-sanitizer-test.php` (Golden-Ausgaben + Negativfälle).

## 0.6.0 - unreleased

- PHP-Runtime: neuer Service `BrRoleGroupDetector` — kanonische Erkennung vorhandener
  BR-Rollen-Gruppen (Mitglied/Vorsitz/Stellvertretung) über Namensmuster plus Priorität
  für Vertragsgruppen (z. B. flz_organization-Identitätsgruppen). Apps sollen beim
  Installieren/Erststart vorhandene passende Gruppen wiederverwenden statt Duplikate
  anzulegen. Test `tests/br-role-group-detector-test.php`.

## 0.5.0 - unreleased

- Browser-Paket 0.4.0: neues Modul `tabs.js` (`shared.ui.Tabs`: ARIA-Tablist mit
  Klick/Tastatur (ArrowLeft/Right, Home, End), roving tabindex, Panel-Umschaltung,
  optionaler Hash-Initialwahl und onChange — ersetzt die app-lokalen Tab-Kopien).
- Browser-Paket 0.3.0: neues Modul `pdfjs-loader.js` (`shared.pdfjs.load()` lädt die
  app-lokale pdfjs-Kopie `js/vendor/pdfjs` inkl. Worker-/Font-/CMap-Konfiguration;
  ersetzt die app-lokalen Loader-Kopien in brstunden und flzrecruitment).
- Browser-Paket 0.2.0: neues Modul `l10n.js` (Kategorie A). Der bisher in fuenf
  Apps kopierte l10n-Adapter (`js/l10n.js` bzw. `js/modules/localization.js`) liegt
  zentral vor; der Bundle-Build ersetzt `__APP_ID__` app-spezifisch. Export als
  `window.OCA.<NS>.Shared.l10n` und bewahrtes App-Global `window.<NS>.l10n` —
  App-Code bleibt unveraendert. Verhalten (t/n/date/time/lower, Fallback ohne
  window.t/n) ist byte-identisch zu den bisherigen Kopien und im Browser-Runtime-Test
  verankert.

- Offener Task (Vormerkung, erster Task, Simon 2026-12-10 nach Security-Audit):
  AdminAccess-Audit-Logging im PHP-Runtime-Paket ergänzen —
  `TemporaryAdminAccessService::activate()/revoke()` loggen derzeit nur
  `grant_id` bzw. nichts; Ziel: strukturierter Log-Kontext mit actor
  (`granted_by`/`revoked_by`), `target_uid` und Zeitraum (`starts_at`/`ends_at`),
  plus Log-Eintrag für History-Zugriffe (`state()`), damit die Log-Ebene
  forensisch nutzbar ist (DB-Audit-Tabelle bleibt autoritativ). Danach
  Re-Roll des Pakets in die Consumer-Apps (derzeit 10 vendored Bundles) mit
  Paketversion und Quell-Digest. Hinweis: parallele activate/revoke werden
  serverseitig bereits per exklusivem `ILockingProvider`-Lock pro Ziel-UID
  serialisiert (siehe Eintrag unter 0.4.0).
- Neues Modul `SuiteNavigation` im PHP-Runtime-Paket: `SuiteMenuReader` liest
  den öffentlichen orgsuite-`SuiteMenuCapability`-Vertrag defensiv über die
  öffentliche OCP-Capabilities-API; `StandaloneNavigationListener` implementiert
  die verbindliche Consumer-Fallback-Regel (Simon 2026-12-01,
  orgsuite/docs/architecture.md): eigene Hauptnavigation, wenn orgsuite nicht
  aktiviert ist, `menu_enabled === false` meldet oder `menu_apps` der eigenen
  Suite die eigene App-ID nicht enthält. Ersetzt die 14 app-lokalen
  Listener-Kopien; app-spezifisch bleiben App-ID, Suite und der
  Navigationseintrag. Provider-Tests in `tests/suite-navigation-test.php`.


## 0.4.0 - unreleased

- Neues Modul `AdminAccess` im PHP-Runtime-Paket: app-lokaler, zeitlich
  begrenzter Admin-Vollzugriff nach Parent-ADR 0004 als Kategorie-A-Vertrag
  (`TemporaryAdminAccessService`, generischer `TemporaryAdminAccessController`,
  `DbTemporaryAdminAccessRepository` mit injizierbarem Tabellennamen,
  `TemporaryAdminAccessManagerPolicy` inkl. Standard-Gruppen-Policy,
  Checker-/Manager-Interfaces, Denied-Exception). Die achtfach pro App
  kopierte Implementierung wird dadurch abgelöst; HTTP-Vertrag und DB-Schema
  der Consumer bleiben unverändert.
- Bundle-Build kopiert `packages/php-runtime/src` rekursiv statt über eine
  feste Dateiliste, damit neue Modul-Dateien automatisch gebündelt werden.
- Provider-Tests für das AdminAccess-Modul ergänzt (`tests/admin-access-test.php`
  mit Nextcloud-/PSR-Test-Stubs in `tests/php-stubs.php`).
- Race-Härtung in `DbTemporaryAdminAccessRepository` (Simon 2026-12-10 nach
  Security-Audit): `replaceActive()`/`revokeActive()` laufen pro Ziel-UID
  unter einem exklusiven nativen `ILockingProvider`-Lock (neuer optionaler
  Konstruktor-Parameter, abwärtskompatibel). Lock-Konflikt propagiert
  `LockedException` fail-closed ohne DB-Schreibzugriff; parallele
  activate/revoke können so kein Race-Fenster mehr öffnen. Kein Schema-Eingriff
  nötig. Consumer-Wiring: `ILockingProvider` wird in den App-Registrations
  injiziert.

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
