<?php
/**
 * Closed operation list.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Storage\AuditLog;
use Connectful\Connector\Storage\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Turns a verified body into exactly one known operation. Nothing else is reachable. */
class Dispatcher {

	/** Only removes access, so pause, the call limit and the admin check do not stand in its way. */
	const CLOSE = 'connection.close';

	const OPERATIONS = array(
		'site.info'      => SiteInfo::class,
		'content.list'   => ContentList::class,
		'content.get'    => ContentGet::class,
		'content.create' => ContentCreate::class,
		'content.update' => ContentUpdate::class,
		'content.delete' => ContentDelete::class,
		'terms.list'     => TermsList::class,
		'change.list'    => ChangeList::class,
		'change.get'     => ChangeGet::class,
		'change.confirm' => ChangeConfirm::class,
		'change.reject'  => ChangeReject::class,
		'panel.set'      => PanelSet::class,
		'catalog.set'    => CatalogSet::class,
		self::CLOSE      => ConnectionClose::class,
		'media.add'         => Areas\MediaAdd::class,
		'media.update'      => Areas\MediaUpdate::class,
		'media.delete'      => Areas\MediaDelete::class,
		'menu.list'         => Areas\MenuList::class,
		'menu.get'          => Areas\MenuGet::class,
		'menu.save'         => Areas\MenuSave::class,
		'menu.delete'       => Areas\MenuDelete::class,
		'seo.get'           => Areas\SeoGet::class,
		'seo.set'           => Areas\SeoSet::class,
		'settings.get'      => Areas\SettingsGet::class,
		'settings.set'      => Areas\SettingsSet::class,
		'appearance.get'    => Areas\AppearanceGet::class,
		'appearance.set'    => Areas\AppearanceSet::class,
		'plugin.list'       => Extensions\PluginList::class,
		'theme.list'        => Extensions\ThemeList::class,
		'site.profile'      => Extensions\SiteProfile::class,
		'theme_builder.list'           => ThemeBuilderList::class,
		'theme_builder.set_conditions' => ThemeBuilderSetConditions::class,
		'cron.list'                    => CronList::class,
		'core.check'                   => CoreCheck::class,
		'blocks.validate'          => BlocksValidate::class,
		'permissions.set'          => PermissionsSet::class,
		'site.cache_flush'         => CacheFlush::class,
		'data.read'         => Data\DataRead::class,
		'data.write'        => Data\DataWrite::class,
	);

	/** Calls the server makes on its own; any other success means an AI client is really using the site. */
	const HOUSEKEEPING = array( 'site.info', 'panel.set', 'catalog.set', 'permissions.set', self::CLOSE );

	/**
	 * @param string $body       Signed raw body; request parameters are never consulted.
	 * @param array  $connection Active connection.
	 * @return array
	 * @throws ApiError On refusal or failure.
	 */
	public function dispatch( $body, array $connection ) {
		$context = new CallContext( $connection );
		$op      = 'unknown';
		$outcome = 'ok';
		try {
			$request = $this->parse( $body );
			if ( ! isset( self::OPERATIONS[ $request['op'] ] ) ) {
				throw ApiError::not_allowed( 'Unknown operation.' );
			}
			$op          = $request['op'];
			$context->op = $op;
			if ( self::CLOSE !== $op ) {
				$this->require_admin( $context->admin_id() );
				// The signed call acts for the administrator who connected the site, so WordPress checks
				// capabilities, revisions and authorship as that person. HTML is still cleaned by the plugin.
				wp_set_current_user( $context->admin_id() );
			}
			$class = self::OPERATIONS[ $op ];
			if ( ! class_exists( $class ) ) {
				throw ApiError::unsupported( 'This plugin does not offer ' . $op . '.' );
			}
			$result = ( new $class() )->run( $request['args'], $context );
			// The web account reads change.list and decides with origin web: that is the person, not the assistant.
			$by_web = 'change.list' === $op || ( in_array( $op, array( 'change.reject', 'change.confirm' ), true ) && isset( $request['args']['origin'] ) && 'web' === $request['args']['origin'] );
			if ( ! in_array( $op, self::HOUSEKEEPING, true ) && ! $by_web ) {
				( new Settings() )->remember( 'ai_seen', true );
			}
			return $result;
		} catch ( ApiError $error ) {
			$outcome = $error->error_code();
			throw $error;
		} catch ( \Throwable $error ) {
			$outcome = 'internal_error';
			throw new ApiError( 'internal_error', 500, 'The site could not finish the operation.' );
		} finally {
			( new AuditLog() )->record( $op, $context->target_id, $outcome );
		}
	}

	/**
	 * @param string $body Raw body.
	 * @return array{op: string, args: array}
	 * @throws ApiError When the body is not {"op": "...", "args": {...}}.
	 */
	private function parse( $body ) {
		$data  = json_decode( $body, true );
		$valid = is_array( $data ) && isset( $data['op'] ) && is_string( $data['op'] ) && ! array_diff( array_keys( $data ), array( 'op', 'args' ) );
		$args  = $valid && isset( $data['args'] ) ? $data['args'] : array();
		$list  = is_array( $args ) && array() !== $args && array_keys( $args ) === range( 0, count( $args ) - 1 );
		if ( ! $valid || ! is_array( $args ) || $list ) {
			throw ApiError::invalid( 'Body must be {"op": "...", "args": {...}}.' );
		}
		return array(
			'op'   => $data['op'],
			'args' => $args,
		);
	}

	/**
	 * @param int $admin_id Connecting admin.
	 * @throws ApiError When that account is gone or no longer an administrator.
	 */
	private function require_admin( $admin_id ) {
		if ( ! get_userdata( $admin_id ) || ! user_can( $admin_id, 'manage_options' ) ) {
			throw ApiError::not_allowed( 'The administrator who connected this site can no longer manage it.' );
		}
	}
}
