<?php
/**
 * Operation appearance.get.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations\Areas;

use Connectful\Connector\Areas\GlobalStyles;
use Connectful\Connector\Areas\Images;
use Connectful\Connector\Operations\Arguments;
use Connectful\Connector\Operations\CallContext;
use Connectful\Connector\Operations\Operation;
use Connectful\Connector\Security\Secrets;
use Connectful\Connector\Storage\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Theme, custom CSS, logo, icon, theme mods (secrets masked) and the site's global styles. */
class AppearanceGet implements Operation {

	const MAX_MODS = 65536;

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		new Arguments( $args, array() );
		( new Permissions() )->demand( 'appearance', 'read' );
		$theme  = wp_get_theme();
		$parent = $theme->parent();
		list( $mods, $truncated ) = self::mods();
		return array(
			'theme'                => array(
				'slug'        => get_stylesheet(),
				'name'        => wp_strip_all_tags( (string) $theme->get( 'Name' ) ),
				'version'     => (string) $theme->get( 'Version' ),
				'parent'      => $parent ? get_template() : null,
				'block_theme' => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(),
			),
			'custom_css'           => (string) wp_get_custom_css(),
			'site_logo'            => self::logo(),
			'site_icon'            => (int) get_option( 'site_icon', 0 ),
			'theme_mods'           => (object) $mods,
			'theme_mods_truncated' => $truncated,
			'global_styles'        => GlobalStyles::read(),
			'revision_hash'        => self::hash(),
		);
	}

	/** @return int Logo attachment id, 0 for none. */
	public static function logo() {
		return (int) get_theme_mod( 'custom_logo', 0 );
	}

	/** @return string Revision hash of everything appearance.set can change. */
	public static function hash() {
		return Images::hash( Images::json( array( (string) wp_get_custom_css(), self::logo(), (int) get_option( 'site_icon', 0 ), GlobalStyles::read() ) ) );
	}

	/** @return array{0: array, 1: bool} Masked mods within the size limit, and whether some were left out. */
	private static function mods() {
		$count  = 0;
		$mods   = Secrets::mask( json_decode( Images::json( (array) get_theme_mods() ), true ), $count );
		$kept   = array();
		$size   = 2;
		$cut    = false;
		foreach ( is_array( $mods ) ? $mods : array() as $name => $value ) {
			$entry = strlen( Images::json( array( (string) $name => $value ) ) );
			if ( $size + $entry > self::MAX_MODS ) {
				$cut = true;
				continue;
			}
			$kept[ (string) $name ] = $value;
			$size                  += $entry;
		}
		return array( $kept, $cut );
	}
}
