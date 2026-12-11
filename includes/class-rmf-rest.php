<?php
/**
 * REST-API (royals-media/v1). Jede Route prueft Rechte, Nonce kommt ueber wp-api-fetch (X-WP-Nonce).
 * Schreibende Routen liefern den aktualisierten Baum mit, damit die Oberflaeche mit einem Request auskommt.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RMF_Rest {

	const NS         = 'royals-media/v1';
	const MAX_ASSIGN = 2000;
	const MAX_IMPORT_FOLDERS = 1000;
	const MAX_IMPORT_DEPTH   = 10;

	private static function read_permission( $request, $capability ) {
		if ( ! current_user_can( $capability ) ) {
			return false;
		}
		$nonce = $request instanceof WP_REST_Request ? $request->get_header( 'X-WP-Nonce' ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error( 'rest_cookie_invalid_nonce', __( 'Sicherheitsprüfung fehlgeschlagen.', 'wp-medien-ordner' ), array( 'status' => 403 ) );
		}
		return true;
	}

	public static function use_permission( $request ) {
		return self::read_permission( $request, 'upload_files' );
	}

	public static function settings_read_permission( $request ) {
		return self::read_permission( $request, RMF_Folders::settings_cap() );
	}

	private static function write_permission( $request, $capability ) {
		if ( ! current_user_can( $capability ) ) {
			return false;
		}
		$nonce = $request instanceof WP_REST_Request ? $request->get_header( 'X-WP-Nonce' ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error( 'rest_cookie_invalid_nonce', __( 'Sicherheitsprüfung fehlgeschlagen.', 'wp-medien-ordner' ), array( 'status' => 403 ) );
		}
		return true;
	}

	public static function create_permission( $request ) {
		return self::write_permission( $request, RMF_Folders::manage_cap() );
	}

	public static function update_permission( $request ) {
		return self::write_permission( $request, RMF_Folders::manage_cap() );
	}

	public static function delete_permission( $request ) {
		return self::write_permission( $request, RMF_Folders::manage_cap() );
	}

	public static function assign_permission( $request ) {
		return self::write_permission( $request, 'upload_files' );
	}

	public static function autosort_permission( $request ) {
		return self::write_permission( $request, RMF_Folders::settings_cap() );
	}

	public static function reset_permission( $request ) {
		return self::write_permission( $request, RMF_Folders::settings_cap() );
	}

	public static function import_folders_permission( $request ) {
		return self::write_permission( $request, RMF_Folders::settings_cap() );
	}

	public static function bulk_delete_permission( $request ) {
		return self::write_permission( $request, RMF_Folders::manage_cap() );
	}

	public static function routes() {
		$id_arg   = array(
			'id' => array(
				'type'     => 'integer',
				'required' => true,
				'minimum'  => 1,
			),
		);

		register_rest_route(
			self::NS,
			'/tree',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'tree' ),
				'permission_callback' => array( __CLASS__, 'use_permission' ),
			)
		);

		register_rest_route(
			self::NS,
			'/folders',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create' ),
				'permission_callback' => array( __CLASS__, 'create_permission' ),
				'args'                => array(
					'name'   => array(
						'type'     => 'string',
						'required' => true,
					),
					'parent' => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/folders/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'update' ),
					'permission_callback' => array( __CLASS__, 'update_permission' ),
					'args'                => $id_arg + array(
						'name'   => array( 'type' => 'string' ),
						'parent' => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'index'  => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'delete' ),
					'permission_callback' => array( __CLASS__, 'delete_permission' ),
					'args'                => $id_arg,
				),
			)
		);

		register_rest_route(
			self::NS,
			'/assign',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'assign' ),
				'permission_callback' => array( __CLASS__, 'assign_permission' ),
				'args'                => array(
					'ids'    => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array( 'type' => 'integer' ),
						'maxItems' => self::MAX_ASSIGN,
					),
					'folder' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 0,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/previews',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'previews' ),
				'permission_callback' => array( __CLASS__, 'use_permission' ),
				'args'                => array(
					'parent' => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
					'ids'    => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'integer' ),
						'maxItems' => RMF_Folders::PREVIEW_MAX,
						'default'  => array(),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/autosort',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'autosort' ),
				'permission_callback' => array( __CLASS__, 'autosort_permission' ),
				'args'                => array(
					'scheme'  => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array_keys( RMF_Autosort::schemes() ),
					),
					'dry_run' => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'cursor'  => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/reset',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'reset' ),
				'permission_callback' => array( __CLASS__, 'reset_permission' ),
				'args'                => array(
					'confirm' => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( 'RESET' ),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/audit',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'audit' ),
				'permission_callback' => array( __CLASS__, 'settings_read_permission' ),
			)
		);
		register_rest_route(
			self::NS,
			'/folders/export',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'export_folders' ),
				'permission_callback' => array( __CLASS__, 'settings_read_permission' ),
			)
		);
		register_rest_route(
			self::NS,
			'/folders/import',
			array(
				'methods' => WP_REST_Server::CREATABLE,
				'callback' => array( __CLASS__, 'import_folders' ),
				'permission_callback' => array( __CLASS__, 'import_folders_permission' ),
				'args'                => array(
					'folders' => array(
						'type'     => 'array',
						'required' => true,
						'maxItems' => self::MAX_IMPORT_FOLDERS,
						'items'    => array(
							'type'                 => 'object',
							'required'             => array( 'name', 'parent', 'order' ),
							'additionalProperties' => false,
							'properties'            => array(
								'name'   => array( 'type' => 'string', 'maxLength' => RMF_Folders::NAME_MAX ),
								'parent' => array( 'type' => 'integer', 'minimum' => -1 ),
								'order'  => array( 'type' => 'integer', 'minimum' => 0 ),
							),
						),
					),
				)
			)
		);
		register_rest_route(
			self::NS,
			'/folders/bulk-delete',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'bulk_delete' ),
				'permission_callback' => array( __CLASS__, 'bulk_delete_permission' ),
				'args'                => array(
					'ids' => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array( 'type' => 'integer', 'minimum' => 1 ),
						'minItems' => 1,
						'maxItems' => 200,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/usage',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'usage' ),
				'permission_callback' => function ( $req ) {
					$permission = self::read_permission( $req, 'upload_files' );
					if ( true !== $permission ) {
						return $permission;
					}
					return RMF_Folders::can_edit_attachment( (int) $req->get_param( 'id' ) );
				},
				'args'                => $id_arg,
			)
		);
	}

	/** "Verwendet in" fuer die Dateidetails im Medien-Dialog. */
	public static function usage( WP_REST_Request $req ) {
		$id = (int) $req->get_param( 'id' );
		if ( 'attachment' !== get_post_type( $id ) ) {
			return new WP_Error( 'rmf_not_found', __( 'Datei nicht gefunden.', 'wp-medien-ordner' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( array( 'html' => RMF_Search::usage_html( $id ) ) );
	}

	/** Baum + Zaehler, auch Bestandteil jeder schreibenden Antwort. */
	public static function payload() {
		return array(
			'folders' => array_values( RMF_Folders::all( true ) ),
			'counts'  => RMF_Folders::counts(),
		);
	}

	public static function tree() {
		return rest_ensure_response( self::payload() );
	}

	public static function create( WP_REST_Request $r ) {
		$id = RMF_Folders::create( $r['name'], (int) $r['parent'] );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		RMF_Audit::record( 'folder_created', array( 'folder' => $id ) );
		return rest_ensure_response( array( 'id' => $id ) + self::payload() );
	}

	public static function update( WP_REST_Request $r ) {
		$id = (int) $r['id'];
		if ( ! RMF_Folders::exists( $id ) ) {
			return new WP_Error( 'rmf_missing', __( 'Ordner nicht gefunden.', 'wp-medien-ordner' ), array( 'status' => 404 ) );
		}
		if ( null !== $r['name'] ) {
			$res = RMF_Folders::rename( $id, $r['name'] );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		if ( null !== $r['parent'] || null !== $r['index'] ) {
			$parent = null !== $r['parent'] ? (int) $r['parent'] : RMF_Folders::get( $id )['parent'];
			$res    = RMF_Folders::move( $id, $parent, null !== $r['index'] ? (int) $r['index'] : null );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		if ( null !== $r['name'] ) {
			RMF_Audit::record( 'folder_renamed', array( 'folder' => $id ) );
		}
		if ( null !== $r['parent'] || null !== $r['index'] ) {
			RMF_Audit::record( 'folder_moved', array( 'folder' => $id ) );
		}
		return rest_ensure_response( array( 'id' => $id ) + self::payload() );
	}

	public static function delete( WP_REST_Request $r ) {
		$res = RMF_Folders::delete( (int) $r['id'] );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		RMF_Audit::record( 'folder_deleted', array( 'folder' => (int) $r['id'] ) );
		return rest_ensure_response( $res + self::payload() );
	}

	public static function assign( WP_REST_Request $r ) {
		$ids = array_values( array_unique( array_map( 'absint', (array) $r['ids'] ) ) );
		$previous = array();
		foreach ( $ids as $id ) {
			if ( 'attachment' === get_post_type( $id ) && RMF_Folders::can_edit_attachment( $id ) ) {
				$previous[ $id ] = RMF_Folders::folder_of( $id );
			}
		}
		$res = RMF_Folders::assign( $ids, (int) $r['folder'] );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		RMF_Audit::record( 'media_moved', array( 'count' => $res['moved'], 'folder' => (int) $r['folder'] ) );
		return rest_ensure_response( $res + array( 'previous' => $previous ) + self::payload() );
	}

	public static function previews( WP_REST_Request $r ) {
		return rest_ensure_response( array( 'previews' => (object) RMF_Folders::previews( (int) $r['parent'], (array) $r['ids'] ) ) );
	}

	public static function autosort( WP_REST_Request $r ) {
		if ( $r['dry_run'] ) {
			return rest_ensure_response( array( 'plan' => RMF_Autosort::plan( $r['scheme'] ) ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- auf manchen Hostern gesperrt.
		}
		$res = RMF_Autosort::run( $r['scheme'], (int) $r['cursor'] );
		if ( $res['done'] ) {
			RMF_Audit::record( 'autosort_completed', array( 'count' => isset( $res['moved'] ) ? $res['moved'] : 0 ) );
			$res += self::payload();
		}
		return rest_ensure_response( $res );
	}

	public static function audit() {
		return rest_ensure_response( array( 'events' => RMF_Audit::all() ) );
	}

	/** Exportiert ausschließlich Namen, Hierarchie und manuelle Reihenfolge. */
	public static function export_folders() {
		$rows = array();
		$walk = function ( $parent, $parent_index ) use ( &$walk, &$rows ) {
			foreach ( RMF_Folders::sorted_children( $parent ) as $id ) {
				$f = RMF_Folders::get( $id );
				$index = count( $rows );
				$rows[] = array( 'name' => $f['name'], 'parent' => $parent_index, 'order' => $f['order'] );
				$walk( $id, $index );
			}
		};
		$walk( 0, -1 );
		return rest_ensure_response( array( 'version' => 1, 'folders' => $rows ) );
	}

	public static function import_folders( WP_REST_Request $request ) {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- auf manchen Hostern gesperrt.
		}
		$body = $request->get_body();
		if ( $body && strlen( $body ) > 1048576 ) {
			return new WP_Error( 'rmf_import_size', __( 'Der Import darf höchstens 1 MB groß sein.', 'wp-medien-ordner' ), array( 'status' => 413 ) );
		}
		$rows = self::validate_import_folders( $request['folders'] );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$created = array();
		$made    = 0;
		$reused  = 0;
		foreach ( $rows as $index => $row ) {
			$parent_index = (int) $row['parent'];
			$parent = -1 === $parent_index ? 0 : $created[ $parent_index ];
			$name   = RMF_Folders::clean_name( $row['name'] );
			$id     = RMF_Folders::find_child( $name, $parent );
			if ( $id ) {
				++$reused;
			} else {
				$id = RMF_Folders::create( $name, $parent );
				if ( is_wp_error( $id ) ) {
					return $id;
				}
				++$made;
				update_term_meta( $id, RMF_Folders::META_ORDER, absint( $row['order'] ) );
			}
			$created[ $index ] = $id;
		}
		RMF_Folders::flush();
		RMF_Audit::record( 'folders_imported', array( 'count' => count( $created ), 'created' => $made, 'reused' => $reused ) );
		return rest_ensure_response( array( 'imported' => count( $created ), 'created' => $made, 'reused' => $reused ) + self::payload() );
	}

	/** Validiert den gesamten Importbaum, bevor irgendein Ordner angelegt wird. */
	public static function validate_import_folders( $rows ) {
		if ( ! is_array( $rows ) || count( $rows ) > self::MAX_IMPORT_FOLDERS ) {
			return new WP_Error( 'rmf_import_size', __( 'Der Import enthält zu viele oder ungültige Ordner.', 'wp-medien-ordner' ), array( 'status' => 413 ) );
		}
		$depths = array();
		foreach ( $rows as $index => $row ) {
			if ( ! is_int( $index ) || $index < 0 || ! is_array( $row ) || 3 !== count( $row ) || ! isset( $row['name'], $row['parent'], $row['order'] ) || ! is_string( $row['name'] ) || ! is_int( $row['parent'] ) || ! is_int( $row['order'] ) || $row['order'] < 0 || strlen( $row['name'] ) > RMF_Folders::NAME_MAX * 4 ) {
				return new WP_Error( 'rmf_import_schema', __( 'Die Ordnerstruktur ist ungültig.', 'wp-medien-ordner' ), array( 'status' => 400 ) );
			}
			$name = RMF_Folders::clean_name( $row['name'] );
			if ( '' === $name || $name !== $row['name'] || ( function_exists( 'mb_strlen' ) ? mb_strlen( $name, 'UTF-8' ) : strlen( $name ) ) > RMF_Folders::NAME_MAX ) {
				return new WP_Error( 'rmf_import_schema', __( 'Die Ordnerstruktur enthält einen ungültigen Namen.', 'wp-medien-ordner' ), array( 'status' => 400 ) );
			}
			$parent = $row['parent'];
			if ( -1 === $parent ) {
				$depth = 1;
			} elseif ( $parent < 0 || $parent >= $index || ! isset( $depths[ $parent ] ) ) {
				return new WP_Error( 'rmf_import_parent', __( 'Die Ordnerhierarchie ist ungültig.', 'wp-medien-ordner' ), array( 'status' => 400 ) );
			} else {
				$depth = $depths[ $parent ] + 1;
			}
			if ( $depth > self::MAX_IMPORT_DEPTH ) {
				return new WP_Error( 'rmf_import_depth', __( 'Die Ordnerstruktur darf höchstens 10 Ebenen tief sein.', 'wp-medien-ordner' ), array( 'status' => 400 ) );
			}
			$depths[ $index ] = $depth;
		}
		return $rows;
	}

	public static function bulk_delete( WP_REST_Request $request ) {
		$ids = array_values( array_unique( array_map( 'absint', (array) $request['ids'] ) ) );
		if ( count( $ids ) > 200 ) {
			return new WP_Error( 'rmf_bulk_size', __( 'Es können höchstens 200 Ordner auf einmal gelöscht werden.', 'wp-medien-ordner' ), array( 'status' => 413 ) );
		}
		$deleted = 0;
		foreach ( $ids as $id ) {
			if ( RMF_Folders::exists( $id ) && ! is_wp_error( RMF_Folders::delete( $id ) ) ) {
				++$deleted;
			}
		}
		RMF_Audit::record( 'folders_deleted', array( 'count' => $deleted ) );
		return rest_ensure_response( array( 'deleted' => $deleted ) + self::payload() );
	}

	public static function reset() {
		$n = RMF_Folders::reset_all();
		RMF_Audit::record( 'folders_reset', array( 'count' => $n ) );
		return rest_ensure_response( array( 'deleted' => $n ) + self::payload() );
	}
}
