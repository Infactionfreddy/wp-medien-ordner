<?php
/**
 * Deinstallation. Ordner werden nur entfernt, wenn das in den Einstellungen ausdruecklich gewaehlt wurde.
 * Dateien der Mediathek werden in keinem Fall angefasst.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$rmf_settings = (array) get_option( 'royals_media_folders', array() );

if ( ! empty( $rmf_settings['delete_data'] ) ) {
	register_taxonomy( 'royals_media_folder', 'attachment', array( 'hierarchical' => true ) );
	$rmf_ids = get_terms(
		array(
			'taxonomy'   => 'royals_media_folder',
			'hide_empty' => false,
			'fields'     => 'ids',
		)
	);
	if ( ! is_wp_error( $rmf_ids ) ) {
		foreach ( $rmf_ids as $rmf_id ) {
			wp_delete_term( (int) $rmf_id, 'royals_media_folder' );
		}
	}
	delete_option( 'royals_media_folders' );
}
