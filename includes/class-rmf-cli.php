<?php
/**
 * WP-CLI: wp medien-ordner stats|sort|index|reset
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RMF_CLI {

	/**
	 * Kennzahlen der Mediathek.
	 *
	 * ## EXAMPLES
	 *
	 *     wp medien-ordner stats
	 */
	public function stats() {
		$c = RMF_Folders::counts();
		WP_CLI::log( sprintf( 'Dateien gesamt: %d', $c['all'] ) );
		WP_CLI::log( sprintf( 'Ohne Ordner:    %d', $c['none'] ) );
		WP_CLI::log( sprintf( 'Ohne Beitrag:   %d', $c['unattached'] ) );
		WP_CLI::log( sprintf( 'Ordner:         %d', count( RMF_Folders::all() ) ) );
	}

	/**
	 * Dateien ohne Ordner automatisch einsortieren.
	 *
	 * ## OPTIONS
	 *
	 * --scheme=<scheme>
	 * : date (Jahr/Monat), type (Verwendung/Jahr), post (Verwendung/Beitrag), kind (Dateityp/Jahr) oder shop (Produkte/Kategorie).
	 *
	 * [--dry-run]
	 * : Nur anzeigen, was passieren wuerde.
	 *
	 * ## EXAMPLES
	 *
	 *     wp medien-ordner sort --scheme=post --dry-run
	 *     wp medien-ordner sort --scheme=post
	 */
	public function sort( $args, $assoc ) {
		$scheme = isset( $assoc['scheme'] ) ? (string) $assoc['scheme'] : '';
		if ( ! RMF_Autosort::valid_scheme( $scheme ) ) {
			WP_CLI::error( 'Unbekanntes Schema. Erlaubt: ' . implode( ', ', array_keys( RMF_Autosort::schemes() ) ) );
		}
		$plan = RMF_Autosort::plan( $scheme );
		WP_CLI::log( sprintf( '%d Dateien ohne Ordner -> %d Zielordner (%d neu).', $plan['files'], $plan['folders_total'], $plan['folders_new'] ) );
		foreach ( $plan['top'] as $row ) {
			WP_CLI::log( sprintf( '  %5d  %s', $row['n'], $row['path'] ) );
		}
		if ( ! empty( $assoc['dry-run'] ) || ! $plan['files'] ) {
			return;
		}
		$progress = \WP_CLI\Utils\make_progress_bar( 'Einsortieren', $plan['files'] );
		$cursor   = 0;
		$moved    = 0;
		$errors   = 0;
		do {
			$res     = RMF_Autosort::run( $scheme, $cursor );
			$cursor  = $res['cursor'];
			$moved  += $res['moved'];
			$errors += $res['errors'];
			$progress->tick( $res['moved'] + $res['errors'] );
		} while ( ! $res['done'] );
		$progress->finish();
		WP_CLI::success( sprintf( '%d Dateien einsortiert, %d Fehler.', $moved, $errors ) );
	}

	/**
	 * Such-Index (Format, lange Kante, Dateigroesse) fuer alle Dateien aufbauen.
	 *
	 * [--all]
	 * : Auch bereits indizierte Dateien neu berechnen.
	 */
	public function index( $args, $assoc ) {
		if ( isset( $assoc['all'] ) ) {
			delete_post_meta_by_key( RMF_Search::META_BYTES );
		}
		$left = RMF_Search::backfill( 600 );
		$left ? WP_CLI::warning( "$left Dateien noch offen – Befehl erneut ausführen." ) : WP_CLI::success( 'Such-Index vollständig.' );
	}

	/**
	 * Alle Ordner entfernen. Dateien bleiben erhalten.
	 *
	 * [--yes]
	 * : Ohne Rueckfrage.
	 */
	public function reset( $args, $assoc ) {
		WP_CLI::confirm( 'Alle Medien-Ordner entfernen? Dateien bleiben erhalten.', $assoc );
		WP_CLI::success( sprintf( '%d Ordner entfernt.', RMF_Folders::reset_all() ) );
	}
}
