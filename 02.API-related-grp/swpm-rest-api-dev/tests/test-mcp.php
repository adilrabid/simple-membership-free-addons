<?php
/**
 * The MCP endpoint that AI assistants connect to.
 */
class Test_SWPM_REST_API_MCP extends SWPM_REST_API_Test_Case {

	const VERSION = '2026-07-28';

	const TOOLS = array(
		'list_members',
		'create_member',
		'get_member',
		'update_member',
		'delete_member',
		'list_levels',
		'create_level',
		'get_level',
		'update_level',
		'delete_level',
		'list_transactions',
		'get_transaction',
	);

	/**
	 * Sends a message the way a client on the current protocol version does.
	 */
	protected function rpc( $method, $params = array(), $headers = array() ) {
		$params['_meta'] = array(
			'io.modelcontextprotocol/protocolVersion'    => self::VERSION,
			'io.modelcontextprotocol/clientCapabilities' => new stdClass(),
		);

		$default_headers = array(
			'X-SWPM-API-Key'       => self::API_KEY,
			'MCP-Protocol-Version' => self::VERSION,
			'Mcp-Method'           => $method,
		);
		if ( isset( $params['name'] ) ) {
			$default_headers['Mcp-Name'] = $params['name'];
		}

		return $this->send( $method, $params, array_merge( $default_headers, $headers ) );
	}

	/**
	 * Sends a message the way an older client does, without '_meta'.
	 */
	protected function older_rpc( $method, $params = array(), $headers = array() ) {
		return $this->send( $method, $params, array_merge( array( 'X-SWPM-API-Key' => self::API_KEY ), $headers ) );
	}

	protected function send( $method, $params, $headers ) {
		$message = array(
			'jsonrpc' => '2.0',
			'id'      => 7,
			'method'  => $method,
			'params'  => empty( $params ) ? new stdClass() : $params,
		);

		return $this->request( 'POST', '/mcp', $message, array(), $headers );
	}

	/**
	 * Calls a tool and returns its result.
	 */
	protected function call_tool( $name, $arguments = array() ) {
		$response = $this->rpc(
			'tools/call',
			array(
				'name'      => $name,
				'arguments' => empty( $arguments ) ? new stdClass() : $arguments,
			)
		);
		$body = $response->get_data();

		$this->assertSame( 200, $response->get_status(), wp_json_encode( $body ) );
		$this->assertArrayHasKey( 'result', $body, wp_json_encode( $body ) );

		return $body['result'];
	}

	/**
	 * Calls a tool that should succeed and returns the decoded reply.
	 */
	protected function call_tool_ok( $name, $arguments = array() ) {
		$result = $this->call_tool( $name, $arguments );
		$this->assertFalse( $result['isError'], $result['content'][0]['text'] );

		return json_decode( $result['content'][0]['text'], true );
	}

	/**
	 * Calls a tool that should fail and checks what the AI is told.
	 */
	protected function assert_tool_error( $expected_text, $name, $arguments = array() ) {
		$result = $this->call_tool( $name, $arguments );
		$this->assertTrue( $result['isError'] );
		$this->assertStringContainsString( $expected_text, $result['content'][0]['text'] );
	}

	protected function assert_rpc_error( $response, $status, $code ) {
		$body = $response->get_data();
		$this->assertSame( $status, $response->get_status(), wp_json_encode( $body ) );
		$this->assertSame( $code, isset( $body['error']['code'] ) ? $body['error']['code'] : null, wp_json_encode( $body ) );
	}

	protected function get_tool_names() {
		return wp_list_pluck( $this->rpc( 'tools/list' )->get_data()['result']['tools'], 'name' );
	}

	/*
	 * Access
	 */

	public function test_authentication_is_required() {
		$this->assert_error( $this->older_rpc( 'initialize', array(), array( 'X-SWPM-API-Key' => '' ) ), 401, 'swpm_rest_api_unauthorized' );
		$this->assert_error( $this->older_rpc( 'initialize', array(), array( 'X-SWPM-API-Key' => 'wrong' ) ), 401, 'swpm_rest_api_unauthorized' );
	}

	public function test_disabled_api() {
		$this->configure( array( 'swpm-rest-api-enable' => '' ) );

		$this->assert_error( $this->older_rpc( 'initialize' ), 403, 'swpm_rest_api_disabled' );
	}

	public function test_tool_calls_work_with_every_key_header() {
		foreach ( array( 'Authorization' => 'Bearer ' . self::API_KEY, 'X-API-Key' => self::API_KEY ) as $header => $value ) {
			$response = $this->older_rpc(
				'tools/call',
				array( 'name' => 'list_levels' ),
				array(
					'X-SWPM-API-Key' => '',
					$header          => $value,
				)
			);

			$this->assertFalse( $response->get_data()['result']['isError'], $header );
		}
	}

	public function test_tool_calls_work_for_an_administrator_without_a_key() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$response = $this->older_rpc( 'tools/call', array( 'name' => 'list_levels' ), array( 'X-SWPM-API-Key' => '' ) );

		$this->assertFalse( $response->get_data()['result']['isError'] );
	}

	public function test_only_post_is_accepted() {
		$this->assertSame( 405, $this->request( 'GET', '/mcp' )->get_status() );
		$this->assertSame( 405, $this->request( 'DELETE', '/mcp' )->get_status() );
	}

	public function test_origin() {
		$this->assertSame( 403, $this->older_rpc( 'ping', array(), array( 'Origin' => 'https://evil.example' ) )->get_status() );
		$this->assertSame( 403, $this->older_rpc( 'ping', array(), array( 'Origin' => 'null' ) )->get_status() );
		$this->assertSame( 200, $this->older_rpc( 'ping', array(), array( 'Origin' => 'https://claude.ai' ) )->get_status() );
		$this->assertSame( 200, $this->older_rpc( 'ping', array(), array( 'Origin' => home_url() ) )->get_status() );
	}

	/*
	 * Protocol
	 */

	public function test_initialize() {
		$result = $this->older_rpc( 'initialize', array( 'protocolVersion' => '2025-06-18' ) )->get_data()['result'];

		$this->assertSame( '2025-06-18', $result['protocolVersion'] );
		$this->assertSame( 'simple-membership', $result['serverInfo']['name'] );
		$this->assertSame( '{"tools":{}}', wp_json_encode( $result['capabilities'] ) );
	}

	public function test_initialize_with_an_unknown_version_offers_the_newest_older_one() {
		$result = $this->older_rpc( 'initialize', array( 'protocolVersion' => '2024-11-05' ) )->get_data()['result'];

		$this->assertSame( '2025-11-25', $result['protocolVersion'] );
	}

	public function test_notifications_get_an_empty_202() {
		$response = $this->request(
			'POST',
			'/mcp',
			array(
				'jsonrpc' => '2.0',
				'method'  => 'notifications/initialized',
			)
		);

		$this->assertSame( 202, $response->get_status() );
		$this->assertNull( $response->get_data() );
	}

	public function test_ping_is_only_for_older_clients() {
		$this->assertSame( '{}', wp_json_encode( $this->older_rpc( 'ping' )->get_data()['result'] ) );
		$this->assert_rpc_error( $this->rpc( 'ping' ), 404, -32601 );
	}

	public function test_discover() {
		$body   = $this->rpc( 'server/discover' )->get_data();
		$result = $body['result'];

		$this->assertSame( 7, $body['id'] );
		$this->assertSame( 'complete', $result['resultType'] );
		$this->assertContains( self::VERSION, $result['supportedVersions'] );
		$this->assertSame( 'private', $result['cacheScope'] );
		$this->assertIsInt( $result['ttlMs'] );
	}

	public function test_unknown_method() {
		$this->assert_rpc_error( $this->rpc( 'resources/list' ), 404, -32601 );
		$this->assert_rpc_error( $this->older_rpc( 'resources/list' ), 200, -32601 );
	}

	public function test_headers_must_match_the_body() {
		$this->assert_rpc_error( $this->rpc( 'tools/list', array(), array( 'MCP-Protocol-Version' => '2025-11-25' ) ), 400, -32020 );
		$this->assert_rpc_error( $this->rpc( 'tools/list', array(), array( 'Mcp-Method' => 'tools/call' ) ), 400, -32020 );
		$this->assert_rpc_error( $this->rpc( 'tools/call', array( 'name' => 'list_levels' ), array( 'Mcp-Name' => 'delete_level' ) ), 400, -32020 );
	}

	public function test_encoded_header() {
		$response = $this->rpc( 'tools/call', array( 'name' => 'list_levels' ), array( 'Mcp-Name' => '=?base64?' . base64_encode( 'list_levels' ) . '?=' ) );

		$this->assertFalse( $response->get_data()['result']['isError'] );
	}

	public function test_unsupported_version() {
		$response = $this->older_rpc( 'tools/list', array( '_meta' => array( 'io.modelcontextprotocol/protocolVersion' => '2030-01-01' ) ) );
		$this->assert_rpc_error( $response, 400, -32022 );
		$this->assertContains( self::VERSION, $response->get_data()['error']['data']['supported'] );

		$this->assert_rpc_error( $this->older_rpc( 'tools/list', array(), array( 'MCP-Protocol-Version' => '1999-01-01' ) ), 400, -32022 );
	}

	public function test_current_version_without_meta() {
		$this->assert_rpc_error( $this->older_rpc( 'tools/list', array(), array( 'MCP-Protocol-Version' => self::VERSION ) ), 400, -32602 );
	}

	public function test_batches_are_refused() {
		$this->assert_rpc_error( $this->request( 'POST', '/mcp', array( array( 'jsonrpc' => '2.0' ) ) ), 400, -32600 );
	}

	/*
	 * Tools
	 */

	public function test_tool_list() {
		$result = $this->rpc( 'tools/list' )->get_data()['result'];
		$tools  = array_column( $result['tools'], null, 'name' );

		$this->assertSameSets( self::TOOLS, array_keys( $tools ) );

		foreach ( $tools as $tool ) {
			$this->assertSame( 'object', $tool['inputSchema']['type'] );
			$this->assertNotEmpty( $tool['inputSchema']['properties'] );
			$this->assertNotEmpty( $tool['description'] );
		}

		$this->assertTrue( $tools['list_members']['annotations']['readOnlyHint'] );
		$this->assertFalse( $tools['create_member']['annotations']['destructiveHint'] );
		$this->assertTrue( $tools['update_member']['annotations']['destructiveHint'] );
		$this->assertTrue( $tools['delete_member']['annotations']['destructiveHint'] );
		$this->assertSame( array( 'id' ), $tools['update_member']['inputSchema']['required'] );
		//No password: an AI assistant will not make one up, so the site sets a random one.
		$this->assertSameSets( array( 'user_name', 'email', 'membership_level' ), $tools['create_member']['inputSchema']['required'] );
	}

	public function test_write_tools_are_hidden_and_refused_while_write_access_is_off() {
		$level_id = $this->create_level();
		$this->configure( array( 'swpm-rest-api-enable-write' => '' ) );

		$this->assertSameSets(
			array( 'list_members', 'get_member', 'list_levels', 'get_level', 'list_transactions', 'get_transaction' ),
			$this->get_tool_names()
		);

		$this->assert_tool_error( 'swpm_rest_api_write_disabled', 'delete_level', array( 'id' => $level_id ) );
		$this->assertNotEmpty( SwpmUtils::get_membership_level_row_by_id( $level_id ) );
	}

	public function test_member_lifecycle() {
		//Created the way an AI assistant does it, without a password.
		$payload = $this->member_payload( $this->create_level() );
		unset( $payload['password'] );
		$member  = $this->call_tool_ok( 'create_member', $payload )['data'];
		$id      = $member['member_id'];

		$this->assertSame( $payload['email'], $member['email'] );

		$updated = $this->call_tool_ok(
			'update_member',
			array(
				'id'         => $id,
				'first_name' => 'Aslan',
				'last_name'  => null,
			)
		)['data'];
		$this->assertSame( 'Aslan', $updated['first_name'] );
		$this->assertSame( 'Tester', $updated['last_name'] );

		$list = $this->call_tool_ok( 'list_members', array( 'email' => $payload['email'] ) );
		$this->assertSame( 1, $list['meta']['total'] );
		$this->assertArrayNotHasKey( 'links', $list );

		$this->assertTrue( $this->call_tool_ok( 'delete_member', array( 'id' => $id ) )['data']['deleted'] );
		$this->assert_tool_error( 'swpm_rest_not_found', 'get_member', array( 'id' => $id ) );
	}

	public function test_invalid_arguments_change_nothing() {
		$id = $this->insert_member_row( array( 'first_name' => 'Before' ) );

		$this->assert_tool_error( 'first_name', 'update_member', array( 'id' => $id, 'first_name' => array( 'a' => 1 ) ) );
		$this->assert_tool_error( 'nickname', 'update_member', array( 'id' => $id, 'nickname' => 'x' ) );
		$this->assert_tool_error( 'id', 'get_member' );
		$this->assert_tool_error( 'per_page', 'list_members', array( 'per_page' => 500 ) );

		$this->assertSame( 'Before', SwpmMemberUtils::get_user_by_id( $id )->first_name );
	}

	public function test_field_errors_are_explained() {
		$id = $this->insert_member_row();

		$this->assert_tool_error( '- country: ', 'update_member', array( 'id' => $id, 'country' => 'Narnia' ) );
		$this->assert_tool_error( '- after: ', 'list_transactions', array( 'after' => 'yesterday' ) );
	}

	public function test_level_in_use() {
		$level_id = $this->create_level();
		$this->insert_member_row( array( 'membership_level' => $level_id ) );

		$this->assert_tool_error( 'update_member', 'delete_level', array( 'id' => $level_id ) );
		$this->assertTrue( $this->call_tool_ok( 'delete_level', array( 'id' => $level_id, 'force' => true ) )['data']['deleted'] );
	}

	public function test_unknown_tool() {
		$this->assert_rpc_error( $this->rpc( 'tools/call', array( 'name' => 'nope' ) ), 200, -32602 );
	}

	public function test_tool_calls_are_rate_limited() {
		$this->clear_rate_limit_counters();
		$this->configure( array( 'swpm-rest-api-rate-limit-read' => 2 ) );

		$this->call_tool_ok( 'list_levels' );
		$this->call_tool_ok( 'list_levels' );
		$this->assert_tool_error( 'seconds before trying again', 'list_levels' );

		//Listing the tools is not limited, so a client can still connect.
		$this->assertNotEmpty( $this->get_tool_names() );

		$this->clear_rate_limit_counters();
	}
}
