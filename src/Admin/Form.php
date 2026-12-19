<?php
/**
 * Small admin-post form.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Prints the opening tag, action and nonce; one-button forms in a single call. */
class Form {

	/**
	 * @param string $action Handler name without prefix.
	 * @param string $nonce  Nonce action.
	 * @param array  $fields Hidden fields.
	 */
	public static function open( $action, $nonce, array $fields = array() ) {
		printf( '<form method="post" action="%s" class="connectful-form">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( 'connectful_' . $action ) );
		foreach ( $fields as $name => $value ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $value ) );
		}
		wp_nonce_field( $nonce );
	}

	/**
	 * @param string $action   Handler name.
	 * @param string $nonce    Nonce action.
	 * @param string $label    Button text.
	 * @param string $css      Button classes.
	 * @param array  $fields   Hidden fields.
	 * @param bool   $disabled Whether the button is disabled.
	 */
	public static function button( $action, $nonce, $label, $css = 'button', array $fields = array(), $disabled = false ) {
		self::open( $action, $nonce, $fields );
		printf( '<button type="submit" class="%s"%s>%s</button></form>', esc_attr( $css ), $disabled ? ' disabled' : '', esc_html( $label ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed attribute or nothing.
	}
}
