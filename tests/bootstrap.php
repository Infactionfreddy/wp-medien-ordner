<?php
/** Minimal WordPress REST permission harness; tests the plugin callbacks without a database. */
define( 'ABSPATH', __DIR__ . '/' );

class WP_REST_Server {
	const READABLE = 'GET';
	const CREATABLE = 'POST';
	const EDITABLE = 'POST, PUT, PATCH';
	const DELETABLE = 'DELETE';
}
class WP_REST_Request implements ArrayAccess {
	private $params = array();
	private $headers = array();
	private $body = '';
	public function __construct( $params = array(), $headers = array() ) { $this->params = $params; $this->headers = $headers; }
	public function __get( $key ) { return isset( $this->params[ $key ] ) ? $this->params[ $key ] : null; }
	public function get_param( $key ) { return isset( $this->params[ $key ] ) ? $this->params[ $key ] : null; }
	public function get_header( $key ) { return isset( $this->headers[ strtolower( $key ) ] ) ? $this->headers[ strtolower( $key ) ] : ''; }
	public function set_param( $key, $value ) { $this->params[ $key ] = $value; }
	public function get_body() { return $this->body; }
	public function offsetExists( $offset ): bool { return isset( $this->params[ $offset ] ); }
	public function offsetGet( $offset ): mixed { return $this->get_param( $offset ); }
	public function offsetSet( $offset, $value ): void { $this->set_param( $offset, $value ); }
	public function offsetUnset( $offset ): void { unset( $this->params[ $offset ] ); }
}
class WP_Error {
	private $code;
	public function __construct( $code ) { $this->code = $code; }
	public function get_error_code() { return $this->code; }
}
class WP_Term {
	public $term_id; public $term_taxonomy_id; public $name; public $parent; public $count = 0;
	public function __construct( $id, $name, $parent ) { $this->term_id = $id; $this->term_taxonomy_id = $id; $this->name = $name; $this->parent = $parent; }
}
class RMF_Test_WPDB {
	public $posts = 'wp_posts'; public $postmeta = 'wp_postmeta'; public $term_relationships = 'wp_term_relationships'; public $term_taxonomy = 'wp_term_taxonomy';
	public function prepare( $query, ...$args ) { return $query; }
	public function get_var( $query ) { return 0; }
	public function get_results( $query, $format = null ) { return array(); }
}
define( 'ARRAY_A', 'ARRAY_A' );
define( 'HOUR_IN_SECONDS', 3600 );
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) ); }
function absint( $value ) { return abs( (int) $value ); }
function rest_ensure_response( $value ) { return $value; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['rmf_options'][ $key ] = $value; return true; }
function get_option( $key, $default = false ) { return isset( $GLOBALS['rmf_options'][ $key ] ) ? $GLOBALS['rmf_options'][ $key ] : $default; }
function get_current_user_id() { return 1; }
function get_term_meta( $id, $key, $single = false ) { return isset( $GLOBALS['rmf_term_meta'][ $id ][ $key ] ) ? $GLOBALS['rmf_term_meta'][ $id ][ $key ] : ''; }
function update_term_meta( $id, $key, $value ) { $GLOBALS['rmf_term_meta'][ $id ][ $key ] = $value; }
function get_terms( $args ) { return array_values( $GLOBALS['rmf_terms'] ); }
function get_term( $id, $taxonomy ) { return isset( $GLOBALS['rmf_terms'][ $id ] ) ? $GLOBALS['rmf_terms'][ $id ] : null; }
function wp_insert_term( $name, $taxonomy, $args ) {
	$id = ++$GLOBALS['rmf_term_id'];
	$GLOBALS['rmf_terms'][ $id ] = new WP_Term( $id, $name, $args['parent'] );
	return array( 'term_id' => $id );
}
function wp_cache_get_last_changed( $group ) { return '0'; }
function __( $text, $domain = '' ) { return $text; }
function wp_date( $format, $timestamp = null ) { return gmdate( $format, null === $timestamp ? time() : $timestamp ); }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function apply_filters( $tag, $value ) { return $value; }
function register_rest_route( $namespace, $route, $args ) { $GLOBALS['rmf_routes'][ $namespace . $route ] = $args; }
function current_user_can( $capability, ...$args ) {
	$caps = isset( $GLOBALS['rmf_caps'] ) ? $GLOBALS['rmf_caps'] : array();
	if ( 'edit_post' === $capability ) { return ! empty( $GLOBALS['rmf_can_edit_file'] ) && ! empty( $caps['upload_files'] ); }
	return ! empty( $caps[ $capability ] );
}
function wp_verify_nonce( $nonce, $action ) { return 'valid-nonce' === $nonce && 'wp_rest' === $action; }

require_once dirname( __DIR__ ) . '/includes/class-rmf-folders.php';
require_once dirname( __DIR__ ) . '/includes/class-rmf-audit.php';
require_once dirname( __DIR__ ) . '/includes/class-rmf-rest.php';
class RMF_Autosort {
	public static function schemes() { return array( 'date' => array() ); }
}
$GLOBALS['rmf_routes'] = array();
$GLOBALS['rmf_terms'] = array();
$GLOBALS['rmf_term_meta'] = array();
$GLOBALS['rmf_term_id'] = 0;
$GLOBALS['rmf_options'] = array();
$GLOBALS['wpdb'] = new RMF_Test_WPDB();
RMF_Rest::routes();
