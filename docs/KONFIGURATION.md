# Konfiguration

[← Zurück zur README](../README.md)

## Umgebungsvariablen

Das Plugin liest keine Umgebungsvariablen und enthält keine Zugangsdaten.

## Einstellungen (Option `royals_media_folders`)

Bearbeitung unter Medien › Ordner & Sortierung.

| Schlüssel | Werte | Standard | Beschreibung |
|---|---|---|---|
| `upload_scheme` | leer, `date`, `type`, `post` | leer | Regel für neue Uploads, die nicht in einem geöffneten Ordner hochgeladen werden |
| `delete_data` | 0 / 1 | 0 | Beim Löschen des Plugins alle Ordner entfernen. Nur Administratoren (`manage_options`) können das ändern |

## Schemata zum Einsortieren

| Schlüssel | Name | Beispiel |
|---|---|---|
| `date` | Nach Upload-Datum | `2024 / 03 März` |
| `type` | Nach Verwendung | `News / 2024`, `Seiten / 2021`, `Ohne Beitrag / 2020` |
| `post` | Nach Beitrag | `News / 2024 / <Beitragstitel>`, `Seiten / <Seitentitel>` |

Für die Typen `post` und `royals_game` wird unter dem Typ eine Jahresebene eingefügt (Konstante `RMF_Autosort::DATED_TYPES`).

## Filter

| Filter | Standard | Beschreibung |
|---|---|---|
| `royals_media_folders_manage_cap` | `edit_others_posts` | Recht zum Anlegen, Umbenennen, Verschieben und Löschen von Ordnern |
| `royals_media_folders_settings_cap` | `manage_options` | Recht für Einstellungen, Auto-Sortierung und Zurücksetzen |
| `royals_media_folders_type_label` | `post` → „News“, `page` → „Seiten“, sonst Beschriftung des Beitragstyps | Name der Typ-Ordner bei den Schemata `type` und `post` |

## Rechte

| Aktion | Recht |
|---|---|
| Ordner sehen, eigene Dateien einsortieren | `upload_files` (je Datei zusätzlich `edit_post`) |
| Ordner anlegen/umbenennen/verschieben/löschen | Filter `royals_media_folders_manage_cap` |
| Auto-Sortieren, Einstellungen, Zurücksetzen | Filter `royals_media_folders_settings_cap` |

## URL-Parameter der Ansichten

| Parameter | Werte | Wirkung |
|---|---|---|
| `rmf_view` | Ordner-ID, `none`, `unattached`, `y2024` | Ansicht in Liste (`upload.php?mode=list&rmf_view=…`) und Raster |
| `rmf_prop` | `landscape`, `portrait`, `square`, `panorama`, `large`, `small`, `noalt` | Filter „Eigenschaften“ |
| `rmf_sort` / `orderby` | `bytes`, `long`, `filename` bzw. `rmf_bytes`, `rmf_long`, `rmf_filename` | Sortierung |

## Konstanten im Code

| Konstante | Wert | Bedeutung |
|---|---|---|
| `RMF_Folders::NAME_MAX` | 100 | maximale Länge eines Ordnernamens |
| `RMF_Folders::PREVIEW_MAX` | 60 | maximale Ordner je Vorschau-Anfrage |
| `RMF_Autosort::BATCH` | 200 | Dateien je Stapel |
| `RMF_Rest::MAX_ASSIGN` | 2000 | maximale Dateien je `assign`-Anfrage |
| `RMF_Search::INDEX_VERSION` | 1 | Version des Such-Index |

## Hooks, die das Plugin selbst nutzt

`posts_search`, `posts_clauses`, `ajax_query_attachments_args`, `rest_attachment_query`, `pre_get_posts`, `wp_update_attachment_metadata`, `add_attachment`, `attachment_fields_to_edit/save`, `pre_insert_term`.

## Lokale Browser-Einstellung

`localStorage`-Schlüssel `rmf-side-width` speichert die Breite der Ordner-Spalte.
