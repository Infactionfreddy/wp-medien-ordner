# Architektur

[← Zurück zur README](../README.md)

## Überblick

Royals Medien-Ordner ergänzt die WordPress-Mediathek um Ordner. Ein Ordner ist ein Begriff einer versteckten, hierarchischen Taxonomie `royals_media_folder`, die an den Beitragstyp `attachment` gehängt ist. Es gibt keine eigenen Tabellen; Dateien auf dem Datenträger werden nie angefasst. Eine Datei liegt in höchstens einem Ordner.

## Komponenten

| Komponente | Datei | Aufgabe |
|---|---|---|
| Bootstrap | `royals-media-folders.php` | Konstanten, Includes, Hooks (`init`, `pre_insert_term`, `rest_api_init`, `add_attachment`), WP-CLI-Registrierung |
| `RMF_Folders` | `includes/class-rmf-folders.php` | Taxonomie, Rechte, Lesen/Schreiben von Ordnern, Zähler, Vorschauen, Ansichten (`rmf_view`) |
| `RMF_Autosort` | `includes/class-rmf-autosort.php` | Schemata `date`, `type`, `post`; Trockenlauf und Stapellauf; Regel für neue Uploads |
| `RMF_Search` | `includes/class-rmf-search.php` | Erweiterte Suche (`posts_search`), Eigenschaftsfilter, Sortierung, Index-Metafelder, „Verwendet in“ |
| `RMF_Rest` | `includes/class-rmf-rest.php` | REST-Namespace `royals-media/v1` |
| `RMF_Admin` | `includes/class-rmf-admin.php` | Assets, Abfrage-Anpassung, Listenspalte, Dateidetail-Feld, Einstellungsseite |
| `RMF_CLI` | `includes/class-rmf-cli.php` | WP-CLI `wp royals-media` |
| Frontend der Oberfläche | `assets/admin.js`, `assets/admin.css` | Ordnerbaum, Kacheln, Dialoge (Inhalt nicht Teil dieser Analyse) |
| Deinstallation | `uninstall.php` | Entfernt Ordner und Option nur bei `delete_data` |

## Datenhaltung

- Ordner: Terms der Taxonomie `royals_media_folder`, Zähler über `_update_generic_term_count`.
- Reihenfolge: Term-Meta `rmf_order`.
- Einstellungen: Option `royals_media_folders` (`upload_scheme`, `delete_data`).
- Such-Index je Datei: Post-Meta `_rmf_shape`, `_rmf_long`, `_rmf_bytes`; Option `rmf_index_version`.
- Objekt-Cache-Gruppe `royals_media_folders` für Vorschauen (1 Stunde, invalidiert über `last_changed`).

## Datenfluss

```mermaid
flowchart LR
  UI[Mediathek / Medien-Dialog<br/>admin.js] -->|wp-api-fetch + Nonce| REST[RMF_Rest<br/>royals-media/v1]
  UI -->|admin-ajax query-attachments<br/>rmf_view, rmf_prop, rmf_sort| ADM[RMF_Admin / RMF_Search<br/>Query-Filter]
  REST --> FOL[RMF_Folders]
  REST --> AUTO[RMF_Autosort]
  ADM --> FOL
  FOL --> DB[(WordPress-DB<br/>terms, term_relationships, termmeta)]
  AUTO --> FOL
  CLI[WP-CLI] --> FOL
  CLI --> AUTO
  UP[Upload add_attachment] --> AUTO
```

## Ablauf: Datei verschieben

```mermaid
sequenceDiagram
  participant U as Benutzer
  participant JS as admin.js
  participant R as RMF_Rest
  participant F as RMF_Folders
  U->>JS: Datei auf Ordner ziehen
  JS->>R: POST /assign {ids, folder}
  R->>R: permission_callback can_use (upload_files)
  R->>F: assign(ids, folder)
  F->>F: je Datei edit_post prüfen, wp_set_object_terms
  F-->>R: moved, skipped
  R-->>JS: Ergebnis + aktueller Baum und Zähler
```

## Ablauf: Upload

`add_attachment` → `RMF_Autosort::on_upload`: Ist ein Ordner aus dem Uploader übergeben (`rmf_folder`, gültige `media-form`-Nonce), landet die Datei dort. Sonst greift das konfigurierte `upload_scheme`. Zusätzlich indiziert `RMF_Search::index` die Datei.

## Sicherheitskonzept

- Ordner-Begriffe entstehen nur über `RMF_Folders::create` (`pre_insert_term`-Sperre `guard_insert`).
- `strip_taxonomy_input` entfernt die Taxonomie aus `attachments[ID][…]`, bevor Core speichert.
- Rechte: `upload_files` (nutzen), `edit_others_posts` (verwalten, filterbar), `manage_options` (Einstellungen, filterbar).
- Alle REST-Routen prüfen Rechte und validieren Parameter per Schema.
