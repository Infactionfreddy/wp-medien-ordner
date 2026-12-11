<?php
/**
 * Datenmodell: Ordner sind Begriffe einer versteckten, hierarchischen Taxonomie an "attachment".
 * Jede Datei liegt in hoechstens einem Ordner. Dateien auf der Platte bleiben unangetastet.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RMF_Folders {

	const TAX         = 'royals_media_folder';
	const META_ORDER  = 'rmf_order';
	const NAME_MAX    = 100;
	const OPTION      = 'royals_media_folders';
	const PREVIEW_MAX = 60;

	/** @var array|null Request-Cache aller Ordner. */
	private static $all;

	/** @var array|null Index "parent|name" => id fuer schnelle Namenssuche. */
	private static $index;

	/** @var bool Nur das Plugin selbst darf Ordner-Begriffe anlegen (siehe guard_insert). */
	private static $inserting = false;

	/** upload_scheme: "" | date | type | post, delete_data: Ordner beim Deinstallieren entfernen. */
	public static function settings() {
		$defaults = array(
			'upload_scheme' => '',
			'delete_data'   => 0,
		);
		return wp_parse_args( (array) get_option( self::OPTION, array() ), $defaults );
	}

	/* ------------------------------------------------------------------ Registrierung + Rechte */

	public static function manage_cap() {
		return (string) apply_filters( 'royals_media_folders_manage_cap', 'edit_others_posts' );
	}

	public static function register() {
		$manage = self::manage_cap();
		register_taxonomy(
			self::TAX,
			'attachment',
			array(
				'labels'                => array(
					'name'          => __( 'Medien-Ordner', 'wp-medien-ordner' ),
					'singular_name' => __( 'Medien-Ordner', 'wp-medien-ordner' ),
				),
				'public'                => false,
				'publicly_queryable'    => false,
				'show_ui'               => false,
				'show_in_menu'          => false,
				'show_in_nav_menus'     => false,
				'show_tagcloud'         => false,
				'show_in_quick_edit'    => false,
				'show_admin_column'     => false,
				'show_in_rest'          => false,
				'hierarchical'          => true,
				'query_var'             => false,
				'rewrite'               => false,
				'update_count_callback' => '_update_generic_term_count',
				'capabilities'          => array(
					'manage_terms' => $manage,
					'edit_terms'   => $manage,
					'delete_terms' => $manage,
					'assign_terms' => 'upload_files',
				),
			)
		);
	}

	/**
	 * Ordner-Begriffe entstehen nur ueber create(). Core legt bei "Anhang speichern" fuer jede
	 * Anhang-Taxonomie fehlende Begriffe per Namen an; das wird hier unterbunden.
	 */
	public static function guard_insert( $term, $taxonomy ) {
		if ( self::TAX === $taxonomy && ! self::$inserting ) {
			return new WP_Error( 'rmf_forbidden', __( 'Medien-Ordner werden nur über die Mediathek angelegt.', 'wp-medien-ordner' ) );
		}
		return $term;
	}

	/** Ordner sehen, filtern und eigene Dateien einsortieren. */
	public static function can_use() {
		return current_user_can( 'upload_files' );
	}

	/** Recht zum Bearbeiten eines Anhangs, zentral für Zuweisung und Details. */
	public static function can_edit_attachment( $attachment_id ) {
		return current_user_can( 'edit_post', (int) $attachment_id );
	}

	/** Ordner anlegen, umbenennen, verschieben, loeschen. Standard: Redakteure und Admins. */
	public static function can_manage() {
		return current_user_can( self::manage_cap() );
	}

	/** Recht für Einstellungen, automatisches Sortieren, Zuruecksetzen (Standard: Administratoren; ab 1.0.1 filterbar). */
	public static function settings_cap() {
		return (string) apply_filters( 'royals_media_folders_settings_cap', 'manage_options' );
	}

	/** Einstellungen, automatisches Sortieren, Zuruecksetzen. */
	public static function can_settings() {
		return current_user_can( self::settings_cap() );
	}

	/* ------------------------------------------------------------------ Lesen */

	/**
	 * Alle Ordner als flache Liste.
	 *
	 * @return array<int,array{id:int,tt:int,name:string,parent:int,count:int,order:int}>
	 */
	public static function all( $fresh = false ) {
		if ( null !== self::$all && ! $fresh ) {
			return self::$all;
		}
		$terms = get_terms(
			array(
				'taxonomy'               => self::TAX,
				'hide_empty'             => false,
				'orderby'                => 'name',
				'update_term_meta_cache' => true,
			)
		);
		self::$all   = array();
		self::$index = array();
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $t ) {
				self::remember( $t );
			}
		}
		return self::$all;
	}

	private static function remember( WP_Term $t ) {
		$f = array(
			'id'     => (int) $t->term_id,
			'tt'     => (int) $t->term_taxonomy_id,
			'name'   => html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ),
			'parent' => (int) $t->parent,
			'count'  => (int) $t->count,
			'order'  => (int) get_term_meta( $t->term_id, self::META_ORDER, true ),
		);
		self::$all[ $f['id'] ] = $f;
		$key                   = $f['parent'] . '|' . self::lower( $f['name'] );
		if ( ! isset( self::$index[ $key ] ) ) {
			self::$index[ $key ] = $f['id'];
		}
	}

	public static function flush() {
		self::$all   = null;
		self::$index = null;
	}

	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ (int) $id ] ) ? $all[ (int) $id ] : null;
	}

	public static function exists( $id ) {
		return (int) $id > 0 && null !== self::get( $id );
	}

	/** @return array<int,int[]> parent => child ids */
	public static function children_map() {
		$map = array();
		foreach ( self::all() as $f ) {
			$map[ $f['parent'] ][] = $f['id'];
		}
		return $map;
	}

	/** Alle Unterordner (rekursiv), ohne den Ordner selbst. */
	public static function descendants( $id, $map = null ) {
		$map   = null === $map ? self::children_map() : $map;
		$out   = array();
		$stack = isset( $map[ (int) $id ] ) ? $map[ (int) $id ] : array();
		while ( $stack ) {
			$cur   = array_pop( $stack );
			$out[] = $cur;
			if ( isset( $map[ $cur ] ) ) {
				$stack = array_merge( $stack, $map[ $cur ] );
			}
		}
		return $out;
	}

	/** Lesbarer Pfad "News / 2024 / Spielbericht". */
	public static function path( $id, $sep = ' / ' ) {
		$parts = array();
		$guard = 0;
		$f     = self::get( $id );
		while ( $f && $guard++ < 50 ) {
			array_unshift( $parts, $f['name'] );
			$f = $f['parent'] ? self::get( $f['parent'] ) : null;
		}
		return implode( $sep, $parts );
	}

	/** Ordner-ID einer Datei (0 = ohne Ordner). */
	public static function folder_of( $attachment_id ) {
		$terms = get_the_terms( (int) $attachment_id, self::TAX );
		return ( $terms && ! is_wp_error( $terms ) ) ? (int) $terms[0]->term_id : 0;
	}

	/**
	 * Kennzahlen fuer die intelligenten Ansichten.
	 *
	 * @return array{all:int,none:int,unattached:int,years:array<int,array{y:int,n:int}>}
	 */
	public static function counts() {
		global $wpdb;
		// Zusammengefuehrte Kopien (Royals WebP-Konverter › Duplikate) sind in der Mediathek ausgeblendet und zaehlen nicht.
		$status = "p.post_type = 'attachment' AND p.post_status IN ('inherit','private') AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} am WHERE am.post_id = p.ID AND am.meta_key = '_royals_alias_of' )";
		$all    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE {$status}" );
		$none   = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p WHERE {$status} AND NOT EXISTS (
					SELECT 1 FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s
					WHERE tr.object_id = p.ID )",
				self::TAX
			)
		);
		$unatt = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE {$status} AND p.post_parent = 0" );
		$years = $wpdb->get_results( "SELECT YEAR(p.post_date) AS y, COUNT(*) AS n FROM {$wpdb->posts} p WHERE {$status} GROUP BY y ORDER BY y DESC", ARRAY_A );
		return array(
			'all'        => $all,
			'none'       => $none,
			'unattached' => $unatt,
			'years'      => array_map(
				static function ( $r ) {
					return array(
						'y' => (int) $r['y'],
						'n' => (int) $r['n'],
					);
				},
				(array) $years
			),
		);
	}

	/**
	 * Bis zu vier Vorschaubilder je Unterordner (inkl. tieferer Ebenen), neueste zuerst.
	 * Hoechstens PREVIEW_MAX Ordner je Aufruf, Ergebnis im Objekt-Cache bis sich Ordner oder Medien aendern.
	 *
	 * @param int   $parent Elternordner (0 = oberste Ebene).
	 * @param int[] $only   nur diese Unterordner (leer = die ersten PREVIEW_MAX).
	 * @return array<int,array<int,array{id:int,url:string}>>
	 */
	public static function previews( $parent, array $only = array() ) {
		global $wpdb;
		$all = self::all();
		$map = self::children_map();
		$ids = isset( $map[ (int) $parent ] ) ? $map[ (int) $parent ] : array();
		if ( $only ) {
			$ids = array_values( array_intersect( $ids, array_map( 'intval', $only ) ) );
		}
		$ids = array_slice( $ids, 0, self::PREVIEW_MAX );
		if ( ! $ids ) {
			return array();
		}
		sort( $ids );
		// nosemgrep: php.lang.security.weak-crypto.weak-crypto -- md5 nur als Cache-Schlüssel/Datei-Fingerabdruck, nicht für Sicherheit
		$key    = 'previews:' . md5( implode( ',', $ids ) ) . ':' . wp_cache_get_last_changed( 'terms' ) . ':' . wp_cache_get_last_changed( 'posts' );
		$cached = wp_cache_get( $key, 'royals_media_folders' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$out = array();
		$hit = array();
		foreach ( $ids as $fid ) {
			$tts = array( $all[ $fid ]['tt'] );
			foreach ( self::descendants( $fid, $map ) as $d ) {
				$tts[] = $all[ $d ]['tt'];
			}
			$in   = implode( ',', array_map( 'intval', $tts ) );
			$rows = $wpdb->get_col(
				"SELECT DISTINCT p.ID, p.post_date FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
				WHERE tr.term_taxonomy_id IN ({$in}) AND p.post_type = 'attachment'
				AND p.post_status IN ('inherit','private') AND p.post_mime_type LIKE 'image/%'
				ORDER BY p.post_date DESC LIMIT 4"
			);
			$out[ $fid ] = array_map( 'intval', $rows );
			$hit         = array_merge( $hit, $out[ $fid ] );
		}
		if ( $hit ) {
			_prime_post_caches( array_unique( $hit ), false, true );
		}
		foreach ( $out as $fid => $list ) {
			$imgs = array();
			foreach ( $list as $aid ) {
				$url = wp_get_attachment_image_url( $aid, 'thumbnail' );
				if ( $url ) {
					$imgs[] = array(
						'id'  => $aid,
						'url' => $url,
					);
				}
			}
			$out[ $fid ] = $imgs;
		}
		wp_cache_set( $key, $out, 'royals_media_folders', HOUR_IN_SECONDS );
		return $out;
	}

	/* ------------------------------------------------------------------ Ansichten (Query) */

	/** Erlaubt: "", "all", Ordner-ID, "none", "unattached", "y2024". */
	public static function sanitize_view( $view ) {
		$view = is_scalar( $view ) ? strtolower( trim( (string) $view ) ) : '';
		if ( in_array( $view, array( 'all', 'none', 'unattached' ), true ) || preg_match( '/^y\d{4}$/', $view ) ) {
			return $view;
		}
		if ( ctype_digit( $view ) && (int) $view > 0 ) {
			return (string) (int) $view;
		}
		return '';
	}

	/** Ansicht in WP_Query-Argumente uebersetzen. Ordner zeigen nur ihre direkten Dateien. */
	public static function apply_view( array $q, $view ) {
		$view = self::sanitize_view( $view );
		if ( '' === $view || 'all' === $view ) {
			return $q;
		}
		$tax = ( isset( $q['tax_query'] ) && is_array( $q['tax_query'] ) ) ? $q['tax_query'] : array();
		if ( ctype_digit( $view ) ) {
			$tax[] = array(
				'taxonomy'         => self::TAX,
				'field'            => 'term_id',
				'terms'            => array( (int) $view ),
				'include_children' => false,
			);
		} elseif ( 'none' === $view ) {
			$tax[] = array(
				'taxonomy' => self::TAX,
				'operator' => 'NOT EXISTS',
			);
		} elseif ( 'unattached' === $view ) {
			$q['post_parent'] = 0;
		} elseif ( preg_match( '/^y(\d{4})$/', $view, $m ) ) {
			$date            = ( isset( $q['date_query'] ) && is_array( $q['date_query'] ) ) ? $q['date_query'] : array();
			$date[]          = array( 'year' => (int) $m[1] );
			$q['date_query'] = $date;
		}
		if ( $tax ) {
			$q['tax_query'] = $tax;
		}
		return $q;
	}

	/* ------------------------------------------------------------------ Schreiben */

	public static function clean_name( $name ) {
		$name = sanitize_text_field( (string) $name );
		$name = trim( preg_replace( '/\s+/u', ' ', $name ) );
		$name = trim( str_replace( '/', '-', $name ) );
		if ( function_exists( 'mb_substr' ) ) {
			$name = mb_substr( $name, 0, self::NAME_MAX );
		} else {
			$name = substr( $name, 0, self::NAME_MAX );
		}
		return $name;
	}

	private static function lower( $s ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
	}

	/** Gibt es unter $parent schon einen gleichnamigen Ordner? Liefert dessen ID oder 0. */
	public static function find_child( $name, $parent, $exclude = 0 ) {
		self::all();
		$needle = self::lower( $name );
		if ( ! $exclude ) {
			$key = (int) $parent . '|' . $needle;
			return isset( self::$index[ $key ] ) ? (int) self::$index[ $key ] : 0;
		}
		foreach ( self::$all as $f ) {
			if ( $f['parent'] === (int) $parent && $f['id'] !== (int) $exclude && self::lower( $f['name'] ) === $needle ) {
				return $f['id'];
			}
		}
		return 0;
	}

	private static function next_order( $parent ) {
		$max = 0;
		foreach ( self::all() as $f ) {
			if ( $f['parent'] === (int) $parent ) {
				$max = max( $max, $f['order'] );
			}
		}
		return $max + 1;
	}

	private static function error( $code, $message, $status = 400 ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	/** @return int|WP_Error neue Ordner-ID */
	public static function create( $name, $parent = 0 ) {
		$name   = self::clean_name( $name );
		$parent = (int) $parent;
		if ( '' === $name ) {
			return self::error( 'rmf_empty', __( 'Bitte einen Ordnernamen angeben.', 'wp-medien-ordner' ) );
		}
		if ( $parent && ! self::exists( $parent ) ) {
			return self::error( 'rmf_parent', __( 'Der übergeordnete Ordner existiert nicht mehr.', 'wp-medien-ordner' ), 404 );
		}
		if ( self::find_child( $name, $parent ) ) {
			return self::error( 'rmf_exists', __( 'Ein Ordner mit diesem Namen existiert hier bereits.', 'wp-medien-ordner' ), 409 );
		}
		$order           = self::next_order( $parent );
		self::$inserting = true;
		$r               = wp_insert_term( $name, self::TAX, array( 'parent' => $parent ) );
		self::$inserting = false;
		if ( is_wp_error( $r ) ) {
			return self::error( 'rmf_insert', $r->get_error_message() );
		}
		update_term_meta( (int) $r['term_id'], self::META_ORDER, $order );
		// Cache fortschreiben statt neu laden (wichtig beim automatischen Sortieren mit Hunderten neuer Ordner).
		$term = get_term( (int) $r['term_id'], self::TAX );
		if ( null !== self::$all && $term instanceof WP_Term ) {
			self::remember( $term );
		} else {
			self::flush();
		}
		return (int) $r['term_id'];
	}

	/** Pfad aus Namen sicherstellen ("News", "2024", ...), legt fehlende Ordner an. @return int|WP_Error */
	public static function ensure_path( array $names ) {
		$parent = 0;
		foreach ( $names as $name ) {
			$name = self::clean_name( $name );
			if ( '' === $name ) {
				continue;
			}
			$id = self::find_child( $name, $parent );
			if ( ! $id ) {
				$id = self::create( $name, $parent );
				if ( is_wp_error( $id ) ) {
					return $id;
				}
			}
			$parent = $id;
		}
		return $parent;
	}

	/** @return true|WP_Error */
	public static function rename( $id, $name ) {
		$f    = self::get( $id );
		$name = self::clean_name( $name );
		if ( ! $f ) {
			return self::error( 'rmf_missing', __( 'Ordner nicht gefunden.', 'wp-medien-ordner' ), 404 );
		}
		if ( '' === $name ) {
			return self::error( 'rmf_empty', __( 'Bitte einen Ordnernamen angeben.', 'wp-medien-ordner' ) );
		}
		if ( self::find_child( $name, $f['parent'], $f['id'] ) ) {
			return self::error( 'rmf_exists', __( 'Ein Ordner mit diesem Namen existiert hier bereits.', 'wp-medien-ordner' ), 409 );
		}
		$r = wp_update_term( $f['id'], self::TAX, array( 'name' => $name ) );
		self::flush();
		return is_wp_error( $r ) ? self::error( 'rmf_update', $r->get_error_message() ) : true;
	}

	/**
	 * Ordner in neuen Elternordner verschieben, optional an Position $index (Reihenfolge unter den Geschwistern).
	 *
	 * @return true|WP_Error
	 */
	public static function move( $id, $parent, $index = null ) {
		$f      = self::get( $id );
		$parent = (int) $parent;
		if ( ! $f ) {
			return self::error( 'rmf_missing', __( 'Ordner nicht gefunden.', 'wp-medien-ordner' ), 404 );
		}
		if ( $parent && ! self::exists( $parent ) ) {
			return self::error( 'rmf_parent', __( 'Der Zielordner existiert nicht mehr.', 'wp-medien-ordner' ), 404 );
		}
		if ( $parent === $f['id'] || in_array( $parent, self::descendants( $f['id'] ), true ) ) {
			return self::error( 'rmf_loop', __( 'Ein Ordner kann nicht in sich selbst oder einen seiner Unterordner verschoben werden.', 'wp-medien-ordner' ) );
		}
		if ( $parent !== $f['parent'] ) {
			if ( self::find_child( $f['name'], $parent, $f['id'] ) ) {
				return self::error( 'rmf_exists', __( 'Im Zielordner gibt es bereits einen Ordner mit diesem Namen.', 'wp-medien-ordner' ), 409 );
			}
			$r = wp_update_term( $f['id'], self::TAX, array( 'parent' => $parent ) );
			self::flush();
			if ( is_wp_error( $r ) ) {
				return self::error( 'rmf_update', $r->get_error_message() );
			}
		}
		if ( null !== $index ) {
			$siblings = array();
			foreach ( self::sorted_children( $parent ) as $sid ) {
				if ( $sid !== $f['id'] ) {
					$siblings[] = $sid;
				}
			}
			$index = max( 0, min( (int) $index, count( $siblings ) ) );
			array_splice( $siblings, $index, 0, array( $f['id'] ) );
			self::reorder( $siblings );
		} elseif ( $parent !== $f['parent'] ) {
			update_term_meta( $f['id'], self::META_ORDER, self::next_order( $parent ) );
			self::flush();
		}
		return true;
	}

	/** Kinder eines Ordners in manueller Reihenfolge (order, dann natuerlich nach Name). */
	public static function sorted_children( $parent ) {
		$list = array();
		foreach ( self::all() as $f ) {
			if ( $f['parent'] === (int) $parent ) {
				$list[] = $f;
			}
		}
		usort(
			$list,
			static function ( $a, $b ) {
				if ( $a['order'] !== $b['order'] ) {
					return $a['order'] <=> $b['order'];
				}
				return strnatcasecmp( $a['name'], $b['name'] );
			}
		);
		return wp_list_pluck( $list, 'id' );
	}

	/** Reihenfolge speichern (IDs muessen Geschwister sein). */
	public static function reorder( array $ids ) {
		$i = 0;
		foreach ( array_map( 'intval', $ids ) as $id ) {
			if ( self::exists( $id ) ) {
				update_term_meta( $id, self::META_ORDER, ++$i );
			}
		}
		self::flush();
		return true;
	}

	/**
	 * Alle Dateien eines Ordners in einem Schritt umhaengen (oder mit $to_tt = 0 aus dem Ordner nehmen).
	 * Ein SQL-Update statt einer Schleife je Datei, damit auch grosse Ordner nicht in einen Timeout laufen.
	 *
	 * @return int Anzahl betroffener Dateien
	 */
	private static function move_relationships( $from_tt, $to_tt ) {
		global $wpdb;
		$objects = array_map(
			'intval',
			$wpdb->get_col( $wpdb->prepare( "SELECT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d", (int) $from_tt ) )
		);
		if ( ! $objects ) {
			return 0;
		}
		if ( $to_tt ) {
			$wpdb->query( $wpdb->prepare( "UPDATE IGNORE {$wpdb->term_relationships} SET term_taxonomy_id = %d WHERE term_taxonomy_id = %d", (int) $to_tt, (int) $from_tt ) );
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d", (int) $from_tt ) );
		clean_object_term_cache( $objects, 'attachment' );
		wp_update_term_count_now( array_filter( array( (int) $from_tt, (int) $to_tt ) ), self::TAX );
		return count( $objects );
	}

	/** Ordner $src in $dst einfuegen: Dateien umhaengen, gleichnamige Unterordner rekursiv zusammenfuehren, $src loeschen. */
	private static function merge( $src, $dst ) {
		foreach ( self::sorted_children( $src ) as $child ) {
			self::lift( $child, $dst, $src );
		}
		$s = self::get( $src );
		$d = self::get( $dst );
		if ( $s && $d ) {
			self::move_relationships( $s['tt'], $d['tt'] );
		}
		wp_delete_term( (int) $src, self::TAX );
		self::flush();
	}

	/** Ordner $child unter $parent haengen; gibt es dort schon einen gleichnamigen, wird zusammengefuehrt. */
	private static function lift( $child, $parent, $exclude ) {
		$c = self::get( $child );
		if ( ! $c ) {
			return;
		}
		$clash = 0;
		foreach ( self::all() as $f ) {
			if ( $f['parent'] === (int) $parent && $f['id'] !== (int) $exclude && $f['id'] !== $c['id'] && self::lower( $f['name'] ) === self::lower( $c['name'] ) ) {
				$clash = $f['id'];
				break;
			}
		}
		if ( $clash ) {
			self::merge( $c['id'], $clash );
			return;
		}
		$order = self::next_order( $parent );
		wp_update_term( $c['id'], self::TAX, array( 'parent' => (int) $parent ) );
		update_term_meta( $c['id'], self::META_ORDER, $order );
		self::flush();
	}

	/**
	 * Ordner loeschen. Dateien und Unterordner wandern eine Ebene nach oben, gleichnamige Ordner
	 * werden dabei zusammengefuehrt. Es geht keine Zuordnung verloren, keine Datei wird geloescht.
	 *
	 * @return array{moved_files:int,moved_folders:int}|WP_Error
	 */
	public static function delete( $id ) {
		$f = self::get( $id );
		if ( ! $f ) {
			return self::error( 'rmf_missing', __( 'Ordner nicht gefunden.', 'wp-medien-ordner' ), 404 );
		}
		$parent   = $f['parent'];
		$children = self::sorted_children( $f['id'] );
		foreach ( $children as $child ) {
			self::lift( $child, $parent, $f['id'] );
		}
		$p     = $parent ? self::get( $parent ) : null;
		$files = self::move_relationships( $f['tt'], $p ? $p['tt'] : 0 );
		$r     = wp_delete_term( $f['id'], self::TAX );
		self::flush();
		if ( is_wp_error( $r ) || ! $r ) {
			return self::error( 'rmf_delete', __( 'Der Ordner konnte nicht gelöscht werden.', 'wp-medien-ordner' ), 500 );
		}
		return array(
			'moved_files'   => $files,
			'moved_folders' => count( $children ),
		);
	}

	/** Alle Ordner entfernen. Dateien bleiben, sie sind danach "ohne Ordner". @return int Anzahl Ordner */
	public static function reset_all() {
		global $wpdb;
		$objects = array_map(
			'intval',
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT tr.object_id FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
					WHERE tt.taxonomy = %s",
					self::TAX
				)
			)
		);
		$wpdb->query(
			$wpdb->prepare(
				"DELETE tr FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				WHERE tt.taxonomy = %s",
				self::TAX
			)
		);
		if ( $objects ) {
			clean_object_term_cache( $objects, 'attachment' );
		}
		$ids = get_terms(
			array(
				'taxonomy'   => self::TAX,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		$n = 0;
		if ( ! is_wp_error( $ids ) ) {
			wp_defer_term_counting( true );
			foreach ( $ids as $id ) {
				if ( wp_delete_term( (int) $id, self::TAX ) ) {
					$n++;
				}
			}
			wp_defer_term_counting( false );
		}
		self::flush();
		return $n;
	}

	/**
	 * Dateien in einen Ordner legen ($folder = 0: aus allen Ordnern nehmen).
	 *
	 * @return array{moved:int,skipped:int}|WP_Error
	 */
	public static function assign( array $ids, $folder, $check_caps = true ) {
		$folder = (int) $folder;
		if ( $folder && ! self::exists( $folder ) ) {
			return self::error( 'rmf_missing', __( 'Zielordner nicht gefunden.', 'wp-medien-ordner' ), 404 );
		}
		$ids     = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		$moved   = 0;
		$skipped = 0;
		if ( $ids ) {
			_prime_post_caches( $ids, false, false );
		}
		wp_defer_term_counting( true );
		foreach ( $ids as $id ) {
			if ( 'attachment' !== get_post_type( $id ) || ( $check_caps && ! self::can_edit_attachment( $id ) ) ) {
				$skipped++;
				continue;
			}
			$r = wp_set_object_terms( $id, $folder ? array( $folder ) : array(), self::TAX, false );
			if ( is_wp_error( $r ) ) {
				$skipped++;
			} else {
				$moved++;
			}
		}
		wp_defer_term_counting( false );
		self::flush();
		return array(
			'moved'   => $moved,
			'skipped' => $skipped,
		);
	}
}
