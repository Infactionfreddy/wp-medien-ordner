<?php
/**
 * Kleines lokales Änderungsprotokoll ohne Netzwerk- oder Personen-Kontaktdaten.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RMF_Audit {
	const OPTION = 'rmf_audit_log';
	const LIMIT  = 100;

	public static function record( $event, array $details = array() ) {
		$allowed = array( 'folder_created', 'folder_renamed', 'folder_moved', 'folder_deleted', 'folders_deleted', 'folders_reset', 'autosort_completed', 'media_moved', 'folders_imported' );
		if ( ! in_array( $event, $allowed, true ) ) {
			return;
		}
		$log   = get_option( self::OPTION, array() );
		$log   = is_array( $log ) ? $log : array();
		$entry = array(
			'time' => time(),
			'user' => get_current_user_id(),
			'event' => sanitize_key( $event ),
		);
		foreach ( array( 'count', 'folder', 'created', 'reused' ) as $key ) {
			if ( isset( $details[ $key ] ) && is_numeric( $details[ $key ] ) ) {
				$entry[ $key ] = absint( $details[ $key ] );
			}
		}
		if ( isset( $details['name'] ) && is_string( $details['name'] ) ) {
			$entry['name'] = sanitize_text_field( $details['name'] );
		} elseif ( isset( $entry['folder'] ) && RMF_Folders::exists( $entry['folder'] ) ) {
			$folder = RMF_Folders::get( $entry['folder'] );
			if ( $folder && isset( $folder['name'] ) ) {
				$entry['name'] = sanitize_text_field( $folder['name'] );
			}
		}
		array_unshift( $log, $entry );
		update_option( self::OPTION, array_slice( $log, 0, self::LIMIT ), false );
	}

	public static function label( $event ) {
		$labels = array(
			'folder_created'      => __( 'Ordner angelegt', 'wp-medien-ordner' ),
			'folder_renamed'      => __( 'Ordner umbenannt', 'wp-medien-ordner' ),
			'folder_moved'        => __( 'Ordner verschoben', 'wp-medien-ordner' ),
			'folder_deleted'      => __( 'Ordner gelöscht', 'wp-medien-ordner' ),
			'folders_deleted'     => __( 'Ordner gesammelt gelöscht', 'wp-medien-ordner' ),
			'folders_reset'       => __( 'Ordner zurückgesetzt', 'wp-medien-ordner' ),
			'autosort_completed'  => __( 'Automatische Sortierung abgeschlossen', 'wp-medien-ordner' ),
			'media_moved'         => __( 'Dateien verschoben', 'wp-medien-ordner' ),
			'folders_imported'    => __( 'Ordnerstruktur importiert', 'wp-medien-ordner' ),
		);
		return isset( $labels[ $event ] ) ? $labels[ $event ] : __( 'Änderung', 'wp-medien-ordner' );
	}

	public static function all() {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? array_slice( $log, 0, self::LIMIT ) : array();
	}

	/** Formatiert einen Eintrag ohne HTML; die Ausgabe wird am Ziel escaped. */
	public static function format( array $event ) {
		$date_format = get_option( 'date_format', 'Y-m-d' );
		$time_format = get_option( 'time_format', 'H:i' );
		$parts        = array( wp_date( $date_format . ' ' . $time_format, isset( $event['time'] ) ? (int) $event['time'] : 0 ) );
		$action       = self::label( isset( $event['event'] ) ? $event['event'] : '' );
		if ( isset( $event['name'] ) && '' !== $event['name'] ) {
			$action .= ': ' . $event['name'];
		}
		$parts[] = $action;
		if ( isset( $event['created'], $event['reused'] ) ) {
			$parts[] = sprintf( __( 'angelegt %1$d, wiederverwendet %2$d', 'wp-medien-ordner' ), (int) $event['created'], (int) $event['reused'] );
		}
		if ( isset( $event['user'] ) ) {
			$parts[] = sprintf( __( 'von Benutzer %d', 'wp-medien-ordner' ), (int) $event['user'] );
		}
		if ( in_array( isset( $event['event'] ) ? $event['event'] : '', array( 'folders_deleted', 'folders_reset', 'autosort_completed', 'media_moved', 'folders_imported' ), true ) && isset( $event['count'] ) ) {
			$parts[] = sprintf( __( 'Anzahl %d', 'wp-medien-ordner' ), (int) $event['count'] );
		}
		return implode( ' · ', $parts );
	}
}
