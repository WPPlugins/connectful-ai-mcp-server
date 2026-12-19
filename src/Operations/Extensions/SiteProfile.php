<?php
/**
 * Operation site.profile.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations\Extensions;

use Connectful\Connector\Extensions\Installed;
use Connectful\Connector\Operations\Arguments;
use Connectful\Connector\Operations\CallContext;
use Connectful\Connector\Operations\Operation;
use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Storage\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which of the probed plugins are active, plus the active theme, for the knowledge base.
 * Only versions and slugs, within the plugins and themes permissions.
 */
class SiteProfile implements Operation {

	const PROBE_SLUG = '/^[A-Za-z0-9_.-]{1,80}\z/';

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		$input       = new Arguments( $args, array( 'probe' ) );
		$probe       = $this->probe( $input->raw( 'probe' ) );
		$permissions = new Permissions();
		$plugins_on  = $permissions->can( 'plugins', 'read' );
		$themes_on   = $permissions->can( 'themes', 'read' );
		if ( ! $plugins_on && ! $themes_on ) {
			throw ApiError::not_allowed( 'The site owner has not given the assistant read access to plugins or themes.' );
		}
		$result = array( 'plugins' => array() );
		if ( $plugins_on ) {
			$active = 0;
			$wanted = array_flip( $probe['plugins'] );
			foreach ( Installed::plugins() as $slug => $plugin ) {
				if ( ! is_plugin_active( $plugin['file'] ) ) {
					continue;
				}
				if ( isset( $wanted[ $slug ] ) ) {
					$result['plugins'][] = array(
						'slug'    => (string) $slug,
						'version' => Installed::version( $plugin['version'] ),
					);
				} else {
					++$active;
				}
			}
			$result['other_active_plugins'] = $active;
		}
		if ( $themes_on ) {
			$theme           = wp_get_theme();
			$result['theme'] = array(
				'slug'    => get_stylesheet(),
				'version' => Installed::version( $theme->get( 'Version' ) ),
			);
			if ( $theme->parent() ) {
				$result['parent_theme'] = array(
					'slug'    => get_template(),
					'version' => Installed::version( $theme->parent()->get( 'Version' ) ),
				);
			}
			$result['block_theme'] = wp_is_block_theme();
		}
		$result['wp_version']  = Installed::version( get_bloginfo( 'version' ) );
		$result['php_version'] = Installed::version( PHP_VERSION );
		return $result;
	}

	/**
	 * @param mixed $probe {plugins: [slug], themes: [slug]}.
	 * @return array{plugins: string[], themes: string[]}
	 * @throws ApiError invalid_request on any other shape.
	 */
	private function probe( $probe ) {
		$probe  = null === $probe ? array() : $probe;
		$limits = array(
			'plugins' => 500,
			'themes'  => 200,
		);
		if ( ! is_array( $probe ) || array_diff( array_keys( $probe ), array_keys( $limits ) ) ) {
			throw ApiError::invalid( 'Bad argument: probe.' );
		}
		$clean = array();
		foreach ( $limits as $key => $max ) {
			$list = isset( $probe[ $key ] ) ? $probe[ $key ] : array();
			if ( ! is_array( $list ) || array_values( $list ) !== $list || count( $list ) > $max ) {
				throw ApiError::invalid( esc_html( 'Bad argument: probe.' . $key . '.' ) );
			}
			foreach ( $list as $slug ) {
				if ( ! is_string( $slug ) || ! preg_match( self::PROBE_SLUG, $slug ) ) {
					throw ApiError::invalid( esc_html( 'Bad argument: probe.' . $key . '.' ) );
				}
			}
			$clean[ $key ] = array_values( array_unique( $list ) );
		}
		return $clean;
	}
}
