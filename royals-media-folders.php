<?php
/**
 * Plugin Name: Royals Medien-Ordner
 * Description: Ordner für die Mediathek: Ordnerbaum mit Drag & Drop (Raster- und Listenansicht), Ordner-Kacheln mit Bildvorschau, intelligente Ansichten (Ohne Ordner, Ohne Beitrag, Jahre), Sortierung und automatisches Einsortieren nach Datum, Verwendung oder Beitrag. Erweiterte Suche (Alt-Text, Dateiname, Beitragstitel, Ordner), Filter nach Format/Größe/Alt-Text, Sortierung nach Dateigröße/Abmessung/Dateiname, „Verwendet in“. Ordner-Filter im Medien-Dialog, Uploads landen im aktiven Ordner. Es werden nie Dateien verschoben oder gelöscht, Ordner sind reine Zuordnungen. Menü: Medien › Ordner & Sortierung. WP-CLI: wp royals-media stats|sort|index|reset.
 * Version: 1.1.0
 * Author: Potsdam Royals
 * Requires PHP: 7.4
 * Requires at least: 6.4
 * Text Domain: royals-media-folders
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RMF_VERSION', '1.1.0' );
define( 'RMF_FILE', __FILE__ );
define( 'RMF_DIR', plugin_dir_path( __FILE__ ) );
define( 'RMF_URL', plugin_dir_url( __FILE__ ) );

require_once RMF_DIR . 'includes/class-rmf-folders.php';
require_once RMF_DIR . 'includes/class-rmf-autosort.php';
require_once RMF_DIR . 'includes/class-rmf-search.php';
require_once RMF_DIR . 'includes/class-rmf-rest.php';
require_once RMF_DIR . 'includes/class-rmf-admin.php';

add_action( 'init', array( 'RMF_Folders', 'register' ), 5 );
add_filter( 'pre_insert_term', array( 'RMF_Folders', 'guard_insert' ), 10, 2 );
add_action( 'rest_api_init', array( 'RMF_Rest', 'routes' ) );
add_action( 'add_attachment', array( 'RMF_Autosort', 'on_upload' ) );
RMF_Search::init();

if ( is_admin() ) {
	RMF_Admin::instance();
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once RMF_DIR . 'includes/class-rmf-cli.php';
	WP_CLI::add_command( 'royals-media', 'RMF_CLI' );
}
