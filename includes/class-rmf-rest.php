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

	public static function routes() {
		$use      = array( 'RMF_Folders', 'can_use' );
		$manage   = array( 'RMF_Folders', 'can_manage' );
		$settings = array( 'RMF_Folders', 'can_settings' );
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
				'permission_callback' => $use,
			)
		);

		register_rest_route(
			self::NS,
			'/folders',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create' ),
				'permission_callback' => $manage,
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
					'permission_callback' => $manage,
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
					'permission_callback' => $manage,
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
				'permission_callback' => $use,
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
				'permission_callback' => $use,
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
				'permission_callback' => $settings,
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
				'permission_callback' => $settings,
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
			'/usage',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'usage' ),
				'permission_callback' => function ( $req ) {
					return RMF_Folders::can_use() && current_user_can( 'edit_post', (int) $req['id'] );
				},
				'args'                => $id_arg,
			)
		);
	}

	/** "Verwendet in" fuer die Dateidetails im Medien-Dialog. */
	public static function usage( WP_REST_Request $req ) {
		$id = (int) $req['id'];
		if ( 'attachment' !== get_post_type( $id ) ) {
			return new WP_Error( 'rmf_not_found', __( 'Datei nicht gefunden.', 'royals-media-folders' ), array( 'status' => 404 ) );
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
		return rest_ensure_response( array( 'id' => $id ) + self::payload() );
	}

	public static function update( WP_REST_Request $r ) {
		$id = (int) $r['id'];
		if ( ! RMF_Folders::exists( $id ) ) {
			return new WP_Error( 'rmf_missing', __( 'Ordner nicht gefunden.', 'royals-media-folders' ), array( 'status' => 404 ) );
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
		return rest_ensure_response( array( 'id' => $id ) + self::payload() );
	}

	public static function delete( WP_REST_Request $r ) {
		$res = RMF_Folders::delete( (int) $r['id'] );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( $res + self::payload() );
	}

	public static function assign( WP_REST_Request $r ) {
		$res = RMF_Folders::assign( (array) $r['ids'], (int) $r['folder'] );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( $res + self::payload() );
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
			$res += self::payload();
		}
		return rest_ensure_response( $res );
	}

	public static function reset() {
		$n = RMF_Folders::reset_all();
		return rest_ensure_response( array( 'deleted' => $n ) + self::payload() );
	}
}
