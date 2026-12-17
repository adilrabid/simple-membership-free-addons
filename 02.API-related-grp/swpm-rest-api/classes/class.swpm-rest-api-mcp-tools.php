<?php

/**
 * The tools offered to AI assistants on the MCP endpoint.
 *
 * Every route with a tool() definition is one tool. A tool call is run as an internal REST request
 * to that route, so the same authentication, write access, rate limit, validation and logging rules
 * apply as for any other API client.
 *
 * Text written here is read by the AI rather than by people, so it is not translated.
 */
class SWPM_REST_API_MCP_Tools {

	/**
	 * The parts of a route argument that are passed on as JSON Schema.
	 */
	const SCHEMA_KEYWORDS = array( 'type', 'format', 'enum', 'default', 'minimum', 'maximum', 'description' );

	/**
	 * @var SWPM_REST_API_Router
	 */
	protected $router;

	/**
	 * @param SWPM_REST_API_Router $router
	 */
	public function __construct( $router ) {
		$this->router = $router;
	}

	/**
	 * The tools the caller can use. Write tools are left out for a client that may only read.
	 *
	 * @return array
	 */
	public function get_definitions() {
		$definitions = array();

		foreach ( $this->router->get_routes() as $route ) {
			$tool = $route->get_tool();

			if ( empty( $tool ) ) {
				continue;
			}

			if ( ! $this->is_read_only( $route ) && ! SWPM_REST_API_Auth::client_can_write() ) {
				continue;
			}

			$definitions[] = array(
				'name'        => $tool['name'],
				'title'       => $tool['title'],
				'description' => $tool['description'],
				'inputSchema' => $this->get_input_schema( $route ),
				'annotations' => $this->get_annotations( $route ),
			);
		}

		return $definitions;
	}

	/**
	 * Finds the route behind a tool.
	 *
	 * Write tools are found even for a client that may only read, so that calling one gets the route's
	 * own explanation instead of "unknown tool".
	 *
	 * @param string $name
	 * @return SWPM_REST_API_Route|null
	 */
	public function find( $name ) {
		foreach ( $this->router->get_routes() as $route ) {
			$tool = $route->get_tool();

			if ( ! empty( $tool ) && $tool['name'] === $name ) {
				return $route;
			}
		}

		return null;
	}

	/**
	 * Runs a tool.
	 *
	 * @param SWPM_REST_API_Route $route
	 * @param array               $arguments
	 * @param WP_REST_Request     $mcp_request The request the tool call came in.
	 * @return array With 'text' (for the AI to read) and 'is_error' keys.
	 */
	public function call( $route, $arguments, $mcp_request ) {
		//An AI may send null for the optional fields it does not need.
		$arguments = array_filter(
			$arguments,
			function ( $value ) {
				return null !== $value;
			}
		);

		//The routes let some wrong types through, because WordPress cleans them up silently. An AI
		//does better with an error it can correct.
		$valid = rest_validate_value_from_schema( $arguments, $this->get_input_schema( $route ), 'arguments' );

		if ( is_wp_error( $valid ) ) {
			return $this->error_result( 'Invalid arguments, nothing was done: ' . $valid->get_error_message() );
		}

		$response = rest_do_request( $this->build_request( $route, $arguments, $mcp_request ) );
		$data     = $response->get_data();

		if ( $response->is_error() ) {
			return $this->error_result( $this->describe_error( $response->get_status(), $data ) );
		}

		//The links are API addresses, which the AI cannot open.
		unset( $data['links'] );

		return array(
			'text'     => wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'is_error' => false,
		);
	}

	/**
	 * @param SWPM_REST_API_Route $route
	 * @param array               $arguments
	 * @param WP_REST_Request     $mcp_request
	 * @return WP_REST_Request
	 */
	protected function build_request( $route, $arguments, $mcp_request ) {
		$path = $route->get_path();

		foreach ( $route->get_path_params() as $param ) {
			$path = str_replace( '{' . $param . '}', (int) $arguments[ $param ], $path );
			unset( $arguments[ $param ] );
		}

		$methods = $route->get_methods();
		$request = new WP_REST_Request( $methods[0], '/' . SWPM_REST_API_NAMESPACE . $path );
		SWPM_REST_API_Auth::copy_api_key( $mcp_request, $request );

		if ( in_array( $methods[0], array( 'GET', 'DELETE' ), true ) ) {
			$request->set_query_params( $arguments );
		} else {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $arguments ) );
		}

		return $request;
	}

	/**
	 * Builds a tool's JSON Schema from the route's arguments.
	 *
	 * @param SWPM_REST_API_Route $route
	 * @return array
	 */
	protected function get_input_schema( $route ) {
		$properties  = array();
		$required    = array();
		$path_params = $route->get_path_params();

		foreach ( $route->get_args() as $name => $arg ) {
			$property = array_intersect_key( $arg, array_flip( self::SCHEMA_KEYWORDS ) );

			//An empty default says nothing, and the URL fields accept an empty string to clear them.
			if ( isset( $property['default'] ) && '' === $property['default'] ) {
				unset( $property['default'] );
			}
			if ( isset( $property['format'] ) && 'uri' === $property['format'] ) {
				unset( $property['format'] );
			}

			if ( in_array( $name, $path_params, true ) ) {
				$property['minimum'] = 1;
				$required[]          = $name;
			} elseif ( ! empty( $arg['required'] ) ) {
				$required[] = $name;
			}

			$properties[ $name ] = $property;
		}

		$schema = array( 'type' => 'object' );

		//Empty lists are left out: an empty PHP array would become [] where JSON Schema needs {}.
		if ( ! empty( $properties ) ) {
			$schema['properties'] = $properties;
		}
		if ( ! empty( $required ) ) {
			$schema['required'] = $required;
		}

		$schema['additionalProperties'] = false;

		return $schema;
	}

	/**
	 * Hints an AI app uses to decide which tools need the user's approval.
	 *
	 * @param SWPM_REST_API_Route $route
	 * @return array
	 */
	protected function get_annotations( $route ) {
		if ( $this->is_read_only( $route ) ) {
			return array(
				'readOnlyHint'  => true,
				'openWorldHint' => false,
			);
		}

		//Only a create (a route that takes nothing but POST) leaves the existing data alone.
		$is_create = array( 'POST' ) === $route->get_methods();

		return array(
			'readOnlyHint'    => false,
			'destructiveHint' => ! $is_create,
			'idempotentHint'  => ! $is_create,
			'openWorldHint'   => false,
		);
	}

	/**
	 * @param SWPM_REST_API_Route $route
	 * @return bool
	 */
	protected function is_read_only( $route ) {
		return in_array( 'auth:' . SWPM_REST_API_Auth::SCOPE_READ, $route->get_middleware(), true );
	}

	protected function error_result( $text ) {
		return array(
			'text'     => $text,
			'is_error' => true,
		);
	}

	/**
	 * Explains a REST error to the AI: what went wrong, which fields, and what to do about it.
	 *
	 * @param int   $status
	 * @param array $error The REST error body.
	 * @return string
	 */
	protected function describe_error( $status, $error ) {
		$code    = isset( $error['code'] ) ? $error['code'] : 'unknown_error';
		$message = isset( $error['message'] ) ? $error['message'] : 'no message';
		$data    = isset( $error['data'] ) && is_array( $error['data'] ) ? $error['data'] : array();
		$lines   = array( "The request failed with status $status ($code): $message" );

		//Field problems are in 'errors' for this addon's own checks and in 'params' for WordPress'.
		foreach ( array( 'errors', 'params' ) as $key ) {
			if ( empty( $data[ $key ] ) || ! is_array( $data[ $key ] ) ) {
				continue;
			}
			foreach ( $data[ $key ] as $field => $problem ) {
				$lines[] = "- $field: $problem";
			}
		}

		$retry_after = isset( $data['retry_after'] ) ? (int) $data['retry_after'] : 60;

		$hints = array(
			'swpm_rest_api_write_disabled' => 'The site only allows reading. The site owner can tick "Allow write access" under WP Membership > Settings > Addon Settings. Do not retry.',
			'swpm_rest_api_key_read_only'  => 'The site owner gave this connection read-only access. Do not retry.',
			'swpm_rest_api_rate_limited'   => "Wait $retry_after seconds before trying again.",
			'swpm_rest_level_in_use'       => 'Move the members with update_member, then delete the level. Do not use force unless the user has explicitly accepted that those members will lose their access.',
		);

		if ( isset( $hints[ $code ] ) ) {
			$lines[] = $hints[ $code ];
		}

		return implode( "\n", $lines );
	}
}
