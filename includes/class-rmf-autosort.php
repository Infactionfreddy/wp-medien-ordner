<?php
/**
 * Automatisches Einsortieren. Betrifft immer nur Dateien OHNE Ordner, manuelle Sortierung bleibt unangetastet.
 *
 * Schemata:
 *  date  Jahr / Monat                         2024 / 03 März
 *  type  Verwendung / Jahr                    News / 2024, Seiten / 2021, Ohne Beitrag / 2020
 *  post  Verwendung / (Jahr /) Beitragstitel  News / 2024 / Spielbericht ..., Seiten / GFL
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RMF_Autosort {

	const BATCH = 200;

	/** Beitragstypen, bei denen unter dem Typ noch eine Jahres-Ebene eingezogen wird (viele Beitraege). */
	const DATED_TYPES = array( 'post', 'royals_game' );

	public static function schemes() {
		return array(
			'date' => array(
				'label'   => __( 'Nach Upload-Datum', 'royals-media-folders' ),
				'example' => __( '2024 › 03 März', 'royals-media-folders' ),
			),
			'type' => array(
				'label'   => __( 'Nach Verwendung', 'royals-media-folders' ),
				'example' => __( 'News › 2024 · Seiten › 2021 · Ohne Beitrag › 2020', 'royals-media-folders' ),
			),
			'post' => array(
				'label'   => __( 'Nach Beitrag', 'royals-media-folders' ),
				'example' => __( 'News › 2024 › Spielbericht … · Seiten › GFL · Teams › Herren', 'royals-media-folders' ),
			),
		);
	}

	public static function valid_scheme( $scheme ) {
		return is_string( $scheme ) && isset( self::schemes()[ $scheme ] );
	}

	/* ------------------------------------------------------------------ Daten */

	/**
	 * Dateien ohne Ordner mit den Angaben zum Elternbeitrag.
	 *
	 * @param int $after Cursor (nur IDs groesser als dieser Wert).
	 * @param int $limit 0 = alle.
	 * @param int $only  nur diese eine Datei.
	 */
	private static function rows( $after = 0, $limit = 0, $only = 0 ) {
		global $wpdb;
		$where = $wpdb->prepare( 'a.ID > %d', (int) $after );
		if ( $only ) {
			$where = $wpdb->prepare( 'a.ID = %d', (int) $only );
		}
		$sql = $wpdb->prepare(
			"SELECT a.ID, a.post_date, a.post_parent, p.post_type AS ptype, p.post_title AS ptitle, p.post_date AS pdate, p.post_status AS pstatus
			FROM {$wpdb->posts} a
			LEFT JOIN {$wpdb->posts} p ON p.ID = a.post_parent
			WHERE a.post_type = 'attachment' AND a.post_status IN ('inherit','private') AND {$where}
			AND NOT EXISTS (
				SELECT 1 FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s
				WHERE tr.object_id = a.ID )
			ORDER BY a.ID ASC",
			RMF_Folders::TAX
		);
		if ( $limit > 0 ) {
			$sql .= $wpdb->prepare( ' LIMIT %d', (int) $limit );
		}
		return (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- oben vorbereitet.
	}

	/** Anzahl Dateien ohne Ordner mit ID > $after. */
	public static function count_after( $after = 0 ) {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} a
				WHERE a.post_type = 'attachment' AND a.post_status IN ('inherit','private') AND a.ID > %d
				AND NOT EXISTS (
					SELECT 1 FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s
					WHERE tr.object_id = a.ID )",
				(int) $after,
				RMF_Folders::TAX
			)
		);
	}

	private static function month_name( $m ) {
		global $wp_locale;
		if ( $wp_locale ) {
			return $wp_locale->get_month( $m );
		}
		return gmdate( 'F', mktime( 0, 0, 0, $m, 1 ) );
	}

	public static function type_label( $type ) {
		$map = array(
			'post' => __( 'News', 'royals-media-folders' ),
			'page' => __( 'Seiten', 'royals-media-folders' ),
		);
		if ( isset( $map[ $type ] ) ) {
			$label = $map[ $type ];
		} else {
			$obj   = get_post_type_object( $type );
			$label = ( $obj && ! empty( $obj->labels->name ) ) ? $obj->labels->name : ucfirst( str_replace( array( '_', '-' ), ' ', $type ) );
		}
		return (string) apply_filters( 'royals_media_folders_type_label', $label, $type );
	}

	/** Zielpfad (Liste von Ordnernamen) fuer eine Datei. */
	public static function path_for( $row, $scheme ) {
		$year  = substr( (string) $row->post_date, 0, 4 );
		$month = (int) substr( (string) $row->post_date, 5, 2 );
		if ( 'date' === $scheme ) {
			return array( $year, sprintf( '%02d %s', $month, self::month_name( $month ) ) );
		}
		$valid = ! empty( $row->ptype )
			&& ! in_array( $row->ptype, array( 'attachment', 'revision', 'nav_menu_item' ), true )
			&& ! in_array( $row->pstatus, array( 'trash', 'auto-draft' ), true );
		if ( ! $valid ) {
			return array( __( 'Ohne Beitrag', 'royals-media-folders' ), $year );
		}
		$label = self::type_label( $row->ptype );
		if ( 'type' === $scheme ) {
			return array( $label, $year );
		}
		$title = trim( wp_strip_all_tags( html_entity_decode( (string) $row->ptitle, ENT_QUOTES, 'UTF-8' ) ) );
		if ( '' === $title ) {
			/* translators: %d: Beitrags-ID */
			$title = sprintf( __( 'Ohne Titel (#%d)', 'royals-media-folders' ), (int) $row->post_parent );
		}
		if ( in_array( $row->ptype, self::DATED_TYPES, true ) ) {
			return array( $label, substr( (string) $row->pdate, 0, 4 ), $title );
		}
		return array( $label, $title );
	}

	/* ------------------------------------------------------------------ Vorschau + Lauf */

	/**
	 * Trockenlauf: was wuerde passieren?
	 *
	 * @return array{files:int,folders_total:int,folders_new:int,top:array,groups:array}
	 */
	public static function plan( $scheme ) {
		$rows   = self::rows();
		$paths  = array();
		$groups = array();
		foreach ( $rows as $r ) {
			$path = array_map( array( 'RMF_Folders', 'clean_name' ), self::path_for( $r, $scheme ) );
			$key  = implode( ' / ', $path );
			if ( ! isset( $paths[ $key ] ) ) {
				$paths[ $key ] = array(
					'parts' => $path,
					'n'     => 0,
				);
			}
			$paths[ $key ]['n']++;
			$groups[ $path[0] ] = ( isset( $groups[ $path[0] ] ) ? $groups[ $path[0] ] : 0 ) + 1;
		}

		// Welche Ordner muessten neu angelegt werden?
		$new = array();
		foreach ( $paths as $p ) {
			$parent = 0;
			$prefix = '';
			foreach ( $p['parts'] as $name ) {
				$prefix .= '/' . $name;
				$id      = $parent >= 0 ? RMF_Folders::find_child( $name, $parent ) : 0;
				if ( ! $id ) {
					$new[ strtolower( $prefix ) ] = true;
					$parent                       = -1;
				} else {
					$parent = $id;
				}
			}
		}

		uasort(
			$paths,
			static function ( $a, $b ) {
				return $b['n'] <=> $a['n'];
			}
		);
		arsort( $groups );
		$top = array();
		foreach ( array_slice( $paths, 0, 12, true ) as $key => $p ) {
			$top[] = array(
				'path' => $key,
				'n'    => $p['n'],
			);
		}
		$grp = array();
		foreach ( $groups as $name => $n ) {
			$grp[] = array(
				'name' => (string) $name,
				'n'    => $n,
			);
		}
		return array(
			'files'         => count( $rows ),
			'folders_total' => count( $paths ),
			'folders_new'   => count( $new ),
			'top'           => $top,
			'groups'        => $grp,
		);
	}

	/**
	 * Ein Stapel: bis zu $limit Dateien ohne Ordner (ID > $cursor) einsortieren.
	 *
	 * @return array{moved:int,errors:int,cursor:int,done:bool,remaining:int}
	 */
	public static function run( $scheme, $cursor = 0, $limit = self::BATCH ) {
		$rows   = self::rows( (int) $cursor, max( 1, (int) $limit ) );
		$moved  = 0;
		$errors = 0;
		wp_defer_term_counting( true );
		foreach ( $rows as $r ) {
			$cursor = (int) $r->ID;
			$folder = RMF_Folders::ensure_path( self::path_for( $r, $scheme ) );
			if ( is_wp_error( $folder ) || ! $folder ) {
				$errors++;
				continue;
			}
			$res = wp_set_object_terms( (int) $r->ID, array( (int) $folder ), RMF_Folders::TAX, false );
			if ( is_wp_error( $res ) ) {
				$errors++;
			} else {
				$moved++;
			}
		}
		wp_defer_term_counting( false );
		RMF_Folders::flush();
		$done = count( $rows ) < max( 1, (int) $limit );
		return array(
			'moved'     => $moved,
			'errors'    => $errors,
			'cursor'    => (int) $cursor,
			'done'      => $done,
			'remaining' => $done ? 0 : self::count_after( (int) $cursor ),
		);
	}

	/* ------------------------------------------------------------------ Neue Uploads */

	/**
	 * Neue Datei: in den aktiven Ordner aus dem Uploader legen, sonst optional nach Regel einsortieren.
	 * Der Ordner aus dem Request wird nur mit gueltiger "media-form"-Nonce akzeptiert.
	 */
	public static function on_upload( $post_id ) {
		if ( RMF_Folders::folder_of( $post_id ) ) {
			return;
		}
		$folder = 0;
		if ( isset( $_REQUEST['rmf_folder'], $_REQUEST['_wpnonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ), 'media-form' )
			&& RMF_Folders::can_use() ) {
			$folder = absint( $_REQUEST['rmf_folder'] );
		}
		if ( $folder && RMF_Folders::exists( $folder ) ) {
			wp_set_object_terms( (int) $post_id, array( $folder ), RMF_Folders::TAX, false );
			return;
		}
		$scheme = RMF_Folders::settings()['upload_scheme'];
		if ( ! self::valid_scheme( $scheme ) ) {
			return;
		}
		$rows = self::rows( 0, 1, (int) $post_id );
		if ( ! $rows ) {
			return;
		}
		$target = RMF_Folders::ensure_path( self::path_for( $rows[0], $scheme ) );
		if ( ! is_wp_error( $target ) && $target ) {
			wp_set_object_terms( (int) $post_id, array( (int) $target ), RMF_Folders::TAX, false );
		}
	}
}
