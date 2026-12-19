<?php

/**
 * Renders and saves this addon's section on the main plugin's "Addon Settings" tab.
 *
 * Note: the main plugin already runs a capability check and check_admin_referer() before firing
 * the 'swpm_addon_settings_save' action, so settings_save() does not repeat those here.
 */
class SWPM_REST_API_Settings {

	/**
	 * The API key created by this request. Shown once and never stored in readable form.
	 *
	 * @var string
	 */
	protected $new_key = '';

	public function __construct() {
		//These hooks are fired from the main plugin's settings interface, so the main plugin's
		//classes and methods can be expected to be available by the time they run.
		add_action( 'swpm_addon_settings_section', array( $this, 'settings_ui' ) );
		add_action( 'swpm_addon_settings_save', array( $this, 'settings_save' ) );
	}

	/**
	 * Renders the settings fields of this addon.
	 */
	public function settings_ui() {
		$settings = SwpmSettings::get_instance();

		$enable_api   = ! empty( $settings->get_value( 'swpm-rest-api-enable' ) );
		$enable_write = ! empty( $settings->get_value( 'swpm-rest-api-enable-write' ) );
		$api_keys     = SWPM_REST_API_Keys::get_all();
		$last_used    = SWPM_REST_API_Keys::get_last_used();
		$new_key      = $this->new_key;

		$api_base_url = esc_url_raw( rest_url( SWPM_REST_API_NAMESPACE ) );
		$mcp_url      = esc_url_raw( rest_url( SWPM_REST_API_NAMESPACE . '/mcp' ) );

		$rate_limit_read        = SWPM_REST_API_Rate_Limiter::get_limit( SWPM_REST_API_Rate_Limiter::BUCKET_READ );
		$rate_limit_write       = SWPM_REST_API_Rate_Limiter::get_limit( SWPM_REST_API_Rate_Limiter::BUCKET_WRITE );
		$rate_limit_failed_auth = SWPM_REST_API_Rate_Limiter::get_limit( SWPM_REST_API_Rate_Limiter::BUCKET_FAILED_AUTH );

		//Render the settings view.
		require SWPM_REST_API_ADDON_PATH . 'views/settings.php';
	}

	/**
	 * Saves the settings fields of this addon.
	 */
	public function settings_save() {
		$settings = SwpmSettings::get_instance();

		$enable_api   = filter_input( INPUT_POST, 'swpm-rest-api-enable' );
		$enable_write = filter_input( INPUT_POST, 'swpm-rest-api-enable-write' );

		$settings->set_value( 'swpm-rest-api-enable', empty( $enable_api ) ? '' : '1' );
		$settings->set_value( 'swpm-rest-api-enable-write', empty( $enable_write ) ? '' : '1' );

		foreach ( SWPM_REST_API_Rate_Limiter::DEFAULT_LIMITS as $bucket => $default_limit ) {
			$limit = trim( (string) filter_input( INPUT_POST, 'swpm-rest-api-rate-limit-' . $bucket ) );

			//A blank box restores the default. Zero is a real value meaning no limit.
			$settings->set_value( 'swpm-rest-api-rate-limit-' . $bucket, '' === $limit ? $default_limit : absint( $limit ) );
		}

		$settings->save();

		$error = $this->save_keys();

		//The key itself must not go in this message, because the message is stored in the database.
		$message = array(
			'succeeded' => '' === $error,
			'message'   => '<p>' . ( '' === $error ? esc_html__( 'Settings updated!', 'swpm-rest-api' ) : esc_html( $error ) ) . '</p>',
		);
		SwpmTransfer::get_instance()->set( 'status', $message );
	}

	/**
	 * Revokes the ticked API keys and creates a new one if a name was entered.
	 *
	 * @return string The problem, or an empty string.
	 */
	protected function save_keys() {
		$revoke = filter_input( INPUT_POST, 'swpm-rest-api-revoke-keys', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );

		foreach ( is_array( $revoke ) ? $revoke : array() as $id ) {
			$name = SWPM_REST_API_Keys::revoke( (string) $id );

			if ( '' !== $name ) {
				SwpmLog::log_simple_debug( 'SWPM REST API: API key "' . $name . '" was revoked from the settings menu.', true );
			}
		}

		$name = sanitize_text_field( (string) filter_input( INPUT_POST, 'swpm-rest-api-new-key-name' ) );

		if ( '' === $name ) {
			return '';
		}

		$key = SWPM_REST_API_Keys::create( $name, 'write' === filter_input( INPUT_POST, 'swpm-rest-api-new-key-access' ) );

		if ( is_wp_error( $key ) ) {
			return $key->get_error_message();
		}

		$this->new_key = $key;
		SwpmLog::log_simple_debug( 'SWPM REST API: API key "' . $name . '" was created from the settings menu.', true );

		return '';
	}
}
