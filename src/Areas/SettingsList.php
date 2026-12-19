<?php
/**
 * The closed list of core settings the assistant may read and change.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Areas;

use Connectful\Connector\Rest\ApiError;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Never siteurl, home, admin e-mail, roles, registration or active plugins: they are simply not in this list.
 * The WordPress.org edition also leaves out the settings that change the whole site at once: search engine
 * visibility, the homepage and posts page, and comments on new posts.
 * Values are stored as WordPress stores them (strings), so undo compares like with like.
 */
class SettingsList {

	/** @return array<string,array> Key => definition. */
	public static function definitions() {
		return array(
			'blogname'               => array( 'label' => __( 'Site title', 'connectful-ai-mcp-server' ), 'type' => 'string', 'max' => 200 ),
			'blogdescription'        => array( 'label' => __( 'Tagline', 'connectful-ai-mcp-server' ), 'type' => 'string', 'max' => 300 ),
			'timezone_string'        => array( 'label' => __( 'Timezone', 'connectful-ai-mcp-server' ), 'type' => 'enum', 'choices' => array_merge( array( '' ), timezone_identifiers_list() ) ),
			'date_format'            => array( 'label' => __( 'Date format', 'connectful-ai-mcp-server' ), 'type' => 'string', 'max' => 50 ),
			'time_format'            => array( 'label' => __( 'Time format', 'connectful-ai-mcp-server' ), 'type' => 'string', 'max' => 50 ),
			'start_of_week'          => array( 'label' => __( 'Week starts on (0 = Sunday)', 'connectful-ai-mcp-server' ), 'type' => 'integer', 'min' => 0, 'max' => 6 ),
			'posts_per_page'         => array( 'label' => __( 'Blog pages show at most', 'connectful-ai-mcp-server' ), 'type' => 'integer', 'min' => 1, 'max' => 100 ),
			'default_category'       => array( 'label' => __( 'Default post category (id)', 'connectful-ai-mcp-server' ), 'type' => 'integer', 'min' => 1, 'max' => PHP_INT_MAX ),
		);
	}

	/**
	 * @param string $key Setting.
	 * @return mixed Typed current value.
	 */
	public static function value( $key ) {
		$definition = self::definitions()[ $key ];
		$stored     = get_option( $key, '' );
		if ( 'integer' === $definition['type'] ) {
			return (int) $stored;
		}
		if ( 'boolean' === $definition['type'] ) {
			return '0' !== (string) $stored && '' !== (string) $stored;
		}
		return is_scalar( $stored ) ? (string) $stored : '';
	}

	/** @return array[] Wire fields. */
	public static function fields() {
		$fields = array();
		foreach ( self::definitions() as $key => $definition ) {
			$field = array(
				'key'   => $key,
				'label' => $definition['label'],
				'type'  => $definition['type'],
				'value' => self::value( $key ),
			);
			foreach ( array( 'choices', 'min', 'max' ) as $extra ) {
				if ( isset( $definition[ $extra ] ) && ! ( 'string' === $definition['type'] && 'max' === $extra ) && PHP_INT_MAX !== $definition[ $extra ] ) {
					$field[ $extra ] = $definition[ $extra ];
				}
			}
			$fields[] = $field;
		}
		return $fields;
	}

	/** @return string Revision hash of every value. */
	public static function hash() {
		$values = array();
		foreach ( array_keys( self::definitions() ) as $key ) {
			$values[ $key ] = self::value( $key );
		}
		return Images::hash( Images::json( $values ) );
	}

	/**
	 * @param string $key   Setting.
	 * @param mixed  $value Requested value.
	 * @return string The value to store.
	 * @throws ApiError invalid_value when it does not fit.
	 */
	public static function clean( $key, $value ) {
		$definitions = self::definitions();
		$field       = 'values.' . $key;
		if ( ! isset( $definitions[ $key ] ) ) {
			throw ApiError::value( esc_html( $field ), 'This setting cannot be changed by the assistant. See settings.get.' );
		}
		$definition = $definitions[ $key ];
		switch ( $definition['type'] ) {
			case 'boolean':
				if ( ! is_bool( $value ) ) {
					throw ApiError::value( esc_html( $field ), 'true or false.' );
				}
				return $value ? '1' : '0';
			case 'integer':
				if ( ! is_int( $value ) || $value < $definition['min'] || $value > $definition['max'] ) {
					throw ApiError::value( esc_html( $field ), 'An integer in the allowed range.' );
				}
				self::check_reference( $key, $value, $field );
				return (string) $value;
			case 'enum':
				if ( ! in_array( $value, $definition['choices'], true ) ) {
					throw ApiError::value( esc_html( $field ), 'One of the listed choices.' );
				}
				return $value;
		}
		if ( ! is_string( $value ) || mb_strlen( $value ) > $definition['max'] ) {
			throw ApiError::value( esc_html( $field ), esc_html( 'A string of at most ' . $definition['max'] . ' characters.' ) );
		}
		$clean = (string) sanitize_option( $key, sanitize_text_field( $value ) );
		$old   = get_option( $key, '' );
		\Connectful\Connector\Content\CodeGuard::demand( $clean, is_scalar( $old ) ? (string) $old : '', $field );
		return $clean;
	}

	/**
	 * @param string $key   Setting.
	 * @param int    $value Id.
	 * @param string $field Wire field.
	 * @throws ApiError When the page or category does not exist.
	 */
	private static function check_reference( $key, $value, $field ) {
		if ( in_array( $key, array( 'page_on_front', 'page_for_posts' ), true ) && 0 !== $value ) {
			$page = get_post( $value );
			if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status || '' !== (string) $page->post_password ) {
				throw ApiError::value( esc_html( $field ), 'Use the id of a published page, or 0.' );
			}
		}
		if ( 'default_category' === $key && ! get_term( $value, 'category' ) instanceof \WP_Term ) {
			throw ApiError::value( esc_html( $field ), 'Use the id of an existing category.' );
		}
	}
}
