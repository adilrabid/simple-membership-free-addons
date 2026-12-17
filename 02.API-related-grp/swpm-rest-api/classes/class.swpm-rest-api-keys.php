<?php

/**
 * Stores the API keys. Each connected application gets its own, so one can be cut off without
 * affecting the others.
 *
 * Only a hash of each key is stored, so a key can be shown just once, when it is created. A plain
 * SHA-256 hash is enough because the keys are long and random, unlike passwords.
 */
class SWPM_REST_API_Keys {

	const OPTION = 'swpm_rest_api_keys';

	//Kept apart from the keys, so that recording a use can never write back a key that is being
	//revoked at the same moment.
	const LAST_USED_OPTION = 'swpm_rest_api_keys_last_used';

	/**
	 * @return array Map of key id => array with 'name', 'hash', 'hint', 'can_write' and 'created'.
	 */
	public static function get_all() {
		$keys = get_option( self::OPTION, array() );
		return is_array( $keys ) ? $keys : array();
	}

	/**
	 * Creates a key.
	 *
	 * @param string $name      What the key is for. Must not be in use by another key.
	 * @param bool   $can_write False for a key that can only read.
	 * @return string|WP_Error The key itself. It cannot be retrieved again.
	 */
	public static function create( $name, $can_write ) {
		$name = sanitize_text_field( $name );
		$keys = self::get_all();

		if ( '' === $name ) {
			return new WP_Error( 'swpm_rest_api_key_name_missing', __( 'Enter a name for the API key.', 'swpm-rest-api' ) );
		}

		//This also stops a page refresh after creating a key from creating another one.
		if ( in_array( strtolower( $name ), array_map( 'strtolower', wp_list_pluck( $keys, 'name' ) ), true ) ) {
			return new WP_Error( 'swpm_rest_api_key_name_exists', __( 'There is already an API key with that name. Use a different name.', 'swpm-rest-api' ) );
		}

		$key = 'swpm_' . wp_generate_password( 48, false, false );
		$id  = strtolower( wp_generate_password( 12, false, false ) );

		$keys[ $id ] = array(
			'name'      => $name,
			'hash'      => self::hash( $key ),
			'hint'      => substr( $key, -4 ),
			'can_write' => (bool) $can_write,
			'created'   => time(),
		);

		if ( ! update_option( self::OPTION, $keys, false ) ) {
			return new WP_Error( 'swpm_rest_api_key_not_saved', __( 'The API key could not be saved.', 'swpm-rest-api' ) );
		}

		return $key;
	}

	/**
	 * Deletes a key. It stops working immediately.
	 *
	 * @param string $id
	 * @return string The name of the deleted key, or an empty string if there was no such key.
	 */
	public static function revoke( $id ) {
		$keys = self::get_all();

		if ( ! isset( $keys[ $id ] ) ) {
			return '';
		}

		$name = $keys[ $id ]['name'];
		unset( $keys[ $id ] );
		update_option( self::OPTION, $keys, false );

		$last_used = self::get_last_used();
		unset( $last_used[ $id ] );
		update_option( self::LAST_USED_OPTION, $last_used, false );

		return $name;
	}

	/**
	 * Looks up the key sent with a request.
	 *
	 * @param string $key
	 * @return array|null The stored details plus 'id', or null when the key is not valid.
	 */
	public static function find( $key ) {
		$hash = self::hash( $key );

		foreach ( self::get_all() as $id => $details ) {
			if ( hash_equals( $details['hash'], $hash ) ) {
				$details['id'] = (string) $id;
				return $details;
			}
		}

		return null;
	}

	/**
	 * Notes that a key was used. Saved at most once an hour per key, to keep requests fast.
	 *
	 * @param string $id
	 */
	public static function record_use( $id ) {
		$last_used = self::get_last_used();

		if ( isset( $last_used[ $id ] ) && $last_used[ $id ] > time() - HOUR_IN_SECONDS ) {
			return;
		}

		$last_used[ $id ] = time();
		update_option( self::LAST_USED_OPTION, $last_used, false );
	}

	/**
	 * @return array Map of key id => Unix timestamp. A key that was never used is not in it.
	 */
	public static function get_last_used() {
		$last_used = get_option( self::LAST_USED_OPTION, array() );
		return is_array( $last_used ) ? $last_used : array();
	}

	protected static function hash( $key ) {
		return hash( 'sha256', $key );
	}
}
