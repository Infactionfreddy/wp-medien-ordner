# Entwicklung

[← Zurück zur README](../README.md)

## Lokale Umgebung

1. WordPress-Testinstallation (6.4+) mit PHP 7.4–8.2 bereitstellen (z. B. wp-env, Local oder Docker; im Repo ist keine Entwicklungsumgebung enthalten).
2. Repo nach `wp-content/plugins/royals-media-folders` klonen und aktivieren.
3. Optional: WP-CLI installieren, um `wp royals-media …` zu testen.
4. Debug-Hilfen: `WP_DEBUG` und `SCRIPT_DEBUG` aktivieren. Die Asset-Version enthält `filemtime` von `assets/admin.js`, Änderungen laden also ohne Cache-Probleme.

Es gibt keinen Build-Schritt: JS und CSS werden direkt ausgeliefert, es gibt kein `package.json` oder `composer.json`.

## Code-Struktur

- `royals-media-folders.php`: Header, Konstanten, Includes, Hook-Registrierung.
- `includes/class-rmf-*.php`: finale Klassen, überwiegend statische Methoden. `RMF_Admin` ist ein Singleton und wird nur im Backend geladen.
- Datenmodell zentral in `RMF_Folders`; andere Plugins (Royals AFVD, WebP-Konverter) nutzen diese Klasse – öffentliche Methoden daher nur abwärtskompatibel ändern.
- Das Plugin ruft an einer Stelle `royals_game()` aus dem Theme auf (laut README); vor Refactorings Abhängigkeit zum Theme `royals-light` beachten.

## Tests

Im Repo gibt es keine automatisierten Unit- oder Integrationstests. Die CI (`.github/workflows/pruefen.yml`, bei Push und Pull Request) führt aus:

1. `php -l` für jede PHP-Datei (PHP 8.2).
2. phpcs mit WordPress Coding Standards 3.4.1, beschränkt auf Sicherheitsregeln: EscapeOutput, NonceVerification, ValidatedSanitizedInput, SafeRedirect, PreparedSQL, PreparedSQLPlaceholders.

Die Zahl der Funde darf den Wert in `.github/phpcs-grenze.txt` nicht überschreiten. Nach dem Beheben von Funden die Grenze senken. Lokal:

```bash
find . -name '*.php' -print0 | xargs -0 -n1 php -l
phpcs --standard=WordPress --sniffs=WordPress.Security.EscapeOutput,WordPress.DB.PreparedSQL --extensions=php .
```

Manuelle Tests (Empfehlung): Verschieben in Raster/Liste/Medien-Dialog, Ordner löschen mit gleichnamigen Unterordnern, Auto-Sortierung mit Trockenlauf, Suche mit `-wort`.

## Coding-Standards

- WordPress Coding Standards (Tabs, Yoda-Bedingungen, `array()`-Syntax).
- Texte über `__()` mit Text Domain `royals-media-folders`.
- Jede Datei beginnt mit `ABSPATH`-Prüfung.
- Eingaben säubern (`sanitize_*`, `absint`), Ausgaben escapen, SQL mit `$wpdb->prepare`. Ausnahmen mit `phpcs:ignore` und Begründung kennzeichnen.
- Jede REST-Route braucht `permission_callback` und Argument-Schema.

## Release-Ablauf

1. Version im Plugin-Header (`Version:`) und in `RMF_VERSION` erhöhen; Änderungen in der README vermerken.
2. Tag im Format `royals-media-folders-<version>` setzen und pushen (Tags setzt laut README nur Freddy).
3. `.github/workflows/release.yml` prüft, dass `Version:` im Kopf von `royals-media-folders.php` zum Tag passt, warnt bei fehlendem `Update URI` und baut mit `git archive` die Datei `royals-media-folders.zip` (ohne `.github` und `.gitignore`). Daraus entsteht ein GitHub-Release.
4. Der Update-Kanal (mu-Plugin `royals-updater` im Repo `royals-light`) verteilt das Paket.

Hinweis: Der Workflow-Trigger `royals-*` und `theme-*` ist in allen Code-Repos identisch.
