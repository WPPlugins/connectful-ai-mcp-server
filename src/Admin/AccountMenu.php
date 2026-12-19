<?php
/**
 * The connected account's short name and initial.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Admin;

use Connectful\Connector\Config\Product;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How the account is shown: a name from the e-mail address and its first letter for the avatar. */
class AccountMenu {

	/**
	 * @param string $account Account label, usually an e-mail address.
	 * @return string Name shown next to the avatar.
	 */
	public static function name( $account ) {
		$at = strpos( $account, '@' );
		return false !== $at ? substr( $account, 0, $at ) : $account;
	}

	/**
	 * @param string $account Account label.
	 * @return string One capital letter.
	 */
	public static function initial( $account ) {
		$name = self::name( $account );
		return '' === $name ? '?' : mb_strtoupper( mb_substr( $name, 0, 1 ) );
	}
}
