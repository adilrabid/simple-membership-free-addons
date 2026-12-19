<?php
/**
 * Every route of the swpm/v1 REST API, in one place.
 *
 * $router is the SWPM_REST_API_Router this file is included from. The docs() details are not used
 * at runtime: bin/generate-openapi.php in the swpm-rest-api-dev folder reads them, together with
 * each route's args, to produce docs/openapi.yaml. Re-run it after changing this file.
 *
 * tool() offers a route to AI assistants on the MCP endpoint, which is registered in swpm-rest-api.php.
 */

//Direct access to this file is not permitted
if ( ! defined( 'ABSPATH' ) ) {
	exit; //Exit if accessed directly
}

$read_access  = array( 'auth:read', 'throttle:read' );
$write_access = array( 'auth:write', 'throttle:write' );

$update_methods = array( 'PATCH', 'PUT', 'POST' );

$members      = new SWPM_REST_API_Members_Controller();
$levels       = new SWPM_REST_API_Levels_Controller();
$transactions = new SWPM_REST_API_Transactions_Controller();

$member_id_arg = array( 'id' => array( 'description' => __( 'Unique identifier of the member profile.', 'swpm-rest-api' ) ) );
$level_id_arg  = array( 'id' => array( 'description' => __( 'Unique identifier of the membership level. Id 1 is reserved and returns not found.', 'swpm-rest-api' ) ) );

/*
 * Members
 */
$router->get( '/members', array( $members, 'get_items' ) )
	->args( $members->get_collection_params() )
	->middleware( $read_access )
	->tool(
		'list_members',
		'List members',
		'List and search membership profiles. Filters combine. Returns data (the members) and meta (total, total_pages, has_more).'
	)
	->docs(
		array(
			'operation'  => 'listMembers',
			'tag'        => 'Members',
			'summary'    => 'List and search members',
			'resource'   => 'Member',
			'collection' => true,
		)
	);

$router->post( '/members', array( $members, 'create_item' ) )
	->args( SWPM_REST_API_Member_Validator::get_route_args( true ) )
	->middleware( $write_access )
	->tool(
		'create_member',
		'Create member',
		'Create a membership profile and the WordPress user account behind it. The username cannot be changed later. Without account_state, the level decides the status (email activation gives activation_required and sends the activation email). Leave password out unless the user gave you one: the site then sets a random password that nobody sees, and the member sets their own with the password reset link on the login page. Tell the user this.'
	)
	->docs(
		array(
			'operation'   => 'createMember',
			'tag'         => 'Members',
			'summary'     => 'Create a member and its WordPress user',
			'description' => 'Without account_state, the status follows the level: email activation gives activation_required, then the level default, then the global setting. Without password, a random password is set; it is never returned. Requires write access.',
			'resource'    => 'Member',
			'request'     => 'MemberCreate',
			'status'      => 201,
		)
	);

$router->get( '/members/{id}', array( $members, 'get_item' ) )
	->args( $member_id_arg )
	->middleware( $read_access )
	->tool(
		'get_member',
		'Get member',
		'Get one membership profile by member id, including its level name, expiry date and linked WordPress user id.'
	)
	->docs(
		array(
			'operation' => 'getMember',
			'tag'       => 'Members',
			'summary'   => 'Get a member',
			'resource'  => 'Member',
		)
	);

$router->match( $update_methods, '/members/{id}', array( $members, 'update_item' ) )
	->args( array_merge( $member_id_arg, SWPM_REST_API_Member_Validator::get_route_args() ) )
	->middleware( $write_access )
	->tool(
		'update_member',
		'Update member',
		'Change fields on a membership profile. Only the fields you pass are changed. Email, name and password changes also update the WordPress user; a level change also updates their WordPress role. The username cannot be changed. To suspend a member, set account_state to inactive.'
	)
	->docs(
		array(
			'operation'   => 'updateMember',
			'tag'         => 'Members',
			'summary'     => 'Update a member',
			'description' => 'Updates only the fields sent, on every method. user_name cannot be changed. Requires write access.',
			'resource'    => 'Member',
			'request'     => 'MemberUpdate',
		)
	);

$router->delete( '/members/{id}', array( $members, 'delete_item' ) )
	->args( $member_id_arg )
	->middleware( $write_access )
	->tool(
		'delete_member',
		'Delete member',
		'Permanently delete a membership profile and its WordPress user account. This cannot be undone. An administrator\'s WordPress account is never deleted. To only stop access, use update_member with account_state inactive instead.'
	)
	->docs(
		array(
			'operation'   => 'deleteMember',
			'tag'         => 'Members',
			'summary'     => 'Delete a member and its WordPress user',
			'description' => 'A linked WordPress user with an administrator role is preserved. Requires write access.',
			'resource'    => 'Member',
			'deleted'     => true,
		)
	);

/*
 * Membership levels
 */
$router->get( '/levels', array( $levels, 'get_items' ) )
	->args( $levels->get_collection_params() )
	->middleware( $read_access )
	->tool(
		'list_levels',
		'List membership levels',
		'List the membership levels, with their expiry settings and how many members each has.'
	)
	->docs(
		array(
			'operation'  => 'listMembershipLevels',
			'tag'        => 'Membership levels',
			'summary'    => 'List membership levels',
			'resource'   => 'MembershipLevel',
			'collection' => true,
		)
	);

$router->post( '/levels', array( $levels, 'create_item' ) )
	->args( $levels->get_write_params( true ) )
	->middleware( $write_access )
	->tool(
		'create_level',
		'Create membership level',
		'Create a membership level. Without subscription_duration_type the level never expires. Any other type also needs subscription_period.'
	)
	->docs(
		array(
			'operation'   => 'createMembershipLevel',
			'tag'         => 'Membership levels',
			'summary'     => 'Create a membership level',
			'description' => 'subscription_period is required unless subscription_duration_type is 0. Requires write access.',
			'resource'    => 'MembershipLevel',
			'request'     => 'MembershipLevelCreate',
			'status'      => 201,
		)
	);

$router->get( '/levels/{id}', array( $levels, 'get_item' ) )
	->args( $level_id_arg )
	->middleware( $read_access )
	->tool(
		'get_level',
		'Get membership level',
		'Get one membership level by id.'
	)
	->docs(
		array(
			'operation' => 'getMembershipLevel',
			'tag'       => 'Membership levels',
			'summary'   => 'Get a membership level',
			'resource'  => 'MembershipLevel',
		)
	);

$router->match( $update_methods, '/levels/{id}', array( $levels, 'update_item' ) )
	->args( array_merge( $level_id_arg, $levels->get_write_params() ) )
	->middleware( $write_access )
	->tool(
		'update_level',
		'Update membership level',
		'Change fields on a membership level. Only the fields you pass are changed. Changing subscription_duration_type also needs subscription_period, unless the new type is 0.'
	)
	->docs(
		array(
			'operation'   => 'updateMembershipLevel',
			'tag'         => 'Membership levels',
			'summary'     => 'Update a membership level',
			'description' => 'Updates only the fields sent, on every method. Changing the duration type also requires a matching subscription_period, unless the new type is 0. Requires write access.',
			'resource'    => 'MembershipLevel',
			'request'     => 'MembershipLevelUpdate',
		)
	);

$router->delete( '/levels/{id}', array( $levels, 'delete_item' ) )
	->args( array_merge( $level_id_arg, $levels->get_delete_params() ) )
	->middleware( $write_access )
	->tool(
		'delete_level',
		'Delete membership level',
		'Permanently delete a membership level. Refused while members are assigned to it: move them to another level with update_member first. Only use force when the user explicitly accepts that those members will be left on a level that no longer exists, which breaks their access.'
	)
	->docs(
		array(
			'operation'   => 'deleteMembershipLevel',
			'tag'         => 'Membership levels',
			'summary'     => 'Delete a membership level',
			'description' => 'Fails with 409 while members are assigned to the level, unless force is true. Requires write access.',
			'resource'    => 'MembershipLevel',
			'deleted'     => true,
			'errors'      => array( 409 => 'Conflict' ),
		)
	);

/*
 * Transactions
 */
$router->get( '/transactions', array( $transactions, 'get_items' ) )
	->args( $transactions->get_collection_params() )
	->middleware( $read_access )
	->tool(
		'list_transactions',
		'List payment transactions',
		'List and search payment transactions (read-only). Filters combine. Returns data (the transactions) and meta (total, total_pages, has_more).'
	)
	->docs(
		array(
			'operation'  => 'listTransactions',
			'tag'        => 'Transactions',
			'summary'    => 'List and search transactions',
			'resource'   => 'Transaction',
			'collection' => true,
		)
	);

$router->get( '/transactions/{id}', array( $transactions, 'get_item' ) )
	->args( array( 'id' => array( 'description' => __( 'Post id of the transaction record.', 'swpm-rest-api' ) ) ) )
	->middleware( $read_access )
	->tool(
		'get_transaction',
		'Get payment transaction',
		'Get one payment transaction by id.'
	)
	->docs(
		array(
			'operation' => 'getTransaction',
			'tag'       => 'Transactions',
			'summary'   => 'Get a transaction',
			'resource'  => 'Transaction',
		)
	);
