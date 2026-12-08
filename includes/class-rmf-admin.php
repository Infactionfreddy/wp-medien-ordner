<?php
/**
 * Backend: Mediathek (Raster + Liste), Medien-Dialog, Feld "Ordner" in den Dateidetails, Einstellungsseite.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RMF_Admin {

	const PAGE  = 'royals-media-folders';
	const NONCE = 'rmf_settings';

	/** @var self */
	private static $instance;

	/** @var bool */
	private $assets_done = false;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'handle_settings' ) );
		add_action( 'admin_init', array( $this, 'strip_taxonomy_input' ), 1 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_enqueue_media', array( $this, 'enqueue_media' ) );
		add_filter( 'ajax_query_attachments_args', array( $this, 'ajax_query' ) );
		add_action( 'pre_get_posts', array( $this, 'list_query' ) );
		add_action( 'restrict_manage_posts', array( $this, 'list_hidden_field' ) );
		add_filter( 'manage_media_columns', array( $this, 'columns' ) );
		add_action( 'manage_media_custom_column', array( $this, 'column' ), 10, 2 );
		add_filter( 'attachment_fields_to_edit', array( $this, 'field_edit' ), 10, 2 );
		add_filter( 'attachment_fields_to_save', array( $this, 'field_save' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( RMF_FILE ), array( $this, 'action_links' ) );
	}

	/* ------------------------------------------------------------------ Assets */

	public function enqueue( $hook ) {
		if ( ! RMF_Folders::can_use() ) {
			return;
		}
		if ( 'upload.php' === $hook ) {
			$mode = ( isset( $GLOBALS['mode'] ) && 'list' === $GLOBALS['mode'] ) ? 'list' : 'grid';
			$this->assets( $mode );
		} elseif ( 'media_page_' . self::PAGE === $hook ) {
			$this->assets( 'settings' );
			wp_enqueue_style( 'wp-plg', RMF_URL . 'assets/wp-plg.css', array(), RMF_VERSION );
		}
	}

	/** Einheitlicher Fuß (Name, Version, Update-URI aus dem Plugin-Kopf). */
	private function fuss() {
		$k = get_file_data( RMF_FILE, array( 'n' => 'Plugin Name', 'v' => 'Version', 'u' => 'Update URI' ) );
		printf( '<p class="wp-plg-fuss">%s %s · infactionfreddy · <a href="%s" target="_blank" rel="noopener">GitHub</a></p>', esc_html( $k['n'] ), esc_html( $k['v'] ), esc_url( $k['u'] ) );
	}

	/** Medien-Dialog auf allen anderen Seiten (Beitrag bearbeiten, Beitragsbild, ...). */
	public function enqueue_media() {
		if ( ! RMF_Folders::can_use() || 'upload.php' === ( $GLOBALS['pagenow'] ?? '' ) ) {
			return;
		}
		$this->assets( 'modal' );
	}

	private function assets( $screen ) {
		if ( $this->assets_done ) {
			return;
		}
		$this->assets_done = true;
		$ver               = RMF_VERSION . '-' . (int) filemtime( RMF_DIR . 'assets/admin.js' );
		wp_enqueue_style( 'rmf-admin', RMF_URL . 'assets/admin.css', array(), $ver );
		$deps = array( 'jquery', 'wp-api-fetch' );
		if ( 'grid' === $screen ) {
			$deps[] = 'media-grid';
		} elseif ( 'modal' === $screen ) {
			$deps[] = 'media-views';
		}
		wp_enqueue_script( 'rmf-admin', RMF_URL . 'assets/admin.js', $deps, $ver, true );

		$view = isset( $_GET['rmf_view'] ) ? RMF_Folders::sanitize_view( sanitize_text_field( wp_unslash( $_GET['rmf_view'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reine Ansicht.
		$data = array(
			'screen'      => $screen,
			'view'        => '' === $view ? 'all' : $view,
			'folders'     => array_values( RMF_Folders::all() ),
			'counts'      => 'modal' === $screen ? null : RMF_Folders::counts(),
			'canManage'   => RMF_Folders::can_manage(),
			'canSettings' => RMF_Folders::can_settings(),
			'urls'        => array(
				'list'     => admin_url( 'upload.php?mode=list' ),
				'grid'     => admin_url( 'upload.php?mode=grid' ),
				'settings' => admin_url( 'upload.php?page=' . self::PAGE ),
			),
			'schemes'     => RMF_Autosort::schemes(),
			'props'       => RMF_Search::props(),
			'i18n'        => $this->strings(),
		);
		wp_add_inline_script( 'rmf-admin', 'window.RMF = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	private function strings() {
		return array(
			'folders'        => __( 'Ordner', 'royals-media-folders' ),
			'all'            => __( 'Alle Medien', 'royals-media-folders' ),
			'none'           => __( 'Ohne Ordner', 'royals-media-folders' ),
			'noneHint'       => __( 'Dateien, die noch keinem Ordner zugeordnet sind', 'royals-media-folders' ),
			'unattached'     => __( 'Ohne Beitrag', 'royals-media-folders' ),
			'unattachedHint' => __( 'Nicht an einen Beitrag oder eine Seite angehängt. Kann trotzdem verwendet sein, z. B. als Logo oder in einer Galerie.', 'royals-media-folders' ),
			'years'          => __( 'Nach Jahr', 'royals-media-folders' ),
			'newFolder'      => __( 'Neuer Ordner', 'royals-media-folders' ),
			'newSubfolder'   => __( 'Unterordner anlegen', 'royals-media-folders' ),
			'rename'         => __( 'Umbenennen', 'royals-media-folders' ),
			'delete'         => __( 'Löschen', 'royals-media-folders' ),
			'search'         => __( 'Ordner suchen …', 'royals-media-folders' ),
			'sortFolders'    => __( 'Ordner sortieren', 'royals-media-folders' ),
			'sortManual'     => __( 'Eigene Reihenfolge', 'royals-media-folders' ),
			'sortNameAsc'    => __( 'Name A–Z', 'royals-media-folders' ),
			'sortNameDesc'   => __( 'Name Z–A', 'royals-media-folders' ),
			'sortCount'      => __( 'Meiste Dateien', 'royals-media-folders' ),
			'sortMedia'      => __( 'Sortierung', 'royals-media-folders' ),
			'newest'         => __( 'Neueste zuerst', 'royals-media-folders' ),
			'oldest'         => __( 'Älteste zuerst', 'royals-media-folders' ),
			'titleAsc'       => __( 'Titel A–Z', 'royals-media-folders' ),
			'titleDesc'      => __( 'Titel Z–A', 'royals-media-folders' ),
			'modified'       => __( 'Zuletzt geändert', 'royals-media-folders' ),
			'menuOrder'      => __( 'Reihenfolge im Beitrag', 'royals-media-folders' ),
			'sortBytes'      => __( 'Größte Datei zuerst', 'royals-media-folders' ),
			'sortLong'       => __( 'Größte Abmessung zuerst', 'royals-media-folders' ),
			'sortFilename'   => __( 'Dateiname A–Z', 'royals-media-folders' ),
			'propLabel'      => __( 'Eigenschaften', 'royals-media-folders' ),
			'propAll'        => __( 'Alle Eigenschaften', 'royals-media-folders' ),
			'resizeSidebar'  => __( 'Breite der Ordner-Spalte', 'royals-media-folders' ),
			'resizeHint'     => __( 'Ziehen ändert die Breite (wird gemerkt). Doppelklick: wieder automatisch.', 'royals-media-folders' ),
			'changeFolder'   => __( 'Ordner ändern', 'royals-media-folders' ),
			'newFolderShort' => __( 'Neu', 'royals-media-folders' ),
			'newFolderIn'    => __( 'Neuer Ordner in „%s“', 'royals-media-folders' ),
			'noFoldersYet'   => __( 'Noch keine Ordner. Mit „Neu“ anlegen oder unter Medien › Ordner & Sortierung automatisch einsortieren.', 'royals-media-folders' ),
			'filterFolder'   => __( 'Nach Ordner filtern', 'royals-media-folders' ),
			'allFolders'     => __( 'Alle Ordner', 'royals-media-folders' ),
			'files'          => __( 'Dateien', 'royals-media-folders' ),
			'file'           => __( 'Datei', 'royals-media-folders' ),
			'subfolders'     => __( 'Ordner', 'royals-media-folders' ),
			'moveTo'         => __( 'Verschieben nach …', 'royals-media-folders' ),
			'moveHere'       => __( 'Hierher verschieben', 'royals-media-folders' ),
			'moved'          => __( '%d Datei(en) verschoben nach „%s“.', 'royals-media-folders' ),
			'movedNone'      => __( '%d Datei(en) aus ihren Ordnern genommen.', 'royals-media-folders' ),
			'skipped'        => __( '%d Datei(en) übersprungen (keine Berechtigung).', 'royals-media-folders' ),
			'selectFirst'    => __( 'Bitte zuerst Dateien auswählen (Mehrfachauswahl oder Häkchen).', 'royals-media-folders' ),
			'confirmDelete'  => __( "Ordner „%s“ löschen?\n\nEnthaltene Dateien und Unterordner wandern eine Ebene nach oben. Es werden keine Dateien gelöscht.", 'royals-media-folders' ),
			'deleted'        => __( 'Ordner gelöscht.', 'royals-media-folders' ),
			'created'        => __( 'Ordner „%s“ angelegt.', 'royals-media-folders' ),
			'error'          => __( 'Das hat nicht geklappt: %s', 'royals-media-folders' ),
			'emptyFolder'    => __( 'Dieser Ordner hat keine Unterordner.', 'royals-media-folders' ),
			'hideTiles'      => __( 'Unterordner ausblenden', 'royals-media-folders' ),
			'showTiles'      => __( 'Unterordner einblenden', 'royals-media-folders' ),
			'pickFolder'     => __( 'Zielordner wählen', 'royals-media-folders' ),
			'cancel'         => __( 'Abbrechen', 'royals-media-folders' ),
			'noMatch'        => __( 'Kein Ordner gefunden.', 'royals-media-folders' ),
			'dragHint'       => __( 'Tipp: Dateien auf einen Ordner ziehen. Mehrere Dateien: erst „Mehrfachauswahl“, dann ziehen.', 'royals-media-folders' ),
			'toggleSidebar'  => __( 'Ordner anzeigen', 'royals-media-folders' ),
			'settings'       => __( 'Ordner & Sortierung', 'royals-media-folders' ),
			'expand'         => __( 'Aufklappen', 'royals-media-folders' ),
			'collapse'       => __( 'Zuklappen', 'royals-media-folders' ),
			'planTitle'      => __( 'Vorschau', 'royals-media-folders' ),
			'planFiles'      => __( '%1$d Dateien ohne Ordner werden in %2$d Ordner einsortiert, davon %3$d neu.', 'royals-media-folders' ),
			'planNothing'    => __( 'Alle Dateien liegen bereits in Ordnern. Es gibt nichts zu tun.', 'royals-media-folders' ),
			'running'        => __( 'Sortiere … %1$d von %2$d', 'royals-media-folders' ),
			'done'           => __( 'Fertig: %d Dateien einsortiert.', 'royals-media-folders' ),
			'doneErrors'     => __( '%d Dateien konnten nicht einsortiert werden.', 'royals-media-folders' ),
			'confirmRun'     => __( 'Jetzt %d Dateien automatisch einsortieren? Bereits sortierte Dateien bleiben unverändert.', 'royals-media-folders' ),
			'confirmReset'   => __( 'Wirklich ALLE Ordner entfernen? Die Dateien bleiben erhalten und stehen danach unter „Ohne Ordner“. Zum Bestätigen RESET eintippen:', 'royals-media-folders' ),
			'resetDone'      => __( '%d Ordner entfernt.', 'royals-media-folders' ),
			'countHint'      => __( '%1$d direkt in diesem Ordner, %2$d mit Unterordnern', 'royals-media-folders' ),
			'showAll'        => __( 'Alle %d Ordner anzeigen', 'royals-media-folders' ),
			'planGroups'     => __( 'Oberste Ebene:', 'royals-media-folders' ),
			'planTop'        => __( 'Größte Zielordner', 'royals-media-folders' ),
		);
	}

	/* ------------------------------------------------------------------ Abfragen */

	/** Raster-Ansicht und Medien-Dialog (admin-ajax query-attachments). */
	public function ajax_query( $query ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Core prueft upload_files, reine Leseabfrage.
		if ( is_array( $query ) && isset( $_REQUEST['query']['rmf_view'] ) && RMF_Folders::can_use() ) {
			$view  = sanitize_text_field( wp_unslash( $_REQUEST['query']['rmf_view'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$query = RMF_Folders::apply_view( $query, $view );
		}
		return $query;
	}

	/** Listen-Ansicht: ?rmf_view=... */
	public function list_query( $q ) {
		global $pagenow;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reine Ansicht.
		if ( ! is_admin() || 'upload.php' !== $pagenow || ! $q->is_main_query() || empty( $_GET['rmf_view'] ) ) {
			return;
		}
		$view = RMF_Folders::sanitize_view( sanitize_text_field( wp_unslash( $_GET['rmf_view'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$base = array();
		foreach ( array( 'tax_query', 'date_query' ) as $key ) {
			$val = $q->get( $key );
			if ( is_array( $val ) && $val ) {
				$base[ $key ] = $val;
			}
		}
		foreach ( RMF_Folders::apply_view( $base, $view ) as $key => $val ) {
			$q->set( $key, $val );
		}
	}

	/** Ansicht beim Filtern/Suchen in der Liste beibehalten. */
	public function list_hidden_field( $post_type ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'attachment' !== $post_type || empty( $_GET['rmf_view'] ) ) {
			return;
		}
		$view = RMF_Folders::sanitize_view( sanitize_text_field( wp_unslash( $_GET['rmf_view'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $view ) {
			printf( '<input type="hidden" name="rmf_view" value="%s" />', esc_attr( $view ) );
		}
	}

	/* ------------------------------------------------------------------ Liste: Spalte "Ordner" */

	public function columns( $cols ) {
		$out = array();
		foreach ( $cols as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'author' === $key ) {
				$out['rmf_folder'] = __( 'Ordner', 'royals-media-folders' );
			}
		}
		if ( ! isset( $out['rmf_folder'] ) ) {
			$out['rmf_folder'] = __( 'Ordner', 'royals-media-folders' );
		}
		return $out;
	}

	public function column( $col, $post_id ) {
		if ( 'rmf_folder' !== $col ) {
			return;
		}
		$fid = RMF_Folders::folder_of( $post_id );
		echo '<span class="rmf-col" data-folder="' . (int) $fid . '">';
		if ( $fid ) {
			printf(
				'<a href="%s">%s</a>',
				esc_url( add_query_arg( 'rmf_view', $fid, admin_url( 'upload.php?mode=list' ) ) ),
				esc_html( RMF_Folders::path( $fid ) )
			);
		} else {
			echo '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'Ohne Ordner', 'royals-media-folders' ) . '</span>';
		}
		echo '</span>';
	}

	/* ------------------------------------------------------------------ Dateidetails: Feld "Ordner" */

	/**
	 * Core setzt beim Speichern von Anhaengen jede Anhang-Taxonomie direkt aus attachments[ID][taxonomie]
	 * (Namen, kommagetrennt). Fuer die Ordner-Taxonomie gilt ausschliesslich das Feld rmf_folder.
	 */
	public function strip_taxonomy_input() {
		foreach ( array( '_POST', '_REQUEST', '_GET' ) as $global ) {
			if ( empty( $GLOBALS[ $global ]['attachments'] ) || ! is_array( $GLOBALS[ $global ]['attachments'] ) ) {
				continue;
			}
			foreach ( $GLOBALS[ $global ]['attachments'] as $key => $data ) {
				if ( is_array( $data ) && isset( $data[ RMF_Folders::TAX ] ) ) {
					unset( $GLOBALS[ $global ]['attachments'][ $key ][ RMF_Folders::TAX ] );
				}
			}
		}
	}

	/** Ordner als [id => "— — Name"] in Baumreihenfolge. */
	private function folder_options() {
		static $opts = null;
		if ( null !== $opts ) {
			return $opts;
		}
		$opts = array();
		$walk = function ( $parent, $depth ) use ( &$walk, &$opts ) {
			foreach ( RMF_Folders::sorted_children( $parent ) as $id ) {
				$f           = RMF_Folders::get( $id );
				$opts[ $id ] = str_repeat( '— ', $depth ) . $f['name'];
				$walk( $id, $depth + 1 );
			}
		};
		$walk( 0, 0 );
		return $opts;
	}

	public function field_edit( $fields, $post ) {
		if ( ! RMF_Folders::can_use() || ! $post instanceof WP_Post ) {
			return $fields;
		}
		$current = RMF_Folders::folder_of( $post->ID );
		$name    = 'attachments[' . (int) $post->ID . '][rmf_folder]';
		$html    = '<select class="rmf-field" name="' . esc_attr( $name ) . '" id="' . esc_attr( 'attachments-' . (int) $post->ID . '-rmf_folder' ) . '" data-current="' . (int) $current . '">';
		$html   .= '<option value="0">' . esc_html__( '— Ohne Ordner —', 'royals-media-folders' ) . '</option>';
		if ( wp_doing_ajax() ) {
			// Mediathek/Medien-Dialog: je Datei nur der aktuelle Ordner, die Liste fuellt admin.js beim Oeffnen
			// (sonst traegt jede Datei der Abfrage alle Ordner mit, bei 80 Dateien x 500 Ordnern Megabytes).
			if ( $current ) {
				$html .= '<option value="' . (int) $current . '" selected="selected">' . esc_html( RMF_Folders::path( $current ) ) . '</option>';
			}
		} else {
			foreach ( $this->folder_options() as $id => $label ) {
				$html .= '<option value="' . (int) $id . '"' . selected( $current, $id, false ) . '>' . esc_html( $label ) . '</option>';
			}
		}
		$html .= '</select>';

		$fields['rmf_folder'] = array(
			'label'         => __( 'Ordner', 'royals-media-folders' ),
			'input'         => 'html',
			'html'          => $html,
			'show_in_edit'  => true,
			'show_in_modal' => true,
		);
		return $fields;
	}

	public function field_save( $post, $attachment ) {
		if ( ! isset( $attachment['rmf_folder'] ) || empty( $post['ID'] ) ) {
			return $post;
		}
		$id     = (int) $post['ID'];
		$folder = absint( $attachment['rmf_folder'] );
		if ( current_user_can( 'edit_post', $id ) && ( 0 === $folder || RMF_Folders::exists( $folder ) ) && RMF_Folders::folder_of( $id ) !== $folder ) {
			RMF_Folders::assign( array( $id ), $folder );
		}
		return $post;
	}

	/* ------------------------------------------------------------------ Einstellungsseite */

	public function action_links( $links ) {
		if ( RMF_Folders::can_settings() ) {
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'upload.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Einstellungen', 'royals-media-folders' ) . '</a>' );
		}
		return $links;
	}

	public function menu() {
		add_media_page(
			__( 'Medien-Ordner: Ordner & Sortierung', 'royals-media-folders' ),
			__( 'Ordner & Sortierung', 'royals-media-folders' ),
			RMF_Folders::settings_cap(),
			self::PAGE,
			array( $this, 'render' )
		);
	}

	public function handle_settings() {
		if ( ! isset( $_POST['rmf_save'] ) || ! RMF_Folders::can_settings() ) {
			return;
		}
		check_admin_referer( self::NONCE );
		$scheme = isset( $_POST['upload_scheme'] ) ? sanitize_key( wp_unslash( $_POST['upload_scheme'] ) ) : '';
		$s      = array(
			'upload_scheme' => RMF_Autosort::valid_scheme( $scheme ) ? $scheme : '',
			// Wirkt nur beim Deinstallieren – das dürfen nur Administratoren, darum ändern auch nur sie diese Option.
			'delete_data'   => current_user_can( 'manage_options' ) ? ( empty( $_POST['delete_data'] ) ? 0 : 1 ) : (int) RMF_Folders::settings()['delete_data'],
		);
		update_option( RMF_Folders::OPTION, $s, false );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'  => self::PAGE,
					'saved' => 1,
				),
				admin_url( 'upload.php' )
			)
		);
		exit;
	}

	public function render() {
		if ( ! RMF_Folders::can_settings() ) {
			return;
		}
		$s       = RMF_Folders::settings();
		$c       = RMF_Folders::counts();
		$folders = count( RMF_Folders::all() );
		$schemes = RMF_Autosort::schemes();
		?>
		<div class="wrap rmf-settings wp-plg">
			<h1><?php esc_html_e( 'Ordner & Sortierung', 'royals-media-folders' ); ?></h1>
			<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Einstellungen gespeichert.', 'royals-media-folders' ); ?></p></div>
			<?php endif; ?>

			<div class="rmf-stats">
				<a class="rmf-stat" href="<?php echo esc_url( admin_url( 'upload.php' ) ); ?>">
					<strong data-rmf-stat="all"><?php echo esc_html( number_format_i18n( $c['all'] ) ); ?></strong>
					<span><?php esc_html_e( 'Dateien gesamt', 'royals-media-folders' ); ?></span>
				</a>
				<a class="rmf-stat rmf-stat--warn" href="<?php echo esc_url( admin_url( 'upload.php?rmf_view=none' ) ); ?>">
					<strong data-rmf-stat="none"><?php echo esc_html( number_format_i18n( $c['none'] ) ); ?></strong>
					<span><?php esc_html_e( 'ohne Ordner', 'royals-media-folders' ); ?></span>
				</a>
				<div class="rmf-stat">
					<strong data-rmf-stat="folders"><?php echo esc_html( number_format_i18n( $folders ) ); ?></strong>
					<span><?php esc_html_e( 'Ordner', 'royals-media-folders' ); ?></span>
				</div>
				<a class="rmf-stat" href="<?php echo esc_url( admin_url( 'upload.php?rmf_view=unattached' ) ); ?>">
					<strong><?php echo esc_html( number_format_i18n( $c['unattached'] ) ); ?></strong>
					<span><?php esc_html_e( 'ohne Beitrag', 'royals-media-folders' ); ?></span>
				</a>
			</div>

			<div class="rmf-card">
				<h2><?php esc_html_e( 'Automatisch einsortieren', 'royals-media-folders' ); ?></h2>
				<p><?php esc_html_e( 'Legt passende Ordner an und ordnet alle Dateien ohne Ordner zu. Bereits einsortierte Dateien bleiben unverändert. Es werden keine Dateien auf dem Server verschoben, URLs bleiben gleich.', 'royals-media-folders' ); ?></p>
				<fieldset class="rmf-schemes">
					<legend class="screen-reader-text"><?php esc_html_e( 'Schema', 'royals-media-folders' ); ?></legend>
					<?php $first = true; ?>
					<?php foreach ( $schemes as $key => $scheme ) : ?>
						<label class="rmf-scheme">
							<input type="radio" name="rmf_scheme" value="<?php echo esc_attr( $key ); ?>" <?php checked( $first ); ?> />
							<span>
								<strong><?php echo esc_html( $scheme['label'] ); ?></strong>
								<em><?php echo esc_html( $scheme['example'] ); ?></em>
							</span>
						</label>
						<?php $first = false; ?>
					<?php endforeach; ?>
				</fieldset>
				<p class="rmf-actions">
					<button type="button" class="button" id="rmf-plan"><?php esc_html_e( 'Vorschau berechnen', 'royals-media-folders' ); ?></button>
					<button type="button" class="button button-primary" id="rmf-run" disabled><?php esc_html_e( 'Jetzt einsortieren', 'royals-media-folders' ); ?></button>
				</p>
				<div id="rmf-progress" class="rmf-progress" hidden><div class="rmf-progress__bar"></div></div>
				<div id="rmf-result" class="rmf-result" aria-live="polite"></div>
			</div>

			<form method="post" class="rmf-card">
				<?php wp_nonce_field( self::NONCE ); ?>
				<h2><?php esc_html_e( 'Neue Uploads', 'royals-media-folders' ); ?></h2>
				<p><?php esc_html_e( 'Dateien, die in einem geöffneten Ordner hochgeladen werden, landen immer in diesem Ordner. Für alle anderen Uploads (z. B. direkt im Beitrag) gilt:', 'royals-media-folders' ); ?></p>
				<p>
					<label for="rmf-upload-scheme" class="screen-reader-text"><?php esc_html_e( 'Regel für neue Uploads', 'royals-media-folders' ); ?></label>
					<select name="upload_scheme" id="rmf-upload-scheme">
						<option value="" <?php selected( $s['upload_scheme'], '' ); ?>><?php esc_html_e( 'Nicht automatisch einsortieren (bleiben „Ohne Ordner“)', 'royals-media-folders' ); ?></option>
						<?php foreach ( $schemes as $key => $scheme ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $s['upload_scheme'], $key ); ?>>
								<?php
								/* translators: %s: Schema-Name */
								echo esc_html( sprintf( __( 'Automatisch: %s', 'royals-media-folders' ), $scheme['label'] ) );
								?>
							</option>
						<?php endforeach; ?>
					</select>
				</p>
				<h2><?php esc_html_e( 'Deinstallation', 'royals-media-folders' ); ?></h2>
				<p>
					<label>
						<input type="checkbox" name="delete_data" value="1" <?php checked( $s['delete_data'], 1 ); ?> <?php disabled( ! current_user_can( 'manage_options' ) ); ?> />
						<?php esc_html_e( 'Beim Löschen des Plugins alle Ordner entfernen (Dateien bleiben immer erhalten).', 'royals-media-folders' ); ?>
						<?php if ( ! current_user_can( 'manage_options' ) ) : ?><span class="description"><?php esc_html_e( '(nur Administratoren)', 'royals-media-folders' ); ?></span><?php endif; ?>
					</label>
				</p>
				<p><button type="submit" name="rmf_save" value="1" class="button button-primary"><?php esc_html_e( 'Speichern', 'royals-media-folders' ); ?></button></p>
			</form>

			<div class="rmf-card rmf-card--danger">
				<h2><?php esc_html_e( 'Neu anfangen', 'royals-media-folders' ); ?></h2>
				<p><?php esc_html_e( 'Entfernt alle Ordner. Alle Dateien bleiben erhalten und stehen danach unter „Ohne Ordner“. Praktisch, um mit einem anderen Schema neu zu sortieren.', 'royals-media-folders' ); ?></p>
				<p><button type="button" class="button button-link-delete" id="rmf-reset"><?php esc_html_e( 'Alle Ordner entfernen …', 'royals-media-folders' ); ?></button></p>
			</div>

			<p class="description">
				<?php esc_html_e( 'WP-CLI: wp medien-ordner stats · wp medien-ordner sort --scheme=date|type|post [--dry-run] · wp medien-ordner reset --yes', 'royals-media-folders' ); ?>
			</p>
			<?php $this->fuss(); ?>
		</div>
		<?php
	}
}
