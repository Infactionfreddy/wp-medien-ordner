# Royals Medien-Ordner

WordPress-Plugin für die Mediathek von potsdamroyals.de: Ordnerbaum mit Drag & Drop, Ordner-Kacheln mit Bildvorschau, erweiterte Suche und automatisches Einsortieren. Dateien auf dem Server werden nie verschoben, Ordner sind reine Zuordnungen.

![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white)
![WordPress](https://img.shields.io/badge/WordPress-6.4%2B-21759B?logo=wordpress&logoColor=white)
![Version](https://img.shields.io/badge/Version-1.1.0-blue)

## Features

- **Ordnerbaum** in der Mediathek (Raster und Liste): beliebig tiefe Unterordner, Suche, Sortierung (Name A–Z/Z–A, meiste Dateien, eigene Reihenfolge per Drag & Drop), Breite automatisch (272 px bis 45 % der Fensterbreite, max. 560 px) oder per Ziehen am rechten Rand (wird gemerkt, Doppelklick = automatisch).
- **Ordner-Kacheln mit Bildvorschau** (bis zu 4 Bilder je Unterordner), Pfadleiste, Kacheln ausblendbar.
- **Intelligente Ansichten**: Alle Medien, Ohne Ordner, Ohne Beitrag, Nach Jahr.
- **Einsortieren** per Drag & Drop, Mehrfachauswahl, Button „Verschieben nach …“ oder Feld „Ordner“ in den Dateidetails.
- **Medien-Dialog** (Beitragsbild, Medien hinzufügen): Ordner-Spalte mit Suche, Zählern und Sortierung; Uploads landen im gewählten Ordner.
- **Automatisch einsortieren** (Medien › Ordner & Sortierung) mit Vorschau und Stapelverarbeitung (200 Dateien je Stapel). Schemata: nach Upload-Datum, nach Verwendung, nach Beitrag.
- **Erweiterte Suche** (Dateiname, Alt-Text, Beitragstitel, Beitragsbild-Beiträge, Ordnername), **Filter** nach Eigenschaften (Format, Größe, ohne Alt-Text) und **Sortierung** nach Dateigröße/Abmessung/Dateiname.
- **„Verwendet in“** in den Dateidetails.
- **WP-CLI**: `wp royals-media stats|sort|index|reset`.
- Keine Fremdbibliotheken, keine externen Aufrufe, keine eigenen Datenbanktabellen.

## Tech-Stack

- PHP 7.4+, WordPress 6.4+
- Versteckte hierarchische Taxonomie `royals_media_folder` an `attachment`
- REST-API `royals-media/v1`
- Vanilla-JS/jQuery im Backend (`assets/admin.js`, `assets/admin.css`), abhängig von `wp-api-fetch`, `media-grid`/`media-views`
- GitHub Actions: PHP-Syntaxprüfung, WordPress-Sicherheitsregeln (phpcs), Release-Paket

## Schnellstart

**Voraussetzungen:** WordPress 6.4 oder neuer, PHP 7.4 oder neuer, Benutzer mit dem Recht `upload_files`.

**Installation:**

1. Release-ZIP `royals-media-folders.zip` herunterladen (oder das Repo als Ordner `royals-media-folders` nach `wp-content/plugins/` legen).
2. Im WordPress-Backend unter Plugins aktivieren.

**Start:** Mediathek öffnen (Medien › Medienübersicht). Der Ordnerbaum erscheint links. Einstellungen und Auto-Sortierung unter Medien › Ordner & Sortierung.

```bash
wp plugin activate royals-media-folders
wp royals-media stats
```

## Konfiguration

Das Plugin nutzt keine Umgebungsvariablen. Einstellungen liegen in der WordPress-Option `royals_media_folders`:

| Einstellung | Beschreibung | Standard |
|---|---|---|
| `upload_scheme` | Regel für neue Uploads ohne aktiven Ordner: leer, `date`, `type`, `post` | leer |
| `delete_data` | Beim Löschen des Plugins alle Ordner entfernen | `0` |

Anpassbar außerdem über Filter (siehe [docs/KONFIGURATION.md](docs/KONFIGURATION.md)).

## Projektstruktur

```
royals-media-folders/
├── royals-media-folders.php      # Plugin-Header, Bootstrap
├── uninstall.php                 # Aufräumen beim Löschen
├── includes/
│   ├── class-rmf-folders.php     # Datenmodell, Rechte, Ansichten
│   ├── class-rmf-autosort.php    # Automatisches Einsortieren, Uploads
│   ├── class-rmf-search.php      # Suche, Filter, Sortierung, Index, „Verwendet in“
│   ├── class-rmf-rest.php        # REST-API royals-media/v1
│   ├── class-rmf-admin.php       # Backend, Einstellungsseite, Dateidetails
│   └── class-rmf-cli.php         # WP-CLI-Befehle
├── assets/
│   ├── admin.js
│   └── admin.css
└── .github/
    ├── phpcs-grenze.txt
    └── workflows/ (pruefen.yml, release.yml)
```

## Was das Plugin nicht tut

Dateien auf dem Server werden **nie** verschoben, umbenannt oder gelöscht. URLs bleiben gleich. Ordner löschen verschiebt Inhalt und Unterordner eine Ebene nach oben.

## Bekannte Grenzen

- Drag & Drop braucht Maus/Trackpad (HTML5). Auf Touch-Geräten und per Tastatur: Mehrfachauswahl + „Verschieben nach …“ oder das Feld „Ordner“ in den Dateidetails.
- Verschobene Dateien verschwinden sofort aus der aktuellen Ansicht. In der Liste wird die Seite nur neu geladen, wenn sie dadurch leer wird.
- Uploads über `media-new.php` kennen keinen aktiven Ordner; dort greift die Upload-Regel.
- Das Schema „Nach Beitrag“ benennt Ordner nach Beitrags-/Seitentiteln, auch von Entwürfen. Wer Medien hochladen darf (Autoren), sieht diese Ordnernamen.
- Die Mediathek (Raster) merkt sich den zuletzt geöffneten Ordner je Browser-Tab.

## Hinweise des Autors

- **Sicherheit (Review 01.10.2026):** Ordner-Begriffe können nur über das Plugin entstehen (`pre_insert_term`-Sperre); das Taxonomie-Feld aus `attachments[ID][…]` wird vor dem Core-Speichern entfernt. Ordner löschen und zurücksetzen arbeiten mit einem SQL-Schritt statt Schleife je Datei. Vorschauen: höchstens 60 Ordner je Anfrage, im Objekt-Cache.
- **1.0.1:** Recht für Einstellungen filterbar über `royals_media_folders_settings_cap`. Royals Gruppen & Rechte ab 1.2 setzt es auf `royals_medienordner`.
- **1.1.0:** Erweiterte Suche, Filter „Eigenschaften“, neue Sortierungen, „Verwendet in“, Such-Index (`_rmf_shape`, `_rmf_long`, `_rmf_bytes`), Zähler ignorieren zusammengeführte Kopien (`_royals_alias_of`), Verschieben ohne Neuladen, breitenverstellbare Ordner-Spalte.
- **Repo (15.10.2026):** Tag je Version `royals-media-folders-<version>`; der Workflow `pruefen.yml` prüft die PHP-Syntax bei jedem Push, ein Tag baut über `release.yml` ein Release mit `<slug>.zip` (Update-Kanal, mu-Plugin `royals-updater` im Repo `royals-light`). Tags setzt nur Freddy. Die Klasse `RMF_Folders` wird von Royals AFVD und vom WebP-Konverter genutzt; das Plugin ruft an einer Stelle `royals_game()` aus dem Theme auf. Theme und gebundene Plugins: https://github.com/Infactionfreddy/royals-light

## Dokumentation

- [Architektur](docs/ARCHITEKTUR.md)
- [Installation](docs/INSTALLATION.md)
- [Konfiguration](docs/KONFIGURATION.md)
- [Entwicklung](docs/ENTWICKLUNG.md)
- [API](docs/API.md)
