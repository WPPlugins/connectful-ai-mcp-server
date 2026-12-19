<?php
/**
 * Where a typed read or write lands: component, location, area and stored value.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Data;

use Connectful\Connector\Content\Access;
use Connectful\Connector\Content\Builders;
use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Security\DenyList;
use Connectful\Connector\Write\State;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every name here comes from the request and is only ever used as data: an option name, a meta key, a theme mod
 * name, a post field from a fixed list or a route checked against a deny list. Never as code.
 */
class Target {

	// This edition edits page builder data (Elementor, Beaver Builder, Bricks, SeedProd and the like).
	const KINDS   = array( 'builder_data' );
	const DRIVERS = array(
		'builder_data' => 'builder_save',
	);
	const ALL_DRIVERS = array( 'builder_save', 'none' );
	const ON_POST     = array( 'builder_data' );

	/** Builder data is only the builders' own keys; anything else is post meta. */
	const BUILDER_KEYS = array(
		'_elementor_data',
		'_elementor_page_settings',
		'_et_pb_page_layout',
		'_et_pb_side_nav',
		'_fl_builder_data',
		'_fl_builder_data_settings',
		'_fl_builder_draft',
		'_fl_builder_draft_settings',
		'_bricks_page_content_2',
		'_bricks_page_header_2',
		'_bricks_page_footer_2',
		'_bricks_page_settings',
		'_breakdance_data',
		'ct_builder_json',
		'_ct_builder_json',
		'ct_builder_shortcodes',
		'panels_data',
		'_themify_builder_settings_json',
		'brizy',
		self::SEEDPROD,
	);

	/**
	 * Builder data that keeps code as encoded text no check can read: Oxygen's shortcode text (its code blocks
	 * hold base64 PHP and JavaScript) and Brizy's base64 editor data. Read only in this edition.
	 */
	const OPAQUE_KEYS = array( 'ct_builder_shortcodes', 'brizy' );

	/** SeedProd's layout: the JSON in post_content_filtered, never a meta key. */
	const SEEDPROD = 'seedprod';

	/** @var array */
	public $component;

	/** @var array */
	public $location;

	/** @var string */
	public $kind;

	/** @var string */
	public $name;

	/** @var \WP_Post|null */
	public $post;

	/** @var array|null Validated type, when sent. */
	public $type;

	/** @var bool Builder data stored as a JSON string. */
	public $json = false;

	/** @var bool Builder data stored as a PHP structure (kept one on write). */
	public $native = false;

	/** @var bool Breakdance's inner tree_json_string was read as a tree. */
	public $wrapped = false;

	/**
	 * The cheap part: enough to know the area. Used by scope() before permissions are checked.
	 *
	 * @param array $args Raw args.
	 * @return array{0: string, 1: \WP_Post|null} Area and the post for post locations.
	 * @throws ApiError invalid_request or not_found.
	 */
	public static function area_of( array $args ) {
		$location  = isset( $args['location'] ) && is_array( $args['location'] ) ? $args['location'] : array();
		$component = isset( $args['component'] ) && is_array( $args['component'] ) ? $args['component'] : array();
		$kind      = isset( $location['kind'] ) ? $location['kind'] : null;
		$owner     = isset( $component['kind'] ) ? $component['kind'] : null;
		if ( ! in_array( $kind, self::KINDS, true ) || ! in_array( $owner, array( 'plugin', 'theme' ), true ) ) {
			throw ApiError::invalid( 'Bad argument: component or location.' );
		}
		$post = null;
		if ( in_array( $kind, self::ON_POST, true ) ) {
			if ( ! isset( $args['post_id'] ) || ! is_int( $args['post_id'] ) || $args['post_id'] < 1 ) {
				throw ApiError::invalid( 'This location needs post_id.' );
			}
			$post = Access::find( $args['post_id'] );
		} elseif ( array_key_exists( 'post_id', $args ) ) {
			throw ApiError::invalid( 'post_id is only for post locations.' );
		}
		return array( 'appearance', $post );
	}

	/**
	 * Full check of component and location.
	 *
	 * @param array $args     Raw args (component, location, post_id).
	 * @param bool  $write    Whether type and write are required.
	 * @param int   $admin_id Connecting admin.
	 * @return Target
	 * @throws ApiError On any problem.
	 */
	public static function resolve( array $args, $write, $admin_id ) {
		list( , $post )    = self::area_of( $args );
		$target            = new self();
		$target->component = self::component( $args['component'] );
		$target->post      = $post;
		$location          = $args['location'];
		if ( array_diff( array_keys( $location ), array( 'kind', 'name', 'post_type', 'type', 'write' ) ) ) {
			throw ApiError::invalid( 'Unknown key in location.' );
		}
		$target->kind = $location['kind'];
		$target->name = isset( $location['name'] ) && is_string( $location['name'] ) ? $location['name'] : '';
		self::check_name( $target->kind, $target->name );
		if ( $post ) {
			if ( isset( $location['post_type'] ) && $location['post_type'] !== $post->post_type ) {
				throw ApiError::invalid( 'location.post_type does not match the post.' );
			}
			if ( ! user_can( $admin_id, 'edit_post', $post->ID ) ) {
				throw ApiError::not_allowed( 'The administrator who connected the site cannot edit this item.' );
			}
		}
		if ( isset( $location['type'] ) ) {
			( new TypeCheck() )->schema( $location['type'] );
			$target->type = $location['type'];
		}
		if ( isset( $location['write'] ) || $write ) {
			self::check_write( $target->kind, isset( $location['write'] ) ? $location['write'] : null );
		}
		if ( $write && ! $target->type ) {
			throw ApiError::invalid( 'A write needs location.type.' );
		}
		if ( $write && 'builder_data' === $target->kind && in_array( $target->name, self::OPAQUE_KEYS, true ) ) {
			throw ApiError::unsupported( 'This builder data holds encoded code and is read only.' );
		}
		$target->location = $location;
		if ( self::SEEDPROD === $target->name && 'builder_data' === $target->kind && ! Builders::is_seedprod( $post ) ) {
			throw ApiError::invalid( 'This item is not built with SeedProd.' );
		}
		$target->check_exact_name();
		return $target;
	}

	/**
	 * Areas the location also touches besides the one scope() reported. A theme's option is a site option too;
	 * builder data is the content of its post.
	 *
	 * @return string[]
	 */
	public function extra_areas() {
		if ( 'builder_data' === $this->kind ) {
			return array( Access::area( $this->post->post_type ) );
		}
		return array();
	}

	/**
	 * A stored row whose name equals the requested one only under the database collation is another row.
	 *
	 * @throws ApiError not_allowed in that case.
	 */
	private function check_exact_name() {
		global $wpdb;
		if ( 'builder_data' === $this->kind && self::SEEDPROD !== $this->name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact-name check.
			$names = $wpdb->get_col( $wpdb->prepare( "SELECT meta_key FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $this->post->ID, $this->name ) );
		} else {
			return;
		}
		foreach ( (array) $names as $stored ) {
			if ( $stored !== $this->name ) {
				throw ApiError::not_allowed( 'A stored name differs from the requested one only in case or accents.' );
			}
		}
	}


	/**
	 * @param mixed $component {kind, slug, version}.
	 * @return array
	 * @throws ApiError not_found when not installed, stale when another version is.
	 */
	private static function component( $component ) {
		if ( ! is_array( $component ) || array_diff( array_keys( $component ), array( 'kind', 'slug', 'version' ) ) || ! isset( $component['slug'], $component['version'] )
			|| ! is_string( $component['slug'] ) || ! preg_match( '/^[A-Za-z0-9_.-]{1,80}\z/', $component['slug'] )
			|| ! is_string( $component['version'] ) || ! preg_match( '/^[0-9A-Za-z.+_-]{0,32}\z/', $component['version'] ) ) {
			throw ApiError::invalid( 'Bad argument: component.' );
		}
		$installed = 'theme' === $component['kind'] ? self::theme_version( $component['slug'] ) : self::plugin_version( $component['slug'] );
		if ( null === $installed ) {
			throw ApiError::not_found();
		}
		if ( (string) $installed !== $component['version'] ) {
			throw new ApiError( 'stale', 409, esc_html( 'The installed version is ' . $installed . ', not ' . $component['version'] . '. Use the schema of the installed version.' ) );
		}
		return $component;
	}

	/**
	 * @param string $slug Plugin folder, or file name without .php.
	 * @return string|null
	 */
	private static function plugin_version( $slug ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( get_plugins() as $file => $data ) {
			$folder = dirname( $file );
			$key    = '.' === $folder ? basename( $file, '.php' ) : $folder;
			if ( $key === $slug ) {
				return (string) $data['Version'];
			}
		}
		return null;
	}

	/**
	 * @param string $slug Theme folder.
	 * @return string|null
	 */
	private static function theme_version( $slug ) {
		$theme = wp_get_theme( $slug );
		return $theme->exists() ? (string) $theme->get( 'Version' ) : null;
	}

	/**
	 * @param string $kind Location kind.
	 * @param string $name Location name.
	 * @throws ApiError When malformed or on the deny list.
	 */
	private static function check_name( $kind, $name ) {
		if ( '' === $name || strlen( $name ) > 255 || preg_match( '/\s/', $name ) ) {
			throw ApiError::invalid( 'Bad argument: location.name.' );
		}
		if ( 'builder_data' === $kind && ! DenyList::plain_name( $name ) ) {
			// The database compares names without case or accents, so only plain ASCII names are taken.
			throw ApiError::invalid( 'location.name must be ASCII letters, digits and _ . : - (at most 191).' );
		}
		if ( 'builder_data' === $kind && ! in_array( $name, self::BUILDER_KEYS, true ) ) {
			throw ApiError::invalid( 'This is not builder data this plugin knows.' );
		}
		$denied = DenyList::meta( $name );
		if ( $denied ) {
			throw ApiError::not_allowed( 'The assistant can never read or change this location.' );
		}
	}

	/**
	 * @param string $kind  Location kind.
	 * @param mixed  $write {driver, effects?}.
	 * @throws ApiError invalid_request when missing, none or not the driver of this kind.
	 */
	private static function check_write( $kind, $write ) {
		if ( ! is_array( $write ) || ! isset( $write['driver'] ) || array_diff( array_keys( $write ), array( 'driver', 'effects' ) ) || ! in_array( $write['driver'], self::ALL_DRIVERS, true ) ) {
			throw ApiError::invalid( 'Bad argument: location.write.' );
		}
		if ( self::DRIVERS[ $kind ] !== $write['driver'] ) {
			throw ApiError::invalid( esc_html( 'The driver ' . $write['driver'] . ' does not write a ' . $kind . ' location.' ) );
		}
		if ( isset( $write['effects'] ) ) {
			$effects = $write['effects'];
			if ( ! is_array( $effects ) || count( $effects ) > 10 || ( $effects && array_values( $effects ) !== $effects ) ) {
				throw ApiError::invalid( 'Bad argument: location.write.effects.' );
			}
			foreach ( $effects as $effect ) {
				if ( ! is_string( $effect ) || mb_strlen( $effect ) > 200 ) {
					throw ApiError::invalid( 'Bad argument: location.write.effects.' );
				}
			}
		}
	}

	/** @return array|null The State cell, null when the target has none. */
	public function cell() {
		switch ( $this->kind ) {
			case 'builder_data':
				if ( self::SEEDPROD === $this->name ) {
					return array(
						'k'     => 'post',
						'id'    => $this->post->ID,
						'field' => 'content_filtered',
					);
				}
				return array(
					'k'   => 'meta',
					'id'  => $this->post->ID,
					'key' => $this->name,
				);
		}
		return null;
	}

	/**
	 * @return array{exists: bool, value: mixed, raw: array|null} Value as the schema sees it (builder JSON decoded).
	 * @throws ApiError When the target cannot be read.
	 */
	public function current() {
		$cell = $this->cell();
		if ( ! $cell ) {
			return array(
				'exists' => false,
				'value'  => null,
				'raw'    => null,
			);
		}
		$snapshot = State::read( array( $cell ) )[0];
		$value    = $snapshot['value'];
		if ( 'builder_data' === $this->kind && is_string( $value ) ) {
			$decoded = self::decode_json( $value );
			if ( is_array( $decoded ) ) {
				$value      = $decoded;
				$this->json = true;
			}
		} elseif ( 'builder_data' === $this->kind && is_array( $value ) ) {
			$this->native = true;
		}
		if ( 'builder_data' === $this->kind ) {
			list( $value, $this->wrapped ) = BuilderSaves::unwrap( $this->name, $value );
		}
		return array(
			'exists' => (bool) $snapshot['exists'],
			'value'  => $value,
			'raw'    => $snapshot,
		);
	}

	/**
	 * @param array $current From current().
	 * @return string 64 hex.
	 */
	public static function revision( array $current ) {
		return hash( 'sha256', (string) wp_json_encode( array( $current['exists'], $current['value'] ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Builder data that was JSON text, or new builder data holding a structure, is stored as JSON text again.
	 * Data a builder keeps as a PHP structure (Bricks, Beaver, or any stored array) stays a structure.
	 *
	 * @param mixed $value Checked value.
	 * @param bool  $existed Whether a value was stored before.
	 * @return mixed
	 */
	public function encode( $value, $existed ) {
		if ( 'builder_data' === $this->kind && is_array( $value ) ) {
			if ( ( $existed && $this->native ) || BuilderSaves::native( $this->name ) ) {
				return $value;
			}
			if ( $this->wrapped ) {
				$value = BuilderSaves::wrap( $value );
			}
			// Encoded exactly once; State slashes it once more for update_post_meta.
			return (string) wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
		return $value;
	}

	/**
	 * JSON text to a structure. Text that was encoded twice (a JSON string holding JSON) is unwrapped once, so a
	 * page damaged that way reads as its tree again and is repaired by the next write.
	 *
	 * @param string $text Stored text.
	 * @return array|null
	 */
	public static function decode_json( $text ) {
		if ( ! preg_match( '/^\s*[\[{"]/', $text ) ) {
			return null;
		}
		$decoded = json_decode( $text, true );
		if ( is_string( $decoded ) && preg_match( '/^\s*[\[{]/', $decoded ) ) {
			$decoded = json_decode( $decoded, true );
		}
		return is_array( $decoded ) ? $decoded : null;
	}

	/** @return bool Whether Elementor's own document save is available for this location. */
	public function elementor_document() {
		return 'builder_data' === $this->kind && '_elementor_data' === $this->name && class_exists( '\Elementor\Plugin' )
			&& isset( \Elementor\Plugin::$instance->documents ) && is_object( \Elementor\Plugin::$instance->documents )
			&& method_exists( \Elementor\Plugin::$instance->documents, 'get' );
	}

	/** @return string Short history target. */
	public function label() {
		$labels = array(
			'builder_data' => 'builder ',
		);
		$label = $labels[ $this->kind ] . $this->name;
		return $this->post ? $this->post->post_type . ' ' . $this->post->ID . ' ' . $label : $label;
	}

	/**
	 * Hard-coded cache clears of known builders after their data changed. Nothing here comes from the request.
	 */
	public function after_builder_save() {
		if ( 'builder_data' !== $this->kind ) {
			return;
		}
		BuilderSaves::after( $this );
		if ( 0 !== strpos( $this->name, '_elementor' ) || ! class_exists( '\Elementor\Plugin' ) ) {
			return;
		}
		$elementor = \Elementor\Plugin::$instance;
		if ( isset( $elementor->files_manager ) && is_object( $elementor->files_manager ) && method_exists( $elementor->files_manager, 'clear_cache' ) ) {
			$elementor->files_manager->clear_cache();
		}
	}
}
