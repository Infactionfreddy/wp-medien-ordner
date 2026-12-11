<?php
use PHPUnit\Framework\TestCase;

final class RMF_Import_Folders_Test extends TestCase {
	protected function setUp(): void {
		$GLOBALS['rmf_terms'] = array();
		$GLOBALS['rmf_term_meta'] = array();
		$GLOBALS['rmf_term_id'] = 0;
		$GLOBALS['rmf_options'] = array();
		RMF_Folders::flush();
	}

	private function import( $folders ) {
		$request = new WP_REST_Request();
		$request->set_param( 'folders', $folders );
		return RMF_Rest::import_folders( $request );
	}

	public function test_import_reuses_duplicate_rows_and_existing_folders_on_same_page() {
		$rows = array(
			array( 'name' => 'Fotos', 'parent' => -1, 'order' => 1 ),
			array( 'name' => '2025', 'parent' => 0, 'order' => 1 ),
			array( 'name' => 'Fotos', 'parent' => -1, 'order' => 3 ),
		);

		$first = $this->import( $rows );
		$this->assertSame( 2, $first['created'] );
		$this->assertSame( 1, $first['reused'] );
		$this->assertCount( 2, $GLOBALS['rmf_terms'] );
		$second = $this->import( $rows );
		$this->assertSame( 0, $second['created'] );
		$this->assertSame( 3, $second['reused'] );
		$this->assertCount( 2, $GLOBALS['rmf_terms'] );
		$audit = RMF_Audit::all();
		$this->assertSame( 0, $audit[0]['created'] );
		$this->assertSame( 3, $audit[0]['reused'] );
	}

	public function test_import_rejects_too_deep_or_malformed_tree_before_creating_anything() {
		$deep = array();
		for ( $i = 0; $i < 11; $i++ ) {
			$deep[] = array( 'name' => 'Ebene ' . $i, 'parent' => $i ? $i - 1 : -1, 'order' => 1 );
		}
		$result = $this->import( $deep );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'rmf_import_depth', $result->get_error_code() );
		$this->assertCount( 0, $GLOBALS['rmf_terms'] );

		$result = $this->import( array( array( 'name' => 'Ordner', 'parent' => 'invalid', 'order' => 1 ) ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'rmf_import_schema', $result->get_error_code() );
		$this->assertCount( 0, $GLOBALS['rmf_terms'] );

		$result = $this->import( array( array( 'name' => 'Kind', 'parent' => 1, 'order' => 1 ) ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'rmf_import_parent', $result->get_error_code() );
		$this->assertCount( 0, $GLOBALS['rmf_terms'] );

		$result = $this->import( array( array( 'name' => str_repeat( 'x', RMF_Folders::NAME_MAX + 1 ), 'parent' => -1, 'order' => 1 ) ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'rmf_import_schema', $result->get_error_code() );
		$this->assertCount( 0, $GLOBALS['rmf_terms'] );
	}

	public function test_import_enforces_shared_folder_count_limit() {
		$rows = array_fill( 0, RMF_Rest::MAX_IMPORT_FOLDERS + 1, array( 'name' => 'Ordner', 'parent' => -1, 'order' => 1 ) );
		$result = RMF_Rest::validate_import_folders( $rows );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'rmf_import_size', $result->get_error_code() );
	}
}
