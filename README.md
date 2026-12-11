# WP Medien-Ordner

(bis 1.1.0 „Royals Medien-Ordner“)

Ordner für die Mediathek, für jede WordPress-Seite (auch mit WooCommerce). Eigenes Plugin, keine Fremdbibliotheken, keine externen Aufrufe.

## Was es tut

- **Ordnerbaum** links in der Mediathek (Raster- und Listenansicht), Breite passt sich dem längsten sichtbaren Ordnernamen an (272 px bis 45 % der Fensterbreite, max. 560 px) oder lässt sich am rechten Rand ziehen (wird gemerkt, Doppelklick = automatisch): Unterordner beliebig tief, aufklappen, suchen, sortieren (Name A–Z / Z–A, meiste Dateien, eigene Reihenfolge per Drag & Drop). Zahl am Ordner = Dateien inkl. Unterordner (Tooltip zeigt „direkt“).
- **Ordner-Kacheln mit Bildvorschau** über den Medien: Unterordner des aktuellen Ordners als Kachel mit bis zu 4 Vorschaubildern (neueste zuerst, inkl. Unterordner), Anzahl Dateien und Ordner. Pfadleiste („Alle Medien › Seiten › GFL“), Kacheln ausblendbar.
- **Intelligente Ansichten**: *Alle Medien*, *Ohne Ordner* (die „Inbox“ zum Aufräumen), *Ohne Beitrag* (nicht an Beitrag/Seite angehängt), *Nach Jahr*.
- **Einsortieren**: Dateien auf einen Ordner ziehen (mehrere: erst „Mehrfachauswahl“ bzw. Häkchen in der Liste, dann ziehen) oder Button **Verschieben nach …** (Ordnerauswahl mit Suche, auch per Tastatur). Auf *Ohne Ordner* ziehen nimmt Dateien aus ihrem Ordner. Zusätzlich Feld **Ordner** in den Dateidetails.
- **Medien-Dialog** (Beitragsbild, Medien hinzufügen …): Ordner-Spalte links mit Suche, Zählern, „Neu“ und Drag & Drop; der zuletzt gewählte Ordner öffnet beim nächsten Mal wieder. Sortierung (neueste, älteste, Titel A–Z/Z–A, zuletzt geändert, Reihenfolge im Beitrag) als dritte Spalte neben Typ/Datum, unter 1200 px Bildschirmbreite unten in der Ordner-Spalte. Uploads landen im gewählten Ordner.
- **Feld „Ordner“ in den Dateidetails**: Knopf mit Ordnerpfad, öffnet die Ordnerauswahl mit Suche (statt einer langen Klappliste); gespeichert wird wie jedes andere Detailfeld.
- **Automatisch einsortieren** (Medien › Ordner & Sortierung): Vorschau, dann in Stapeln zu 200 mit Fortschrittsbalken. Betrifft nur Dateien *ohne* Ordner, manuelle Zuordnungen bleiben unangetastet. Schemata:
  - *Nach Upload-Datum*: `2024 / 03 März`
  - *Nach Verwendung*: `News / 2024`, `Seiten / 2021`, `Ohne Beitrag / 2020`
  - *Nach Beitrag*: `News / 2024 / <Beitragstitel>`, `Seiten / <Seitentitel>`, `Teams / <Team>`
- **Neue Uploads**: im geöffneten Ordner hochgeladen → dieser Ordner. Sonst optional automatisch nach einem der Schemata.

## Was es nicht tut

Dateien auf dem Server werden **nie** verschoben, umbenannt oder gelöscht. URLs bleiben gleich, Inhalte müssen nicht angepasst werden. Ein Ordner ist nur eine Zuordnung. Ordner löschen verschiebt Inhalt und Unterordner eine Ebene nach oben.

## Technik

| | |
|---|---|
| Datenhaltung | versteckte hierarchische Taxonomie `royals_media_folder` an `attachment` (WordPress-Standardtabellen, keine eigenen Tabellen), Reihenfolge in Term-Meta `rmf_order`, Zähler über `_update_generic_term_count`. Eine Datei liegt in höchstens einem Ordner. |
| Einstellungen | Option `royals_media_folders` (`upload_scheme`, `delete_data`) |
| REST | `royals-media/v1`: Ordnerbaum, CRUD, Zuordnung, Vorschauen, Autosort und Reset; zusätzlich `GET audit`, `GET folders/export`, `POST folders/import` und `POST folders/bulk-delete`. Schreibende Routen verlangen `X-WP-Nonce` für `wp_rest`. |
| Rechte | REST-Baum/Vorschauen: `upload_files`; `usage`: zusätzlich `edit_post` auf die Datei. `assign`: `upload_files` und je Datei `edit_post` (andere Dateien werden übersprungen). Ordner anlegen/ändern/löschen: `edit_others_posts` (`royals_media_folders_manage_cap`). Autosort, Reset, Protokoll und JSON-Import/Export: `manage_options` (`royals_media_folders_settings_cap`). Schreibende REST-Aktionen benötigen außerdem einen gültigen REST-Nonce. |
| Sicherheit | REST mit Nonce, `permission_callback` je Route, Schema-Limits (Zuordnung max. 2000, Import max. 5000, Mehrfachlöschen max. 200), geprüfte Capability und Attachment-Rechte; Ordner aus dem Uploader nur mit gültiger `media-form`-Nonce. |
| Ansichts-Parameter | `rmf_view` = Ordner-ID, `none`, `unattached`, `y2024` (Liste: `upload.php?mode=list&rmf_view=…`, Raster: im Grid-Query) |
| Filter | `royals_media_folders_manage_cap`, `royals_media_folders_type_label` (Name der Typ-Ordner, Standard: `post` → „News“, `page` → „Seiten“) |

### Neu in 1.3.1

- Benutzeroberfläche verbessert: kompakte Mehrfachauswahl im Ordnerbaum, lesbares Änderungsprotokoll, mobil angepasste Import-Zeile und Auswahlkarten.

### Neu in 1.3.0

- **Änderungsprotokoll:** letzte 100 Aktionen mit Benutzer-ID, Zeit und Aktionstyp; keine IP-Adressen oder Mailadressen. Sichtbar nur mit Einstellungsrecht; Option wird bei der Deinstallation auf allen Websites entfernt.
- **Ordnerstruktur übertragen:** JSON-Export/Import enthält ausschließlich Namen, Hierarchie und manuelle Reihenfolge. Import ergänzt die Ordnerstruktur und ordnet keine Dateien zu. Upload-Limit: 1 MB; höchstens 5.000 Ordner.
- **Verschieben rückgängig machen:** Die Zuordnung zuvor berechtigter Dateien kann innerhalb von 15 Sekunden über die Meldung rückgängig gemacht werden; dieselbe REST-Rechteprüfung gilt erneut.
- **Ordner stapelweise löschen:** Auswahl im Ordnerbaum, höchstens 200 je Aktion. Inhalte und Unterordner rücken beim Löschen wie gewohnt nach oben. Die Medienlisten-Spalte „Ordner“ verlinkt auf den passenden Filter.
- **Barrierefreiheit:** aktueller Baum-Eintrag meldet `aria-current`/`aria-selected`; Ordnerknoten melden Ebene und Aufklappzustand. Auswahl- und Aktionsziele sind auf Touch mindestens 44 px.
- **Übersetzungen:** Textdomäne im Code `wp-medien-ordner`, POT-Vorlage unter `languages/wp-medien-ordner.pot`.

WP-CLI:

```bash
wp medien-ordner stats
wp medien-ordner sort --scheme=post --dry-run   # date | type | post
wp medien-ordner sort --scheme=post
wp medien-ordner index [--all]                   # Such-Index (Format, lange Kante, Dateigröße)
wp medien-ordner reset --yes                     # alle Ordner weg, Dateien bleiben
```

## Deinstallation

Deaktivieren: Ordner bleiben in der Datenbank erhalten, die Mediathek sieht aus wie vorher. Löschen: Ordner werden nur entfernt, wenn unter *Ordner & Sortierung* „Beim Löschen des Plugins alle Ordner entfernen“ angehakt ist. Dateien bleiben immer erhalten.

## Bekannte Grenzen

- Drag & Drop braucht Maus/Trackpad (HTML5). Auf Touch-Geräten und per Tastatur: Mehrfachauswahl + „Verschieben nach …“ oder das Feld „Ordner“ in den Dateidetails.
- Verschobene Dateien verschwinden sofort aus der aktuellen Ansicht (Raster, Liste, Medien-Dialog). In der Liste wird die Seite nur neu geladen, wenn sie dadurch leer wird; die übrigen Seiten der Liste rücken erst beim nächsten Blättern nach.
- Uploads über `media-new.php` („Datei hinzufügen“ als eigene Seite) kennen keinen aktiven Ordner; dort greift die Upload-Regel.
- Das Schema „Nach Beitrag“ benennt Ordner nach Beitrags-/Seitentiteln, auch von Entwürfen. Wer Medien hochladen darf (Autoren), sieht diese Ordnernamen.
- Die Mediathek (Raster) merkt sich den zuletzt geöffneten Ordner je Browser-Tab. Öffnet man eine Datei, schreibt WordPress die Adresse um; ein Neuladen landet über diese Merkfunktion trotzdem im richtigen Ordner.

## Sicherheit (Review 01.10.2026)

Ordner-Begriffe können nur über das Plugin entstehen (`pre_insert_term`-Sperre); das Taxonomie-Feld aus `attachments[ID][…]` wird vor dem Core-Speichern entfernt, weil Core sonst beliebige Begriffe per Namen anlegt. Begriffs-Rechte (`manage/edit/delete_terms`) = Ordner-Verwaltungsrecht. Ordner löschen und zurücksetzen arbeiten mit einem SQL-Schritt statt Schleife je Datei. Vorschauen: höchstens 60 Ordner je Anfrage, im Objekt-Cache bis sich Ordner oder Medien ändern. Das Feld „Ordner“ in Ajax-Antworten trägt nur den aktuellen Ordner, die Liste füllt das Skript beim Öffnen.

## 1.0.1 (07.10.2026)

Recht für Einstellungen, automatisches Sortieren und Zurücksetzen filterbar: `royals_media_folders_settings_cap` (Standard `manage_options`). Royals Gruppen & Rechte ab 1.2 setzt es auf den Bereich „Medien-Ordner-Einstellungen“ (`royals_medienordner`). Die Option „Beim Löschen des Plugins alle Ordner entfernen“ ändern weiterhin nur Administratoren.

## 1.1.0 (07.10.2026) – Suche, Filter, Sortierung, „Verwendet in“

- **Suchfeld** (Raster, Liste, Medien-Dialog, REST-Medienliste des Block-Editors) findet zusätzlich: Dateiname, Alt-Text, Titel des zugehörigen Beitrags (`post_parent`), Titel der Beiträge mit dem Bild als Beitragsbild, Ordnername. Jedes Wort muss irgendwo vorkommen, `-wort` schließt aus. Umsetzung über `posts_search` mit unkorrelierten Unterabfragen (13–18 ms auf 2.700 Dateien).
- **Filter „Eigenschaften“** (`rmf_prop`): Querformat, Hochformat, Quadratisch, Panorama/Banner (Seitenverhältnis ≥ 2,2), Groß (lange Kante ≥ 1920 px), Klein (< 600 px), Ohne Alt-Text. Raster: Filterleiste; Medien-Dialog: unten in der Ordner-Spalte; Liste: Auswahlfeld.
- **Sortierungen** (`rmf_sort`): größte Datei, größte Abmessung, Dateiname A–Z. Im Raster mit `orderby=post__in`, damit der Browser die Server-Reihenfolge nicht nachsortiert. Liste: sortierbare Spalten „Maße“ und „Größe“.
- **Verwendet in** (Dateidetails): Beitragsbild, Theme-Felder (`banner_image`, `feature_image`, `*_image`, `*_logo` …), Inhalt (ID oder Dateiname), Theme-Einstellungen, Website-Icon. Im Medien-Dialog per REST `GET royals-media/v1/usage?id=` nachgeladen (Recht: `edit_post` auf die Datei), damit nicht jede Datei der Abfrage Suchanfragen auslöst.
- **Index** je Datei: `_rmf_shape`, `_rmf_long`, `_rmf_bytes`, gepflegt über `wp_update_attachment_metadata`/`add_attachment`; Bestand beim ersten Admin-Aufruf (Stapel, max. 5 s) oder `wp medien-ordner index`.
- **Zähler** ignorieren zusammengeführte Kopien aus Royals WebP-Konverter › Duplikate (`_royals_alias_of`).
- **Verschieben ohne Neuladen:** Dateien, die die aktuelle Ansicht verlassen, werden ausgeblendet und aus Sammlung und Abfrage entfernt (vorher blieben sie gedimmt stehen). Damit beim Weiterscrollen nichts übersprungen wird, lädt die Abfrage danach mit `post__not_in` (alle geladenen IDs) statt mit Seitennummer nach. Gilt auch für die Ordner-Spalte im Medien-Dialog (vorher: komplette Liste neu geladen). Getestet: 117 Dateien, 3 verschoben, gescrollt → 114 von 114, keine fehlt, keine doppelt.
- **Ordner-Spalte breiter:** automatisch nach dem längsten sichtbaren Namen (gemessen per Range-Breite, schrumpft beim Zuklappen wieder) oder von Hand ziehen (`localStorage` `rmf-side-width`, Pfeiltasten ±16 px, Enter/Doppelklick = automatisch). Abgeschnittene Namen zeigen den vollen Namen als Tooltip. Ist der Inhaltsbereich dadurch schmaler als 900 px, stapelt die Mediathek-Leiste Beschriftung und Suchfeld (Core macht das nur nach Fensterbreite).

## Repo und Verweise (04.12.2026)

https://github.com/Infactionfreddy/wp-medien-ordner (öffentlich). Tag je Version: `wp-medien-ordner-<version>`. `.github/workflows/pruefen.yml` prüft jeden Push und Pull-Request (PHP-Syntax 7.4/8.4, WordPress-Sicherheitsregeln, PHPStan, Semgrep, Tests). Ein Tag auf `main` baut über `.github/workflows/release.yml` ein Release mit `wp-medien-ordner.zip`; Seiten mit dem Plugin „WP Update-Kanal“ bekommen es als Update angezeigt. Sicherheitslücken bitte nur über „Report a vulnerability“ melden (siehe SECURITY.md).
Die Klasse `RMF_Folders` wird von Royals AFVD und vom WP WebP-Konverter genutzt; dieses Plugin ruft an einer Stelle `royals_game()` auf, falls vorhanden. Rechte über den Filter `royals_media_folders_settings_cap`.

## 1.3.0 (11.12.2026)

## 1.3.1 (11.12.2026)

- Oberfläche für Ordnerbaum, Änderungsprotokoll, Import und automatische Sortierung überarbeitet.
- Änderungsprotokoll folgt dem WordPress-Datums-/Zeitformat und zeigt Sammelanzahlen nur für Sammelaktionen.

- REST-Rechte- und Nonce-Prüfungen mit PHPUnit-Testabdeckung für anonyme Nutzer, Rollen, Dateirechte und Eingabegrenzen.
- Textdomäne vereinheitlicht und POT-Vorlage erstellt; `load_plugin_textdomain` registriert.
- Baumstatus für Screenreader, Touch-Zielgrößen, 15-Sekunden-Rückgängig, Änderungsprotokoll, JSON-Übertragung und Mehrfachlöschen ergänzt.
- Änderungsprotokolloption wird bei der Deinstallation auf allen Websites gelöscht; Ordnerdaten bleiben weiter von der ausdrücklichen Deinstallationsoption abhängig.

## 1.1.1 (04.12.2026) – allgemeines Plugin
- WP-CLI heißt jetzt `wp medien-ordner` (der alte Name läuft weiter).
- Neuer Name „WP Medien-Ordner“, Ordner `wp-medien-ordner`, Repo `Infactionfreddy/wp-medien-ordner` (öffentlich). Ordner, Zuordnungen und Einstellungen bleiben.
- Übernimmt beim Aktivieren eine alte Kopie `royals-media-folders` (still deaktivieren, Ordner löschen ohne `uninstall.php`). Alte Kopie **nicht** über „Löschen“ in WordPress entfernen.
- „Verwendet in“ erkennt Bilder in WooCommerce-Produktgalerien („Produktgalerie“). Variantenbilder wurden schon als Beitragsbild erkannt.
- GitHub: PHPStan, Semgrep, WPCS, Release über Tag `wp-medien-ordner-<version>`.
