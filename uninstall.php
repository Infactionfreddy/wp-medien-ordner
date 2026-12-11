<?php
/**
 * Deinstallation. Ordner werden nur entfernt, wenn das in den Einstellungen ausdrücklich gewählt wurde.
 * Dateien der Mediathek werden in keinem Fall angefasst. Neue lokale Protokolloptionen werden immer entfernt.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$rmf_cleanup_site = static function () {
	$settings = (array) get_option( 'royals_media_folders', array() );
	delete_option( 'rmf_audit_log' );
	if ( empty( $settings['delete_data'] ) ) {
		return;
	}
	register_taxonomy( 'royals_media_folder', 'attachment', array( 'hierarchical' => true ) );
	$ids = get_terms(
		array(
			'taxonomy'   => 'royals_media_folder',
			'hide_empty' => false,
			'fields'     => 'ids',
		)
	);
	if ( ! is_wp_error( $ids ) ) {
		foreach ( $ids as $id ) {
			wp_delete_term( (int) $id, 'royals_media_folder' );
		}
	}
	delete_option( 'royals_media_folders' );
};

if ( is_multisite() ) {
	$rmf_current_blog = get_current_blog_id();
	$rmf_site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
	foreach ( $rmf_site_ids as $rmf_site_id ) {
		switch_to_blog( (int) $rmf_site_id );
		$rmf_cleanup_site();
		restore_current_blog();
	}
	if ( get_current_blog_id() !== $rmf_current_blog ) {
		switch_to_blog( $rmf_current_blog );
	}
} else {
	$rmf_cleanup_site();
}
