<?php
/**
 * Suche, Filter und Sortierung in Mediathek (Raster, Liste), Medien-Dialog und REST-Medienliste.
 *
 * - Suchfeld findet zusaetzlich: Dateiname, Alt-Text, Titel des zugehoerigen Beitrags (post_parent), Titel der
 *   Beitraege mit dem Bild als Beitragsbild, Ordnername. Mehrere Woerter: jedes muss irgendwo vorkommen.
 * - Filter "Eigenschaften" (rmf_prop): Quer-/Hochformat, quadratisch, Panorama, gross, klein, ohne Alt-Text.
 * - Sortierung (rmf_sort): groesste Datei, groesste Abmessung, Dateiname.
 * - "Verwendet in" in den Dateidetails (im Medien-Dialog per REST nachgeladen).
 *
 * Fuer schnelle Filter/Sortierung liegen je Anhang drei Werte als Postmeta: _rmf_shape, _rmf_long, _rmf_bytes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RMF_Search {

	const META_SHAPE    = '_rmf_shape';
	const META_LONG     = '_rmf_long';
	const META_BYTES    = '_rmf_bytes';
	const OPT_INDEX     = 'rmf_index_version';
	const INDEX_VERSION = 1;

	/** Bild-IDs in diesen Feldern zaehlen als Verwendung (wie Royals WebP-Konverter › Duplikate). */
	const ID_META_KEYS    = array( '_thumbnail_id', 'banner_image', 'feature_image', 'custom_banner_image', '_yoast_wpseo_twitter-image-id', '_yoast_wpseo_opengraph-image-id' );
	const ID_META_PATTERN = '(^|_)(image|logo|img|photo|bild|thumbnail_id|image_id)$';

	public static function init() {
		add_filter( 'wp_update_attachment_metadata', array( __CLASS__, 'on_metadata' ), 20, 2 );
		add_action( 'add_attachment', array( __CLASS__, 'index' ), 20 );
		add_filter( 'posts_search', array( __CLASS__, 'search_sql' ), 10, 2 );
		add_filter( 'posts_clauses', array( __CLASS__, 'sort_clauses' ), 10, 2 );
		add_filter( 'ajax_query_attachments_args', array( __CLASS__, 'ajax_args' ), 15 );
		add_filter( 'rest_attachment_query', array( __CLASS__, 'rest_args' ), 15, 2 );
		if ( is_admin() ) {
			add_action( 'pre_get_posts', array( __CLASS__, 'list_args' ), 15 );
			add_action( 'admin_init', array( __CLASS__, 'maybe_backfill' ) );
			add_filter( 'manage_media_columns', array( __CLASS__, 'columns' ), 20 );
			add_action( 'manage_media_custom_column', array( __CLASS__, 'column' ), 10, 2 );
			add_filter( 'manage_upload_sortable_columns', array( __CLASS__, 'sortable' ) );
			add_action( 'restrict_manage_posts', array( __CLASS__, 'list_filter' ), 20 );
		}
		add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'usage_field' ), 40, 2 );
	}

	/** Filter "Eigenschaften": Schluessel => Bezeichnung. */
	public static function props() {
		return array(
			'landscape' => __( 'Querformat', 'royals-media-folders' ),
			'portrait'  => __( 'Hochformat', 'royals-media-folders' ),
			'square'    => __( 'Quadratisch', 'royals-media-folders' ),
			'panorama'  => __( 'Panorama / Banner', 'royals-media-folders' ),
			'large'     => __( 'Groß (ab 1920 px)', 'royals-media-folders' ),
			'small'     => __( 'Klein (unter 600 px)', 'royals-media-folders' ),
			'noalt'     => __( 'Ohne Alt-Text', 'royals-media-folders' ),
		);
	}

	/** Sortierungen: Schluessel => [ Meta-Schluessel, Standard-Reihenfolge ]. */
	private static function sorts() {
		return array(
			'bytes'    => array( self::META_BYTES, 'DESC' ),
			'long'     => array( self::META_LONG, 'DESC' ),
			'filename' => array( '_wp_attached_file', 'ASC' ),
		);
	}

	/* ------------------------------------------------------------------ Index */

	public static function shape( $w, $h ) {
		if ( ! $w || ! $h ) {
			return '';
		}
		$r = $w / $h;
		if ( $r >= 2.2 ) {
			return 'panorama';
		}
		if ( $r > 1.05 ) {
			return 'landscape';
		}
		return $r < 0.95 ? 'portrait' : 'square';
	}

	/** Index-Werte eines Anhangs schreiben (aus uebergebenen oder gespeicherten Metadaten). */
	public static function index( $id, $meta = null ) {
		$id   = (int) $id;
		$meta = is_array( $meta ) ? $meta : wp_get_attachment_metadata( $id );
		$w    = (int) ( $meta['width'] ?? 0 );
		$h    = (int) ( $meta['height'] ?? 0 );
		$file = get_attached_file( $id );
		$size = ! empty( $meta['filesize'] ) ? (int) $meta['filesize'] : ( $file && file_exists( $file ) ? (int) filesize( $file ) : 0 );
		update_post_meta( $id, self::META_SHAPE, self::shape( $w, $h ) );
		update_post_meta( $id, self::META_LONG, max( $w, $h ) );
		update_post_meta( $id, self::META_BYTES, $size );
	}

	public static function on_metadata( $data, $id ) {
		if ( $id && 'attachment' === get_post_type( $id ) ) {
			self::index( $id, $data );
		}
		return $data;
	}

	/** Anhaenge ohne Index. */
	private static function unindexed( $limit ) {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type = 'attachment' AND m.meta_id IS NULL LIMIT %d", self::META_BYTES, $limit ) ) );
	}

	/** Bestand nachindizieren, hoechstens $seconds Sekunden. Rueckgabe: noch offen. */
	public static function backfill( $seconds = 5 ) {
		$start = microtime( true );
		do {
			$ids = self::unindexed( 200 );
			foreach ( $ids as $id ) {
				self::index( $id );
			}
		} while ( $ids && microtime( true ) - $start < $seconds );
		$left = count( self::unindexed( 100000 ) );
		if ( ! $left ) {
			update_option( self::OPT_INDEX, self::INDEX_VERSION, false );
		}
		return $left;
	}

	public static function maybe_backfill() {
		if ( (int) get_option( self::OPT_INDEX, 0 ) >= self::INDEX_VERSION || wp_doing_ajax() || ! current_user_can( 'upload_files' ) ) {
			return;
		}
		self::backfill( 5 );
	}

	/* ------------------------------------------------------------------ Abfragen */

	/** Raster-Ansicht und Medien-Dialog (admin-ajax query-attachments). */
	public static function ajax_args( $query ) {
		if ( ! is_array( $query ) ) {
			return $query;
		}
		$query['rmf_search'] = 1;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Core prueft upload_files, reine Leseabfrage.
		$prop = isset( $_REQUEST['query']['rmf_prop'] ) ? sanitize_key( wp_unslash( $_REQUEST['query']['rmf_prop'] ) ) : '';
		$sort = isset( $_REQUEST['query']['rmf_sort'] ) ? sanitize_key( wp_unslash( $_REQUEST['query']['rmf_sort'] ) ) : '';
		// phpcs:enable
		$query = self::apply_prop( $query, $prop );
		if ( isset( self::sorts()[ $sort ] ) ) {
			$query['rmf_sort'] = $sort;
		}
		return $query;
	}

	/** REST-Medienliste (Block-Editor): erweiterte Suche. */
	public static function rest_args( $args, $request ) {
		if ( ! empty( $request['search'] ) ) {
			$args['rmf_search'] = 1;
		}
		return $args;
	}

	/** Listen-Ansicht: ?rmf_prop=…, ?orderby=rmf_bytes|rmf_long|rmf_filename */
	public static function list_args( $q ) {
		global $pagenow;
		if ( 'upload.php' !== $pagenow || ! $q->is_main_query() ) {
			return;
		}
		$q->set( 'rmf_search', 1 );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reine Ansicht.
		$prop = isset( $_GET['rmf_prop'] ) ? sanitize_key( wp_unslash( $_GET['rmf_prop'] ) ) : '';
		if ( '' !== $prop ) {
			$args = self::apply_prop(
				array(
					'meta_query'     => $q->get( 'meta_query' ),
					'post_mime_type' => $q->get( 'post_mime_type' ),
				),
				$prop
			);
			$q->set( 'meta_query', $args['meta_query'] );
			if ( ! empty( $args['post_mime_type'] ) ) {
				$q->set( 'post_mime_type', $args['post_mime_type'] );
			}
		}
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
		if ( 0 === strpos( $orderby, 'rmf_' ) && isset( self::sorts()[ substr( $orderby, 4 ) ] ) ) {
			$q->set( 'rmf_sort', substr( $orderby, 4 ) );
			$q->set( 'rmf_order', isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ? 'ASC' : 'DESC' );
		}
		// phpcs:enable
	}

	/** Filter "Eigenschaften" in Abfrage-Argumente uebersetzen. */
	public static function apply_prop( array $q, $prop ) {
		if ( ! isset( self::props()[ $prop ] ) ) {
			return $q;
		}
		switch ( $prop ) {
			case 'large':
				$clause = array( 'key' => self::META_LONG, 'value' => 1920, 'compare' => '>=', 'type' => 'NUMERIC' );
				break;
			case 'small':
				$clause = array( 'key' => self::META_LONG, 'value' => array( 1, 599 ), 'compare' => 'BETWEEN', 'type' => 'NUMERIC' );
				break;
			case 'noalt':
				$clause = array(
					'relation' => 'OR',
					array( 'key' => '_wp_attachment_image_alt', 'compare' => 'NOT EXISTS' ),
					array( 'key' => '_wp_attachment_image_alt', 'value' => '', 'compare' => '=' ),
				);
				if ( empty( $q['post_mime_type'] ) ) {
					$q['post_mime_type'] = 'image';
				}
				break;
			default:
				$clause = array( 'key' => self::META_SHAPE, 'value' => $prop );
		}
		$mq              = isset( $q['meta_query'] ) && is_array( $q['meta_query'] ) && $q['meta_query'] ? $q['meta_query'] : array();
		$q['meta_query'] = $mq ? array( 'relation' => 'AND', $mq, $clause ) : array( $clause );
		return $q;
	}

	/**
	 * Erweiterte Suche: je Suchwort ODER ueber Titel/Beschriftung/Beschreibung, Dateiname, Alt-Text, Titel des
	 * zugehoerigen Beitrags, Titel der Beitraege mit dem Bild als Beitragsbild, Ordnername. Woerter mit "-" schliessen aus.
	 */
	public static function search_sql( $search, $q ) {
		if ( ! $q->get( 'rmf_search' ) || '' === trim( (string) $q->get( 's' ) ) ) {
			return $search;
		}
		$terms = (array) $q->get( 'search_terms' );
		if ( ! $terms ) {
			return $search;
		}
		global $wpdb;
		$prefix = apply_filters( 'wp_query_search_exclusion_prefix', '-' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core-Filter.
		$parts  = array();
		foreach ( $terms as $term ) {
			$exclude = $prefix && 0 === strpos( $term, $prefix );
			if ( $exclude ) {
				$term = substr( $term, strlen( $prefix ) );
			}
			if ( '' === $term ) {
				continue;
			}
			$any     = self::any_field( '%' . $wpdb->esc_like( $term ) . '%' );
			$parts[] = $exclude ? "NOT {$any}" : $any;
		}
		if ( ! $parts ) {
			return $search;
		}
		$sql = ' AND (' . implode( ' AND ', $parts ) . ') ';
		if ( ! is_user_logged_in() ) {
			$sql .= " AND ({$wpdb->posts}.post_password = '') ";
		}
		return $sql;
	}

	private static function any_field( $like ) {
		global $wpdb;
		$p = $wpdb->posts;
		$m = $wpdb->postmeta;
		return $wpdb->prepare(
			"({$p}.post_title LIKE %s OR {$p}.post_excerpt LIKE %s OR {$p}.post_content LIKE %s
			OR {$p}.ID IN ( SELECT sm.post_id FROM {$m} sm WHERE sm.meta_key IN ('_wp_attached_file','_wp_attachment_image_alt') AND sm.meta_value LIKE %s )
			OR {$p}.post_parent IN ( SELECT sp.ID FROM {$p} sp WHERE sp.post_type NOT IN ('attachment','revision','nav_menu_item') AND sp.post_title LIKE %s )
			OR {$p}.ID IN ( SELECT CAST(st.meta_value AS UNSIGNED) FROM {$m} st INNER JOIN {$p} stp ON stp.ID = st.post_id WHERE st.meta_key = '_thumbnail_id' AND stp.post_type <> 'revision' AND stp.post_title LIKE %s )
			OR {$p}.ID IN ( SELECT tr.object_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s INNER JOIN {$wpdb->terms} te ON te.term_id = tt.term_id WHERE te.name LIKE %s ))",
			$like,
			$like,
			$like,
			$like,
			$like,
			$like,
			RMF_Folders::TAX,
			$like
		);
	}

	/** Sortierung nach Index-Wert bzw. Dateiname (ohne Ordnerpfad). */
	public static function sort_clauses( $clauses, $q ) {
		$sort  = (string) $q->get( 'rmf_sort' );
		$sorts = self::sorts();
		if ( ! isset( $sorts[ $sort ] ) ) {
			return $clauses;
		}
		global $wpdb;
		list( $key, $default ) = $sorts[ $sort ];
		$order                 = $q->get( 'rmf_order' ) ? ( 'ASC' === $q->get( 'rmf_order' ) ? 'ASC' : 'DESC' ) : $default;
		$clauses['join']      .= $wpdb->prepare( " LEFT JOIN {$wpdb->postmeta} rmfsort ON ( rmfsort.post_id = {$wpdb->posts}.ID AND rmfsort.meta_key = %s )", $key );
		$expr                  = 'filename' === $sort ? "SUBSTRING_INDEX(rmfsort.meta_value, '/', -1)" : 'CAST(rmfsort.meta_value AS UNSIGNED)';
		// Eintraege ohne Wert (keine Datei, kein Bild) immer ans Ende.
		$clauses['orderby']    = "( rmfsort.meta_value IS NULL OR rmfsort.meta_value IN ('', '0') ) ASC, {$expr} {$order}, {$wpdb->posts}.ID DESC";
		return $clauses;
	}

	/* ------------------------------------------------------------------ Liste: Spalten, Filter */

	public static function columns( $cols ) {
		$out = array();
		foreach ( $cols as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out['rmf_dims']  = __( 'Maße', 'royals-media-folders' );
				$out['rmf_bytes'] = __( 'Größe', 'royals-media-folders' );
			}
		}
		return $out;
	}

	public static function column( $col, $id ) {
		if ( 'rmf_dims' === $col ) {
			$m = wp_get_attachment_metadata( $id );
			echo ! empty( $m['width'] ) ? esc_html( (int) $m['width'] . '×' . (int) $m['height'] ) : '<span aria-hidden="true">—</span>';
		} elseif ( 'rmf_bytes' === $col ) {
			$b = (int) get_post_meta( $id, self::META_BYTES, true );
			echo $b ? esc_html( size_format( $b, $b < MB_IN_BYTES ? 0 : 1 ) ) : '<span aria-hidden="true">—</span>';
		}
	}

	public static function sortable( $cols ) {
		$cols['rmf_dims']  = array( 'rmf_long', true );
		$cols['rmf_bytes'] = array( 'rmf_bytes', true );
		return $cols;
	}

	public static function list_filter( $post_type ) {
		if ( 'attachment' !== $post_type ) {
			return;
		}
		$cur = isset( $_GET['rmf_prop'] ) ? sanitize_key( wp_unslash( $_GET['rmf_prop'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<label for="rmf-prop-filter" class="screen-reader-text">' . esc_html__( 'Nach Eigenschaft filtern', 'royals-media-folders' ) . '</label>';
		echo '<select name="rmf_prop" id="rmf-prop-filter"><option value="">' . esc_html__( 'Alle Eigenschaften', 'royals-media-folders' ) . '</option>';
		foreach ( self::props() as $key => $label ) {
			// nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- Ausgabe ist escaped (esc_attr/esc_html/int)
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $cur, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/* ------------------------------------------------------------------ Verwendet in */

	/**
	 * Wo wird der Anhang verwendet? Beitragsbild/Felder, Inhalte (ID oder Dateiname), Theme-Einstellungen, Website-Icon.
	 *
	 * @return array{items: array<int,array{title:string,type:string,how:string,edit:string,view:string}>, total:int}
	 */
	public static function usage( $id, $limit = 8 ) {
		global $wpdb;
		$id    = (int) $id;
		$found = array();
		$how   = array();
		$types = "'revision','attachment','nav_menu_item'";
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_key FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_value = %s AND p.post_type NOT IN ({$types}) AND p.post_status NOT IN ('trash','auto-draft') AND ( m.meta_key IN ('" . implode( "','", array_map( 'esc_sql', self::ID_META_KEYS ) ) . "') OR m.meta_key REGEXP %s )", (string) $id, self::ID_META_PATTERN ) ) as $r ) { // phpcs:ignore
			$found[ (int) $r->post_id ] = true;
			$how[ (int) $r->post_id ][] = '_thumbnail_id' === $r->meta_key ? __( 'Beitragsbild', 'royals-media-folders' ) : __( 'Feld', 'royals-media-folders' );
		}
		// WooCommerce-Produktgalerie: IDs als Liste „12,34,56“ in einem Feld – exakter Vergleich oben findet sie nicht.
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_product_image_gallery' AND FIND_IN_SET( %s, REPLACE( m.meta_value, ' ', '' ) ) AND p.post_type NOT IN ({$types}) AND p.post_status NOT IN ('trash','auto-draft')", (string) $id ) ) as $pid ) { // phpcs:ignore
			$found[ (int) $pid ] = true;
			$how[ (int) $pid ][] = __( 'Produktgalerie', 'royals-media-folders' );
		}
		$rel     = (string) get_post_meta( $id, '_wp_attached_file', true );
		$stem    = preg_replace( '/(-scaled)?\.[a-z0-9]+$/i', '', basename( $rel ) );
		$pattern = '(wp-image-|"(id|mediaId|imgId|logoId|imageId)":)' . $id . '([^0-9]|$)';
		if ( '' !== $stem ) {
			$pattern .= '|/' . preg_replace( '/([.\\\\+*?\[^\]$(){}=!<>|:#-])/', '\\\\$1', $stem ) . '(-scaled)?(-[0-9]+x[0-9]+)?\\.(webp|jpe?g|png|gif|svg|pdf)';
		}
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ({$types}) AND post_status NOT IN ('trash','auto-draft','inherit') AND post_content REGEXP %s ORDER BY post_date DESC LIMIT 100", $pattern ) ) as $pid ) { // phpcs:ignore
			$found[ (int) $pid ] = true;
			$how[ (int) $pid ][] = __( 'im Inhalt', 'royals-media-folders' );
		}
		$items = array();
		foreach ( (array) get_theme_mods() as $key => $val ) {
			if ( is_scalar( $val ) && (string) $val === (string) $id ) {
				$items[] = array( 'title' => __( 'Theme-Einstellung', 'royals-media-folders' ) . ' „' . $key . '“', 'type' => '', 'how' => '', 'edit' => admin_url( 'customize.php' ), 'view' => '' );
			}
		}
		if ( (int) get_option( 'site_icon' ) === $id ) {
			$items[] = array( 'title' => __( 'Website-Icon', 'royals-media-folders' ), 'type' => '', 'how' => '', 'edit' => admin_url( 'customize.php' ), 'view' => '' );
		}
		$total = count( $found ) + count( $items );
		foreach ( array_slice( array_keys( $found ), 0, $limit ) as $pid ) {
			$pto     = get_post_type_object( get_post_type( $pid ) );
			$items[] = array(
				'title' => html_entity_decode( get_the_title( $pid ) ?: '#' . $pid, ENT_QUOTES, 'UTF-8' ),
				'type'  => $pto ? $pto->labels->singular_name : '',
				'how'   => implode( ', ', array_unique( $how[ $pid ] ) ),
				'edit'  => current_user_can( 'edit_post', $pid ) ? (string) get_edit_post_link( $pid, 'raw' ) : '',
				'view'  => 'publish' === get_post_status( $pid ) ? (string) get_permalink( $pid ) : '',
			);
		}
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	public static function usage_html( $id ) {
		$u = self::usage( $id );
		if ( ! $u['items'] ) {
			return '<span class="rmf-usage__none">' . esc_html__( 'Keine Verwendung gefunden (Beiträge, Seiten, Beitragsbilder, Theme-Einstellungen).', 'royals-media-folders' ) . '</span>';
		}
		$html = '<ul class="rmf-usage__list">';
		foreach ( $u['items'] as $it ) {
			$label = esc_html( $it['title'] );
			$link  = $it['edit'] ? $it['edit'] : $it['view'];
			$html .= '<li>' . ( $link ? '<a href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . $label . '</a>' : $label );
			$meta  = trim( $it['type'] . ( $it['how'] ? ' · ' . $it['how'] : '' ), ' ·' );
			$html .= $meta ? ' <span class="rmf-usage__meta">' . esc_html( $meta ) . '</span>' : '';
			$html .= '</li>';
		}
		$html .= '</ul>';
		if ( $u['total'] > count( $u['items'] ) ) {
			/* translators: %d: weitere Fundstellen */
			$html .= '<span class="rmf-usage__more">' . esc_html( sprintf( __( 'und %d weitere', 'royals-media-folders' ), $u['total'] - count( $u['items'] ) ) ) . '</span>';
		}
		return $html;
	}

	/** Feld "Verwendet in": auf der Bearbeiten-Seite direkt, im Medien-Dialog per REST nachgeladen (sonst je Datei Abfragen). */
	public static function usage_field( $fields, $post ) {
		if ( ! $post instanceof WP_Post || ! RMF_Folders::can_use() ) {
			return $fields;
		}
		$html = wp_doing_ajax()
			? '<div class="rmf-usage" data-id="' . (int) $post->ID . '"><span class="rmf-usage__loading">' . esc_html__( 'wird gesucht …', 'royals-media-folders' ) . '</span></div>'
			: '<div class="rmf-usage" data-done="1">' . self::usage_html( $post->ID ) . '</div>';
		$fields['rmf_usage'] = array(
			'label'         => __( 'Verwendet in', 'royals-media-folders' ),
			'input'         => 'html',
			'html'          => $html,
			'show_in_edit'  => true,
			'show_in_modal' => true,
		);
		return $fields;
	}
}
