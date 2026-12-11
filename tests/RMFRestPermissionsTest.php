<?php
use PHPUnit\Framework\TestCase;

final class RMF_Rest_Permissions_Test extends TestCase {
	private function definitions() {
		$definitions = array();
		foreach ( $GLOBALS['rmf_routes'] as $path => $route ) {
			$items = isset( $route[0] ) ? $route : array( $route );
			foreach ( $items as $item ) {
				$definitions[ $path . ' ' . $item['methods'] ] = $item;
			}
		}
		return $definitions;
	}

	private function allowed( $definition, $role, $nonce = 'valid-nonce', $can_edit = true ) {
		$role_caps = array(
			'guest' => array(),
			'subscriber' => array(),
			'author' => array( 'upload_files' => true ),
			'editor' => array( 'upload_files' => true, 'edit_others_posts' => true ),
			'administrator' => array( 'upload_files' => true, 'edit_others_posts' => true, 'manage_options' => true ),
		);
		$GLOBALS['rmf_caps'] = $role_caps[ $role ];
		$GLOBALS['rmf_can_edit_file'] = $can_edit;
		$request = new WP_REST_Request( array( 'id' => 99 ), array( 'x-wp-nonce' => $nonce ) );
		$result = call_user_func( $definition['permission_callback'], $request );
		return true === $result;
	}

	public function test_every_route_denies_anonymous_users_and_enforces_role_caps() {
		$this->assertNotEmpty( $this->definitions() );
		foreach ( $this->definitions() as $key => $definition ) {
			$this->assertFalse( $this->allowed( $definition, 'guest' ), $key . ' must deny anonymous requests' );
			$this->assertFalse( $this->allowed( $definition, 'subscriber' ), $key . ' must deny subscribers' );
			if ( false !== strpos( $key, '/usage ' ) ) {
				$this->assertTrue( $this->allowed( $definition, 'author' ), $key . ' allows a media user with edit_post' );
				$this->assertTrue( $this->allowed( $definition, 'editor' ), $key . ' allows editors with edit_post' );
				$this->assertTrue( $this->allowed( $definition, 'administrator' ), $key . ' allows administrators with edit_post' );
				$GLOBALS['rmf_caps'] = array( 'upload_files' => true );
				$GLOBALS['rmf_can_edit_file'] = false;
				$this->assertFalse( RMF_Folders::can_edit_attachment( 99 ), $key . ' must require edit_post for each file' );
			} elseif ( false !== strpos( $key, '/tree ' ) || false !== strpos( $key, '/previews ' ) ) {
				$this->assertTrue( $this->allowed( $definition, 'author' ), $key . ' requires upload_files' );
				$this->assertTrue( $this->allowed( $definition, 'editor' ), $key . ' allows editors' );
				$this->assertTrue( $this->allowed( $definition, 'administrator' ), $key . ' allows administrators' );
			} elseif ( false !== strpos( $key, '/assign ' ) ) {
				$this->assertTrue( $this->allowed( $definition, 'author' ), $key . ' requires upload_files' );
				$this->assertTrue( $this->allowed( $definition, 'editor' ), $key . ' allows editors' );
				$this->assertTrue( $this->allowed( $definition, 'administrator' ), $key . ' allows administrators' );
				$GLOBALS['rmf_caps'] = array( 'upload_files' => true );
				$GLOBALS['rmf_can_edit_file'] = false;
				$this->assertFalse( RMF_Folders::can_edit_attachment( 99 ), $key . ' must require edit_post for each file' );
			} elseif ( false !== strpos( $key, '/folders/export ' ) || false !== strpos( $key, '/folders/import ' ) || false !== strpos( $key, '/audit ' ) || false !== strpos( $key, '/autosort ' ) || false !== strpos( $key, '/reset ' ) ) {
				$this->assertFalse( $this->allowed( $definition, 'editor' ), $key . ' requires settings capability' );
				$this->assertTrue( $this->allowed( $definition, 'administrator' ), $key . ' allows administrators' );
			} else {
				$this->assertFalse( $this->allowed( $definition, 'author' ), $key . ' requires folder management capability' );
				$this->assertTrue( $this->allowed( $definition, 'editor' ), $key . ' allows editors' );
				$this->assertTrue( $this->allowed( $definition, 'administrator' ), $key . ' allows administrators' );
			}
		}
	}

	public function test_all_write_routes_reject_invalid_nonces() {
		foreach ( $this->definitions() as $key => $definition ) {
			$this->assertFalse( $this->allowed( $definition, 'administrator', 'invalid-nonce' ), $key . ' must reject a bad nonce' );
		}
	}

	public function test_schema_limits_bulk_inputs_and_rejects_negative_folder_ids() {
		$defs = $this->definitions();
		$this->assertSame( 0, $defs['royals-media/v1/assign POST']['args']['folder']['minimum'] );
		$this->assertSame( 200, $defs['royals-media/v1/folders/bulk-delete POST']['args']['ids']['maxItems'] );
		$this->assertSame( RMF_Rest::MAX_IMPORT_FOLDERS, $defs['royals-media/v1/folders/import POST']['args']['folders']['maxItems'] );
	}

	public function test_assign_limit_is_declared_in_rest_schema() {
		$assign = $this->definitions()['royals-media/v1/assign POST'];
		$this->assertSame( RMF_Rest::MAX_ASSIGN, $assign['args']['ids']['maxItems'] );
	}
}
