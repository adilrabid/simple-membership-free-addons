<?php

/**
 * Handles authentication and scope checking for every swpm/v1 REST route.
 *
 * Two credential types are accepted:
 *
 * 1) An API key sent in the 'X-SWPM-API-Key' request header. 'Authorization: Bearer <key>' and
 *    'X-API-Key' are accepted as well, because some clients can only send those (Claude's custom
 *    connectors are one example).
 * 2) A logged in WordPress user who holds the SWPM management permission. This covers WordPress
 *    Application Passwords and the cookie + nonce authentication used from the admin dashboard.
 *
 * The API key is deliberately NOT accepted as a query string parameter. Query strings end up in
 * server access logs, browser history and referrer headers, so a key sent that way should be
 * treated as disclosed.
 */
class SWPM_REST_API_Auth {

	const SCOPE_READ  = 'read';
	const SCOPE_WRITE = 'write';

	/**
	 * Identifies the client authenticated by this request, for the rate limiter.
	 *
	 * @var string
	 */
	protected static $client_id = '';

	/**
	 * False when the request was made with a read-only API key.
	 *
	 * @var bool
	 */
	protected static $client_can_write = false;

	/**
	 * Is the REST API turned on in the addon settings?
	 */
	public static function is_api_enabled() {
		$settings = SwpmSettings::get_instance();
		return ! empty( $settings->get_value( 'swpm-rest-api-enable' ) );
	}

	/**
	 * Are write (create/update/delete) operations allowed?
	 *
	 * This is a separate switch from 'swpm-rest-api-enable' and is off by default. Read access is
	 * harmless enough to hand to an external tool; write access can delete member accounts, so the
	 * admin has to opt into it explicitly.
	 */
	public static function is_write_enabled() {
		if ( ! self::is_api_enabled() ) {
			return false;
		}
		$settings = SwpmSettings::get_instance();
		return ! empty( $settings->get_value( 'swpm-rest-api-enable-write' ) );
	}

	/**
	 * May the client authenticated by this request change data?
	 */
	public static function client_can_write() {
		return self::$client_can_write && self::is_write_enabled();
	}

	/**
	 * Returns the identifier of the client authenticated by this request.
	 *
	 * @return string
	 */
	public static function get_client_id() {
		return self::$client_id;
	}

	/**
	 * The 'auth' middleware.
	 *
	 * @param WP_REST_Request $request
	 * @param string          $scope     Either self::SCOPE_READ or self::SCOPE_WRITE.
	 * @param bool            $is_repeat True when this request has already been counted and logged.
	 * @return true|WP_Error
	 */
	public static function check_permission( $request, $scope, $is_repeat = false ) {
		if ( ! self::is_api_enabled() ) {
			return new WP_Error(
				'swpm_rest_api_disabled',
				__( 'The Simple Membership REST API is disabled on this site.', 'swpm-rest-api' ),
				array( 'status' => 403 )
			);
		}

		$provided_key = self::get_key_from_request( $request );

		if ( ! empty( $provided_key ) ) {
			$failed_auth_check = SWPM_REST_API_Rate_Limiter::check_failed_auth_limit();
			if ( is_wp_error( $failed_auth_check ) ) {
				return $failed_auth_check;
			}
		}

		$api_key = '' === $provided_key ? null : SWPM_REST_API_Keys::find( $provided_key );

		if ( null !== $api_key ) {
			$authenticated_via      = 'api_key';
			$client_name            = 'API key "' . $api_key['name'] . '"';
			self::$client_id        = 'key:' . $api_key['id'];
			self::$client_can_write = $api_key['can_write'];
		} elseif ( is_user_logged_in() && SwpmUtils::has_admin_management_permission() ) {
			//No valid API key, but a WordPress user (application password or admin cookie).
			$authenticated_via      = 'wp_user';
			$client_name            = 'WordPress user ' . get_current_user_id();
			self::$client_id        = 'user:' . get_current_user_id();
			self::$client_can_write = true;
		} else {
			if ( '' !== $provided_key && ! $is_repeat ) {
				SwpmLog::log_simple_debug( 'SWPM REST API: request rejected. An invalid API key was provided.', false );
				SWPM_REST_API_Rate_Limiter::record_failed_auth();
			}

			return new WP_Error(
				'swpm_rest_api_unauthorized',
				__( 'Authentication is required. Send your API key in the X-SWPM-API-Key header, or authenticate as a WordPress user with membership management permission.', 'swpm-rest-api' ),
				array( 'status' => 401 )
			);
		}

		//Anything other than an explicit read scope is treated as a write.
		if ( self::SCOPE_READ !== $scope && ! self::is_write_enabled() ) {
			return new WP_Error(
				'swpm_rest_api_write_disabled',
				__( 'Write access is disabled for the Simple Membership REST API. Enable it in the addon settings if you want external applications to be able to modify membership data.', 'swpm-rest-api' ),
				array( 'status' => 403 )
			);
		}

		if ( self::SCOPE_READ !== $scope && ! self::$client_can_write ) {
			return new WP_Error(
				'swpm_rest_api_key_read_only',
				__( 'This API key can only read data. Create an API key with read and write access in the addon settings if this application should be able to make changes.', 'swpm-rest-api' ),
				array( 'status' => 403 )
			);
		}

		if ( ! $is_repeat ) {
			self::log_request( $request, $client_name, $scope );

			if ( null !== $api_key ) {
				SWPM_REST_API_Keys::record_use( $api_key['id'] );

				if ( ! is_ssl() ) {
					//Not fatal (it would break local development setups), but worth flagging in the debug log.
					SwpmLog::log_simple_debug( 'SWPM REST API: warning. An API key was accepted over a non-HTTPS connection. The key is exposed in transit.', false );
				}
			}
		}

		/**
		 * Lets other code veto an authenticated request (IP allowlists etc.).
		 * Return a WP_Error to reject it.
		 */
		return apply_filters( 'swpm_rest_api_check_permission', true, $request, $scope, $authenticated_via );
	}

	/**
	 * Gives one request the API key of another, for a request this addon makes on a client's behalf.
	 *
	 * @param WP_REST_Request $from
	 * @param WP_REST_Request $to
	 */
	public static function copy_api_key( $from, $to ) {
		$key = self::get_key_from_request( $from );

		if ( '' !== $key ) {
			$to->set_header( 'X-SWPM-API-Key', $key );
		}
	}

	/**
	 * Reads the API key from the 'X-SWPM-API-Key', 'Authorization: Bearer' or 'X-API-Key' header.
	 *
	 * @param WP_REST_Request $request
	 * @return string
	 */
	protected static function get_key_from_request( $request ) {
		$key = $request->get_header( 'x_swpm_api_key' );
		if ( ! empty( $key ) ) {
			return trim( $key );
		}

		$authorization = $request->get_header( 'authorization' );
		if ( ! empty( $authorization ) && stripos( $authorization, 'bearer ' ) === 0 ) {
			return trim( substr( $authorization, 7 ) );
		}

		return trim( (string) $request->get_header( 'x_api_key' ) );
	}

	/**
	 * Records the request in the plugin's debug log so there is an audit trail of what an
	 * external application (or AI agent) did on the site.
	 *
	 * @param WP_REST_Request $request
	 * @param string          $client_name Who made the request.
	 * @param string          $scope
	 */
	protected static function log_request( $request, $client_name, $scope ) {
		$message = sprintf(
			'SWPM REST API: %s %s (scope: %s, client: %s)',
			$request->get_method(),
			$request->get_route(),
			$scope,
			$client_name
		);
		SwpmLog::log_simple_debug( $message, true );
	}
}
