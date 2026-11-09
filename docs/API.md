# API

[← Zurück zur README](../README.md)

## REST-API

Namespace: `royals-media/v1` (Basis: `/wp-json/royals-media/v1`). Authentifizierung über WordPress-Cookie plus Nonce (Header `X-WP-Nonce`, bei `wp-api-fetch` automatisch). Schreibende Routen liefern zusätzlich den aktuellen Baum (`folders`) und die Zähler (`counts`).

| Methode | Pfad | Recht | Parameter | Antwort |
|---|---|---|---|---|
| GET | `/tree` | `upload_files` | – | `folders`, `counts` |
| POST | `/folders` | Verwaltungsrecht | `name` (string, Pflicht), `parent` (int, Standard 0) | `id` + Baum |
| POST | `/folders/<id>` | Verwaltungsrecht | `name`, `parent`, `index` (Position unter Geschwistern) | `id` + Baum |
| DELETE | `/folders/<id>` | Verwaltungsrecht | – | `moved_files`, `moved_folders` + Baum |
| POST | `/assign` | `upload_files` (je Datei `edit_post`) | `ids` (int[], max. 2000), `folder` (int, 0 = aus Ordner nehmen) | `moved`, `skipped` + Baum |
| GET | `/previews` | `upload_files` | `parent` (int), `ids` (int[], max. 60) | `previews`: Ordner-ID → bis zu 4 `{id, url}` |
| POST | `/autosort` | Einstellungsrecht | `scheme` (`date`/`type`/`post`), `dry_run` (bool, Standard true), `cursor` (int) | Trockenlauf: `plan`; sonst `moved`, `errors`, `cursor`, `done`, `remaining` (bei `done` zusätzlich Baum) |
| POST | `/reset` | Einstellungsrecht | `confirm` = `RESET` | `deleted` + Baum |
| GET | `/usage` | `upload_files` und `edit_post` auf die Datei | `id` (int, Pflicht) | `html` („Verwendet in“) |

Verwaltungsrecht: `edit_others_posts` (Filter `royals_media_folders_manage_cap`). Einstellungsrecht: `manage_options` (Filter `royals_media_folders_settings_cap`).

Fehler kommen als `WP_Error` mit Status, z. B. `rmf_empty` (400), `rmf_exists` (409), `rmf_missing`/`rmf_parent` (404), `rmf_loop` (400).

Beispiel (im Backend-JS):

```js
wp.apiFetch({ path: '/royals-media/v1/assign', method: 'POST', data: { ids: [12, 13], folder: 5 } });
```

## Erweiterung bestehender Abfragen

- `admin-ajax.php?action=query-attachments`: zusätzliche Query-Schlüssel `rmf_view`, `rmf_prop`, `rmf_sort`.
- REST-Medienliste (`/wp/v2/media?search=…`): erweiterte Suche aktiv.
- Listenansicht: GET-Parameter `rmf_view`, `rmf_prop`, `orderby=rmf_bytes|rmf_long|rmf_filename`.

## WP-CLI

| Befehl | Beschreibung |
|---|---|
| `wp royals-media stats` | Kennzahlen: Dateien gesamt, ohne Ordner, ohne Beitrag, Anzahl Ordner |
| `wp royals-media sort --scheme=<date\|type\|post> [--dry-run]` | Dateien ohne Ordner einsortieren |
| `wp royals-media index [--all]` | Such-Index aufbauen (bei offenen Dateien erneut ausführen) |
| `wp royals-media reset [--yes]` | Alle Ordner entfernen, Dateien bleiben |

## Öffentliche PHP-Funktionen (Auswahl)

Von anderen Royals-Plugins genutzt (`RMF_Folders`):

| Methode | Beschreibung |
|---|---|
| `RMF_Folders::all( $fresh )` | Alle Ordner als flache Liste |
| `RMF_Folders::get( $id )`, `exists( $id )` | Ordner lesen / prüfen |
| `RMF_Folders::path( $id )` | Lesbarer Pfad „News / 2024 / …“ |
| `RMF_Folders::folder_of( $attachment_id )` | Ordner-ID einer Datei (0 = keiner) |
| `RMF_Folders::create( $name, $parent )` | Ordner anlegen (ID oder `WP_Error`) |
| `RMF_Folders::ensure_path( array $names )` | Pfad anlegen, falls nötig |
| `RMF_Folders::assign( array $ids, $folder, $check_caps )` | Dateien zuordnen |
| `RMF_Folders::counts()` | Zähler der Ansichten |
| `RMF_Autosort::plan( $scheme )` / `run( $scheme, $cursor )` | Trockenlauf / Stapel |

Filter siehe [KONFIGURATION.md](KONFIGURATION.md).
