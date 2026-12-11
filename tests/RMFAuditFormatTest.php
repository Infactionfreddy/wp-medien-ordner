<?php
use PHPUnit\Framework\TestCase;

final class RMFAuditFormatTest extends TestCase {
	public function test_formats_date_action_name_and_user_with_single_separators() {
		$GLOBALS['rmf_options']['date_format'] = 'd.m.Y';
		$GLOBALS['rmf_options']['time_format'] = 'H:i';
		$this->assertSame(
			'11.12.2026 02:17 · Ordner angelegt: Presse · von Benutzer 20',
			RMF_Audit::format( array( 'time' => gmmktime( 2, 17, 0, 12, 11, 2026 ), 'event' => 'folder_created', 'name' => 'Presse', 'user' => 20 ) )
		);
	}
}
