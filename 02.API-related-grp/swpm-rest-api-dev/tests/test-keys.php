<?php
/**
 * API keys: one per application, each with its own access.
 */
class Test_SWPM_REST_API_Keys extends SWPM_REST_API_Test_Case {

	const READ_KEY = 'read-only-key-0123456789abcdef';

	protected function with_key( $method, $path, $key, $body = null ) {
		return $this->request( $method, $path, $body, array(), array( 'X-SWPM-API-Key' => $key ) );
	}

	public function test_created_key_works_and_is_not_stored() {
		$key = SWPM_REST_API_Keys::create( 'Claude', false );

		$this->assertMatchesRegularExpression( '/^swpm_[A-Za-z0-9]{48}$/', $key );
		$this->assert_success( $this->with_key( 'GET', '/levels', $key ) );
		$this->assertStringNotContainsString( $key, wp_json_encode( SWPM_REST_API_Keys::get_all() ) );
	}

	public function test_the_stored_hash_is_not_a_key() {
		$keys = SWPM_REST_API_Keys::get_all();

		$this->assert_error( $this->with_key( 'GET', '/levels', $keys['testkey']['hash'] ), 401, 'swpm_rest_api_unauthorized' );
	}

	public function test_names_are_required_and_unique() {
		$this->assertWPError( SWPM_REST_API_Keys::create( '  ', true ) );

		SWPM_REST_API_Keys::create( 'Claude', true );
		$this->assertWPError( SWPM_REST_API_Keys::create( 'claude', true ) );
		$this->assertCount( 2, SWPM_REST_API_Keys::get_all() );
	}

	public function test_revoking_one_key_leaves_the_others_working() {
		$this->add_key( 'other', self::READ_KEY, false );
		$this->with_key( 'GET', '/levels', self::READ_KEY );

		$this->assertSame( 'Name of other', SWPM_REST_API_Keys::revoke( 'other' ) );

		$this->assert_error( $this->with_key( 'GET', '/levels', self::READ_KEY ), 401, 'swpm_rest_api_unauthorized' );
		$this->assert_success( $this->with_key( 'GET', '/levels', self::API_KEY ) );
		$this->assertArrayNotHasKey( 'other', SWPM_REST_API_Keys::get_last_used() );
		$this->assertSame( '', SWPM_REST_API_Keys::revoke( 'other' ) );
	}

	public function test_read_only_key() {
		$level_id = $this->create_level();
		$this->add_key( 'other', self::READ_KEY, false );

		$this->assert_success( $this->with_key( 'GET', '/levels', self::READ_KEY ) );
		$this->assert_error( $this->with_key( 'POST', '/levels', self::READ_KEY, array( 'name' => 'No' ) ), 403, 'swpm_rest_api_key_read_only' );
		$this->assert_error( $this->with_key( 'DELETE', '/levels/' . $level_id, self::READ_KEY ), 403, 'swpm_rest_api_key_read_only' );
		$this->assertNotEmpty( SwpmUtils::get_membership_level_row_by_id( $level_id ) );
	}

	public function test_read_only_key_stays_read_only_for_a_logged_in_administrator() {
		$this->add_key( 'other', self::READ_KEY, false );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assert_error( $this->with_key( 'POST', '/levels', self::READ_KEY, array( 'name' => 'No' ) ), 403, 'swpm_rest_api_key_read_only' );
	}

	public function test_the_master_switch_overrides_a_write_key() {
		$this->configure( array( 'swpm-rest-api-enable-write' => '' ) );

		$this->assert_error( $this->with_key( 'POST', '/levels', self::API_KEY, array( 'name' => 'No' ) ), 403, 'swpm_rest_api_write_disabled' );
	}

	public function test_read_only_key_on_the_mcp_endpoint() {
		$level_id = $this->create_level();
		$this->add_key( 'other', self::READ_KEY, false );

		$message = array(
			'jsonrpc' => '2.0',
			'id'      => 1,
			'method'  => 'tools/list',
		);
		$tools   = wp_list_pluck( $this->with_key( 'POST', '/mcp', self::READ_KEY, $message )->get_data()['result']['tools'], 'name' );
		$this->assertContains( 'list_levels', $tools );
		$this->assertNotContains( 'delete_level', $tools );
		$this->assertCount( 6, $tools );

		//The same server process must offer the write tools again to a key that has write access.
		$this->assertCount( 12, $this->with_key( 'POST', '/mcp', self::API_KEY, $message )->get_data()['result']['tools'] );

		$message['method'] = 'tools/call';
		$message['params'] = array(
			'name'      => 'delete_level',
			'arguments' => array( 'id' => $level_id ),
		);
		$result = $this->with_key( 'POST', '/mcp', self::READ_KEY, $message )->get_data()['result'];
		$this->assertTrue( $result['isError'] );
		$this->assertStringContainsString( 'swpm_rest_api_key_read_only', $result['content'][0]['text'] );
		$this->assertNotEmpty( SwpmUtils::get_membership_level_row_by_id( $level_id ) );
	}

	public function test_each_key_has_its_own_rate_limit() {
		$this->add_key( 'other', self::READ_KEY, false );
		$this->clear_rate_limit_counters();
		$this->configure( array( 'swpm-rest-api-rate-limit-read' => 1 ) );

		$this->assert_success( $this->with_key( 'GET', '/levels', self::API_KEY ) );
		$this->assert_error( $this->with_key( 'GET', '/levels', self::API_KEY ), 429, 'swpm_rest_api_rate_limited' );
		$this->assert_success( $this->with_key( 'GET', '/levels', self::READ_KEY ) );

		$this->clear_rate_limit_counters();
		delete_transient( 'swpm_rest_rl_' . md5( 'read|key:other' ) );
	}

	public function test_last_used() {
		$this->assertSame( array(), SWPM_REST_API_Keys::get_last_used() );

		$this->with_key( 'GET', '/levels', self::API_KEY );
		$this->assertEqualsWithDelta( time(), SWPM_REST_API_Keys::get_last_used()['testkey'], 5 );

		//Saved at most once an hour.
		$recent = time() - 60;
		update_option( SWPM_REST_API_Keys::LAST_USED_OPTION, array( 'testkey' => $recent ) );
		$this->with_key( 'GET', '/levels', self::API_KEY );
		$this->assertSame( $recent, SWPM_REST_API_Keys::get_last_used()['testkey'] );
	}
}
