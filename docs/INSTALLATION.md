# Installation

[← Zurück zur README](../README.md)

## Voraussetzungen

- WordPress 6.4 oder neuer
- PHP 7.4 oder neuer
- MySQL/MariaDB (wie von WordPress verlangt; das Plugin nutzt `REGEXP`, `UPDATE IGNORE` und `DELETE … JOIN`)
- Optional: WP-CLI für Kommandozeilenbefehle
- Benutzer mit dem Recht `upload_files` zum Nutzen; Administrator für Einstellungen

## Installation

### Variante A: Release-ZIP

1. Auf GitHub unter Releases das Paket `royals-media-folders.zip` des gewünschten Tags `royals-media-folders-<version>` herunterladen. (Das Repo ist laut README privat; Zugriff nötig.)
2. WordPress-Backend › Plugins › Installieren › Plugin hochladen, ZIP auswählen.
3. Aktivieren.

### Variante B: Manuell

```bash
cd wp-content/plugins
git clone https://github.com/Infactionfreddy/royals-media-folders.git
wp plugin activate royals-media-folders
```

### Erste Schritte

1. Medien › Medienübersicht öffnen: Ordnerbaum links.
2. Medien › Ordner & Sortierung: Vorschau berechnen und „Jetzt einsortieren“ (optional).
3. Beim ersten Admin-Aufruf indiziert das Plugin den Bestand für Filter und Sortierung (Stapel, max. 5 Sekunden je Aufruf). Alternativ: `wp royals-media index`.

## Update

- Über den Update-Kanal der Royals-Seite (mu-Plugin `royals-updater` im Repo `royals-light`; Annahme: nur auf der Live-Seite eingerichtet) oder manuell durch Ersetzen des Plugin-Ordners.
- Ordner und Einstellungen liegen in der Datenbank und bleiben erhalten.

## Deaktivieren und Deinstallieren

- **Deaktivieren:** Ordner bleiben in der Datenbank, die Mediathek sieht aus wie vorher.
- **Löschen:** Ordner und die Option `royals_media_folders` werden nur entfernt, wenn unter Medien › Ordner & Sortierung „Beim Löschen des Plugins alle Ordner entfernen“ aktiviert war. Dateien der Mediathek bleiben immer erhalten.
- Hinweis: Such-Index-Metafelder (`_rmf_*`) und die Option `rmf_index_version` werden von `uninstall.php` nicht entfernt (aus dem Code abgeleitet).
- Ordner ohne Deinstallation entfernen: `wp royals-media reset --yes`.
