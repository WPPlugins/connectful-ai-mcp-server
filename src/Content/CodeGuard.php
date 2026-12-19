<?php
/**
 * Keeps new code out of everything the assistant writes.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Content;

use Connectful\Connector\Data\Target;
use Connectful\Connector\Data\TypeCheck;
use Connectful\Connector\Rest\ApiError;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The WordPress.org edition never adds or changes code. wp_kses_post cleans HTML, but some text carries code past
 * it, and every such item is collected here:
 *
 * - shortcodes that print raw HTML, JavaScript, CSS or PHP (WPBakery's raw blocks, Divi's code module, snippet
 *   plugins), each as a whole: tag, attributes, body and closing tag;
 * - code attributes of any shortcode or block (custom_css_*, css, custom_onclick_code, event handlers, script links)
 *   and CSS values that would end their declaration;
 * - in page builder data: every string under a code key, every string with markup kses would remove, and every
 *   switch under a code key that is on, each with the key path and the type of the element it belongs to;
 * - references that print another stored item in place (a synced pattern, a builder template or global module) when
 *   that item holds code.
 *
 * Text is read as it is and decoded (entities, URL encoding, JSON). The new value may hold an item only as many
 * times as the stored value holds the same item: code the administrator added stays exactly as it is, may be
 * removed, and is never edited, copied, moved to another key or element type, or pulled into another item. Every
 * check fails closed. All of it applies when TypeCheck::REFUSE_CODE is on.
 */
class CodeGuard {

	/** Shortcodes whose content or attributes are printed or run as code. */
	const SHORTCODES = array(
		'vc_raw_html',
		'vc_raw_js',
		'et_pb_code',
		'et_pb_fullwidth_code',
		'wpcode',
		'sc',
		'xyz-ips',
		'xyz-ihs',
		'xyz-ics',
		'insert_php',
		'php',
		'raw',
		'iframe',
	);

	/** Words of a shortcode name that make it code (custom_css, insert_php, js_snippet, raw_html, code_block). */
	const SHORTCODE_WORDS = array( 'css', 'scss', 'less', 'js', 'javascript', 'jquery', 'script', 'scripts', 'php', 'code', 'html', 'raw', 'exec', 'execute', 'eval', 'snippet', 'snippets', 'style', 'styles', 'iframe' );

	/**
	 * Words of a key whose number may be the id of a stored item printed in place (ref, template_id,
	 * loop_template_id, popup_id, saved_section, global_module, library_id, layout).
	 */
	const REFERENCE_WORDS = array( 'ref', 'template', 'templates', 'layout', 'layouts', 'library', 'popup', 'saved', 'global', 'reusable', 'pattern' );

	/** Words that name a stored item only together with "id" (section_id, module_id, part_id, block_id). */
	const REFERENCE_ID_WORDS = array( 'section', 'module', 'part', 'block' );

	/** Shortcodes whose id attribute prints a stored template or layout in place. */
	const REFERENCE_SHORTCODES = array( 'elementor-template', 'fl_builder_insert_layout' );

	/** Keys that name the type of a builder element (Elementor, Bricks, Oxygen, SeedProd, Themify, Beaver, Breakdance). */
	const TYPE_KEYS = array( 'widgetType', 'elType', 'name', 'type', 'mod_name' );

	/** Decoding rounds for entity- or URL-encoded text (Elementor dynamic tags keep URL-encoded JSON). */
	const DECODE_ROUNDS = 3;

	/** Deepest nesting of shortcodes, blocks or data that is read; deeper text is refused. */
	const MAX_DEPTH = 64;

	/** HTML event handler attribute names (onclick, onload, onmouseover...). */
	const EVENT = '/^on(?:abort|after\w*|animation\w*|auxclick|before\w*|begin|blur|cancel|canplay\w*|change|click|close|contextmenu|copy|cut|dblclick|drag\w*|drop|end|ended|error|focus\w*|hashchange|input|invalid|key\w*|load\w*|message|mouse\w*|paste|pause|play\w*|pointer\w*|popstate|repeat|reset|resize|scroll\w*|search|select\w*|show|submit|toggle|touch\w*|transition\w*|unload|wheel)$/i';

	/** @var bool A check could not finish (regular expression limit, nesting): the text cannot be proven free of code. */
	private static $unreadable = false;

	/** @var bool Reading a referenced item: its own references are not followed. */
	private static $following = false;

	/** @var array<int,bool> Whether a referenced item holds code, per request. */
	private static $holds = array();

	/**
	 * For text: post content, excerpts, titles, media text, menu labels, SEO fields, settings.
	 *
	 * @param string $value New text (already cleaned).
	 * @param string $old   Stored text ('' for a new one).
	 * @param string $field Field name, for the error.
	 * @throws ApiError invalid_value when the new text adds or changes code.
	 */
	public static function demand( $value, $old, $field ) {
		if ( ! TypeCheck::REFUSE_CODE ) {
			return;
		}
		self::$unreadable = false;
		$new              = self::in_text( (string) $value );
		self::refuse_unreadable( $field );
		self::refuse( self::added( $new, self::in_text( (string) $old ) ), $field );
	}

	/**
	 * For structured data (page builder trees): every value at any depth, and JSON held in strings.
	 *
	 * @param mixed  $value New value.
	 * @param mixed  $old   Stored value (null when absent).
	 * @param string $field Field name, for the error.
	 * @throws ApiError invalid_value when the new value adds or changes code.
	 */
	public static function demand_tree( $value, $old, $field ) {
		if ( ! TypeCheck::REFUSE_CODE ) {
			return;
		}
		$new              = array();
		$stored           = array();
		self::$unreadable = false;
		self::walk_tree( $value, $new, 0, '', '' );
		self::refuse_unreadable( $field );
		self::walk_tree( $old, $stored, 0, '', '' );
		self::refuse( self::added( $new, $stored ), $field );
	}

	/**
	 * Whole shortcodes of a text, outermost only, with their offsets. Sanitizer keeps the ones the stored text
	 * already has byte for byte, so kses never alters code it may not change, and takes the tags it may keep only
	 * from outside every shortcode.
	 *
	 * @param string $text      Text.
	 * @param bool   $code_only Only code shortcodes.
	 * @return array<int,array{0: int, 1: string}> Start offset and bytes, in order, not overlapping.
	 * @throws ApiError invalid_value when the text could not be read completely (fails closed).
	 */
	public static function spans( $text, $code_only ) {
		$text             = (string) $text;
		$before           = self::$unreadable;
		self::$unreadable = false;
		$names            = self::names( $text );
		if ( $code_only ) {
			$names = array_values( array_filter( $names, array( __CLASS__, 'is_code_name' ) ) );
		}
		$result = $names ? preg_match_all( '/' . get_shortcode_regex( $names ) . '/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) : 0;
		if ( false === $result || self::$unreadable ) {
			self::$unreadable = false;
			throw ApiError::value( 'content', 'This text is too complex to check for code, so it was not saved. Send simpler text.' );
		}
		self::$unreadable = $before;
		$spans            = array();
		foreach ( $result ? $matches : array() as $match ) {
			$spans[] = array( $match[0][1], $match[0][0] );
		}
		return $spans;
	}

	/**
	 * @param string $name Shortcode name.
	 * @return bool Whether it prints or runs code.
	 */
	public static function is_code_name( $name ) {
		$name = strtolower( (string) $name );
		if ( in_array( $name, self::SHORTCODES, true ) ) {
			return true;
		}
		$words = preg_split( '/[^a-z0-9]+/', $name, -1, PREG_SPLIT_NO_EMPTY );
		return (bool) array_intersect( (array) $words, self::SHORTCODE_WORDS );
	}

	/**
	 * Fails closed: text no check could read completely is never written.
	 *
	 * @param string $field Field name.
	 * @throws ApiError invalid_value when a check could not finish.
	 */
	private static function refuse_unreadable( $field ) {
		if ( self::$unreadable ) {
			self::$unreadable = false;
			throw ApiError::value( esc_html( $field ), 'This text is too complex to check for code, so it was not saved. Send simpler text.' );
		}
	}

	/**
	 * @param string[] $added Labels of new code.
	 * @param string   $field Field name.
	 * @throws ApiError invalid_value when there is any.
	 */
	private static function refuse( array $added, $field ) {
		if ( $added ) {
			throw ApiError::value( esc_html( $field ), esc_html( 'Code is never added or changed by this plugin: ' . implode( ', ', array_slice( array_unique( $added ), 0, 5 ) ) . '. Code already in the item can only stay exactly as it is or be removed. Use the WordPress editor for code.' ) );
		}
	}

	/**
	 * @param array<string,int> $new What the new value holds.
	 * @param array<string,int> $old What the stored value holds.
	 * @return string[] Labels of what the new value has more of.
	 */
	private static function added( array $new, array $old ) {
		$added = array();
		foreach ( $new as $key => $count ) {
			if ( $count > ( isset( $old[ $key ] ) ? $old[ $key ] : 0 ) ) {
				$added[] = strtok( $key, "\n" );
			}
		}
		return $added;
	}

	/**
	 * @param string $text Text.
	 * @return array<string,int> Code items to count.
	 */
	private static function in_text( $text ) {
		$found = array();
		self::scan_string( $text, $found, 0 );
		self::block_code( $text, $found );
		return $found;
	}

	/**
	 * Builder data: values are identified by their keys below the nearest element and by that element's type, so a
	 * value never counts as present for another key or another kind of element.
	 *
	 * @param mixed             $value   Any value.
	 * @param array<string,int> $found   Collected code items.
	 * @param int               $depth   Nesting.
	 * @param string            $keys    Dotted keys below the nearest element (list positions left out).
	 * @param string            $element Type of the nearest element.
	 */
	private static function walk_tree( $value, array &$found, $depth, $keys, $element ) {
		if ( $depth > self::MAX_DEPTH ) {
			self::$unreadable = true;
			return;
		}
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		if ( is_array( $value ) ) {
			$type = self::element_type( $value );
			if ( '' !== $type ) {
				$element = $type;
				$keys    = '';
			}
			foreach ( $value as $key => $item ) {
				$child = is_int( $key ) || ctype_digit( (string) $key ) ? $keys : ( '' === $keys ? (string) $key : $keys . '.' . $key );
				self::walk_tree( $item, $found, $depth + 1, $child, $element );
			}
			return;
		}
		$where = $element . ' ' . $keys;
		$last  = (string) substr( strrchr( '.' . $keys, '.' ), 1 );
		if ( is_string( $value ) && '' !== $value ) {
			if ( TypeCheck::code_path( $keys ) ) {
				self::count( $found, 'code value at ' . $where . "\n" . $value );
			}
			if ( false !== strpos( $value, '<' ) && wp_kses_post( $value ) !== $value ) {
				self::count( $found, 'markup at ' . $where . "\n" . $value );
			}
			if ( self::runs_script( $last, $value ) ) {
				self::count( $found, 'script link at ' . $where . "\n" . $value );
			}
			if ( TypeCheck::css_value_key( $keys ) && TypeCheck::css_unsafe( $value, 'style' === strtolower( $last ) ) ) {
				self::count( $found, 'CSS of its own at ' . $where . "\n" . $value );
			}
			self::reference( $last, $value, $found );
			self::scan_string( $value, $found, $depth );
		} elseif ( ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) && $value && TypeCheck::code_path( $keys ) ) {
			self::count( $found, 'code switch at ' . $where . "\n" . wp_json_encode( $value ) );
		} elseif ( is_int( $value ) ) {
			self::reference( $last, $value, $found );
		}
	}

	/**
	 * @param array $node A node of builder data.
	 * @return string Its element type, '' when it is not an element.
	 */
	private static function element_type( array $node ) {
		$parts = array();
		foreach ( array( 'widgetType', 'elType', 'mod_name' ) as $key ) {
			if ( isset( $node[ $key ] ) && is_string( $node[ $key ] ) ) {
				$parts[] = $key . '=' . $node[ $key ];
			}
		}
		if ( isset( $node['id'] ) || isset( $node['settings'] ) || isset( $node['node'] ) ) {
			foreach ( array( 'name', 'type' ) as $key ) {
				if ( isset( $node[ $key ] ) && is_string( $node[ $key ] ) ) {
					$parts[] = $key . '=' . $node[ $key ];
				}
			}
			foreach ( array( 'settings', 'data' ) as $inner ) {
				$sub = isset( $node[ $inner ] ) ? $node[ $inner ] : null;
				if ( is_object( $sub ) ) {
					$sub = get_object_vars( $sub );
				}
				if ( is_array( $sub ) && isset( $sub['type'] ) && is_string( $sub['type'] ) ) {
					$parts[] = $inner . '.type=' . $sub['type'];
				}
			}
		}
		if ( isset( $node['panels_info']['class'] ) && is_string( $node['panels_info']['class'] ) ) {
			$parts[] = 'class=' . $node['panels_info']['class'];
		}
		return $parts ? '<' . implode( ',', $parts ) . '>' : '';
	}

	/**
	 * Every code item of one string, read as it is and decoded (entities, URL encoding, JSON). A string counts
	 * each item at most as often as its most telling reading shows it, so a change elsewhere in the text cannot make
	 * an unchanged item look added.
	 *
	 * @param string            $text  String.
	 * @param array<string,int> $found Collected code items.
	 * @param int               $depth Nesting.
	 */
	private static function scan_string( $text, array &$found, $depth ) {
		$best = array();
		foreach ( self::readings( $text ) as $reading ) {
			$here = array();
			self::shortcodes( $reading, $here, $depth );
			$trimmed = ltrim( $reading );
			if ( '' !== $trimmed && ( '{' === $trimmed[0] || '[' === $trimmed[0] ) ) {
				$decoded = json_decode( $reading, true );
				if ( is_array( $decoded ) ) {
					self::walk_tree( $decoded, $here, $depth + 1, '', '' );
				}
			}
			foreach ( $here as $key => $count ) {
				$best[ $key ] = max( isset( $best[ $key ] ) ? $best[ $key ] : 0, $count );
			}
		}
		foreach ( $best as $key => $count ) {
			$found[ $key ] = ( isset( $found[ $key ] ) ? $found[ $key ] : 0 ) + $count;
		}
	}

	/**
	 * @param string $text Text.
	 * @return string[] The text and its decoded forms, each once.
	 */
	private static function readings( $text ) {
		$readings = array( $text );
		$current  = $text;
		for ( $i = 0; $i < self::DECODE_ROUNDS; $i++ ) {
			$next = rawurldecode( html_entity_decode( $current, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			if ( $next === $current ) {
				break;
			}
			$readings[] = $next;
			$current    = $next;
		}
		return $readings;
	}

	/**
	 * @param string $text Text.
	 * @return string[] Names of everything that looks like a shortcode tag.
	 */
	private static function names( $text ) {
		if ( false === strpos( $text, '[' ) ) {
			return array();
		}
		$result = preg_match_all( '/\[\[?\s*\/?\s*([^\s\[\]\/<>&="\'\x00-\x1f]+)/', $text, $matches );
		if ( false === $result ) {
			self::$unreadable = true;
		}
		return $result ? array_values( array_unique( $matches[1] ) ) : array();
	}

	/**
	 * @param string $name  Key or attribute name.
	 * @param string $value Value.
	 * @return bool Whether it is code: a code key, an event handler, a link that runs script, or a CSS value that
	 *              would end its declaration.
	 */
	private static function is_code_attribute( $name, $value ) {
		$name = (string) $name;
		return TypeCheck::code_path( $name ) || preg_match( self::EVENT, $name ) || self::runs_script( $name, $value )
			|| ( TypeCheck::css_value_key( $name ) && TypeCheck::css_unsafe( $value, 'style' === strtolower( $name ) ) );
	}

	/**
	 * A javascript:, vbscript: or livescript: link (anywhere in a link value, as in WPBakery's url:...|title:...
	 * format); a data: URL that is not an image under a link key. Plain text such as "Data: 2026" under a label key is
	 * text.
	 *
	 * @param string $name  Key or attribute name.
	 * @param string $value Value.
	 * @return bool
	 */
	private static function runs_script( $name, $value ) {
		$link  = (bool) preg_match( '/url|href|link|src|action|source/i', (string) $name );
		$probe = strtolower( (string) preg_replace( '/[\x00-\x20]+/', '', rawurldecode( html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) );
		if ( TypeCheck::script_url( $value ) ) {
			return 0 !== strpos( $probe, 'data:' ) || $link;
		}
		return $link && (bool) preg_match( '/(?:java|vb|live)script:/', $probe );
	}

	/**
	 * A reference that prints another stored item in place counts as code when that item holds code.
	 *
	 * @param string            $key   Key or attribute name.
	 * @param mixed             $value Value.
	 * @param array<string,int> $found Collected code items.
	 */
	private static function reference( $key, $value, array &$found ) {
		$words = array_map( 'strtolower', (array) preg_split( '/[^A-Za-z0-9]+|(?<=[a-z0-9])(?=[A-Z])/', (string) $key, -1, PREG_SPLIT_NO_EMPTY ) );
		$named = array_intersect( $words, self::REFERENCE_WORDS ) || ( in_array( 'id', $words, true ) && array_intersect( $words, self::REFERENCE_ID_WORDS ) );
		if ( self::$following || ! $named ) {
			return;
		}
		if ( ! is_int( $value ) && ! ( is_string( $value ) && ctype_digit( $value ) ) ) {
			return;
		}
		$id = (int) $value;
		if ( $id > 0 && self::holds_code( $id ) ) {
			self::count( $found, 'item ' . $id . ' (holds code), placed by reference' . "\n" . $id );
		}
	}

	/**
	 * @param int $id Post id.
	 * @return bool Whether the item holds code in its content or builder data.
	 */
	private static function holds_code( $id ) {
		if ( isset( self::$holds[ $id ] ) ) {
			return self::$holds[ $id ];
		}
		self::$holds[ $id ] = false;
		$post               = get_post( $id );
		if ( ! $post instanceof \WP_Post ) {
			return false;
		}
		$unreadable       = self::$unreadable;
		self::$unreadable = false;
		self::$following  = true;
		$content          = (string) $post->post_content;
		$holds           = (bool) self::in_text( $content ) || ( false !== strpos( $content, '<' ) && wp_kses_post( $content ) !== $content );
		foreach ( $holds ? array() : Target::BUILDER_KEYS as $key ) {
			$data = Target::SEEDPROD === $key ? (string) $post->post_content_filtered : get_post_meta( $id, $key, true );
			if ( is_string( $data ) ) {
				$decoded = '' === $data ? null : Target::decode_json( $data );
				$data    = null === $decoded ? $data : $decoded;
			}
			if ( '' === $data || null === $data ) {
				continue;
			}
			$tree = array();
			self::walk_tree( $data, $tree, 0, '', '' );
			if ( $tree ) {
				$holds = true;
				break;
			}
		}
		// An item no check could read completely counts as holding code.
		$holds              = $holds || self::$unreadable;
		self::$following    = false;
		self::$unreadable   = $unreadable;
		self::$holds[ $id ] = $holds;
		return $holds;
	}

	/**
	 * A template part block prints the part's content in place: it counts as code when that content holds code.
	 *
	 * @param array             $attrs Block attributes (slug, theme).
	 * @param array<string,int> $found Collected code items.
	 */
	private static function template_part( array $attrs, array &$found ) {
		if ( self::$following || ! isset( $attrs['slug'] ) || ! is_string( $attrs['slug'] ) || ! function_exists( 'get_block_template' ) ) {
			return;
		}
		$theme = isset( $attrs['theme'] ) && is_string( $attrs['theme'] ) ? $attrs['theme'] : get_stylesheet();
		$part  = get_block_template( $theme . '//' . $attrs['slug'], 'wp_template_part' );
		if ( ! $part || ! is_string( $part->content ) ) {
			return;
		}
		$unreadable       = self::$unreadable;
		self::$unreadable = false;
		self::$following  = true;
		$holds            = (bool) self::in_text( $part->content ) || ( false !== strpos( $part->content, '<' ) && wp_kses_post( $part->content ) !== $part->content ) || self::$unreadable;
		self::$following  = false;
		self::$unreadable = $unreadable;
		if ( $holds ) {
			self::count( $found, 'template part ' . $theme . '//' . $attrs['slug'] . ' (holds code), placed by reference' . "\n" . $attrs['slug'] );
		}
	}

	/**
	 * Code shortcodes as a whole (tag, attributes, body and closing tag), their opening tags in any spacing, and
	 * code attributes and references of every shortcode, nested ones included.
	 *
	 * @param string            $text  Text.
	 * @param array<string,int> $found Collected code items.
	 * @param int               $depth Nesting.
	 */
	private static function shortcodes( $text, array &$found, $depth ) {
		$names = self::names( $text );
		if ( ! $names ) {
			return;
		}
		$code = array_values( array_filter( $names, array( __CLASS__, 'is_code_name' ) ) );
		if ( $code ) {
			$result           = preg_match_all( '/\[\s*([^\s\[\]\/<>&="\'\x00-\x1f]+)([^\]]*)\]/', $text, $tags, PREG_SET_ORDER );
			self::$unreadable = self::$unreadable || false === $result;
			foreach ( $result ? $tags : array() as $tag ) {
				if ( self::is_code_name( $tag[1] ) ) {
					self::count( $found, '[' . strtolower( $tag[1] ) . "] opening tag\n" . $tag[2] );
				}
			}
			$result           = preg_match_all( '/' . get_shortcode_regex( $code ) . '/', $text, $wholes, PREG_SET_ORDER );
			self::$unreadable = self::$unreadable || false === $result;
			foreach ( $result ? $wholes : array() as $whole ) {
				self::count( $found, '[' . strtolower( $whole[2] ) . "]\n" . $whole[0] );
			}
		}
		self::attributes( $text, $names, $found, $depth );
	}

	/**
	 * @param string            $text  Text.
	 * @param string[]          $names Shortcode names in it.
	 * @param array<string,int> $found Collected code items.
	 * @param int               $depth Nesting.
	 */
	private static function attributes( $text, array $names, array &$found, $depth ) {
		if ( $depth > self::MAX_DEPTH ) {
			self::$unreadable = true;
			return;
		}
		$result = preg_match_all( '/' . get_shortcode_regex( $names ) . '/', $text, $matches, PREG_SET_ORDER );
		if ( false === $result ) {
			self::$unreadable = true;
		}
		foreach ( $result ? $matches : array() as $match ) {
			$tag        = strtolower( $match[2] );
			$attributes = shortcode_parse_atts( $match[3] );
			foreach ( is_array( $attributes ) ? $attributes : array() as $name => $value ) {
				if ( ! is_string( $value ) || '' === trim( $value ) ) {
					continue;
				}
				if ( is_string( $name ) && self::is_code_attribute( $name, $value ) ) {
					self::count( $found, '[' . $tag . ' ' . $name . "]\n" . $value );
				} elseif ( is_int( $name ) && self::runs_script( 'link', $value ) ) {
					self::count( $found, '[' . $tag . "] link\n" . $value );
				}
				if ( is_string( $name ) && 'slug' === $name && in_array( $tag, self::REFERENCE_SHORTCODES, true ) ) {
					$named = get_posts(
						array(
							'name'             => sanitize_title( $value ),
							'post_type'        => array( 'fl-builder-template', 'elementor_library', 'wp_block' ),
							'post_status'      => 'any',
							'posts_per_page'   => 5,
							'fields'           => 'ids',
							'suppress_filters' => true,
						)
					);
					foreach ( $named as $named_id ) {
						self::reference( 'ref', (int) $named_id, $found );
					}
				} elseif ( is_string( $name ) ) {
					self::reference( 'id' === $name && in_array( $tag, self::REFERENCE_SHORTCODES, true ) ? 'ref' : $name, $value, $found );
				}
			}
			if ( isset( $match[5] ) && '' !== $match[5] ) {
				$inner = self::names( $match[5] );
				if ( $inner ) {
					self::attributes( $match[5], $inner, $found, $depth + 1 );
				}
			}
		}
	}

	/**
	 * @param string $content Post content.
	 * @param array  $found   Collected code items.
	 */
	private static function block_code( $content, array &$found ) {
		if ( false === strpos( $content, '<!-- wp:' ) ) {
			return;
		}
		self::walk_blocks( parse_blocks( $content ), $found, 0 );
	}

	/**
	 * @param array[]           $blocks Parsed blocks.
	 * @param array<string,int> $found  Collected code items.
	 * @param int               $depth  Nesting.
	 */
	private static function walk_blocks( array $blocks, array &$found, $depth ) {
		if ( $depth > self::MAX_DEPTH ) {
			self::$unreadable = true;
			return;
		}
		foreach ( $blocks as $block ) {
			if ( ! empty( $block['blockName'] ) && ! empty( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
				self::walk_attrs( $block['blockName'], $block['attrs'], 'attrs', $found, 0 );
				if ( 'core/template-part' === $block['blockName'] ) {
					self::template_part( $block['attrs'], $found );
				}
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				self::walk_blocks( $block['innerBlocks'], $found, $depth + 1 );
			}
		}
	}

	/**
	 * Block attributes as parsed (JSON escapes such as [ already decoded): values under a code key, event
	 * handlers, script links, CSS values that would end their declaration, references, and shortcodes in any string.
	 *
	 * @param string            $name  Block name.
	 * @param mixed             $value Attribute value.
	 * @param string            $path  Its path.
	 * @param array<string,int> $found Collected code items.
	 * @param int               $depth Nesting.
	 */
	private static function walk_attrs( $name, $value, $path, array &$found, $depth ) {
		if ( $depth > self::MAX_DEPTH ) {
			self::$unreadable = true;
			return;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				self::walk_attrs( $name, $item, $path . '.' . $key, $found, $depth + 1 );
			}
			return;
		}
		$key = (string) substr( strrchr( $path, '.' ), 1 );
		if ( is_int( $value ) ) {
			self::reference( $key, $value, $found );
			return;
		}
		if ( ! is_string( $value ) || '' === $value ) {
			return;
		}
		$css = TypeCheck::css_value_key( $path ) && TypeCheck::css_unsafe( $value, 'style' === strtolower( $key ) );
		if ( TypeCheck::code_path( $path ) || preg_match( self::EVENT, $key ) || self::runs_script( $key, $value ) || $css ) {
			self::count( $found, $name . ' ' . substr( $path, 6 ) . "\n" . $value );
		}
		self::reference( $key, $value, $found );
		self::scan_string( $value, $found, $depth + 1 );
	}

	/**
	 * @param array<string,int> $found Collected code items.
	 * @param string            $key   Item.
	 */
	private static function count( array &$found, $key ) {
		$found[ $key ] = isset( $found[ $key ] ) ? $found[ $key ] + 1 : 1;
	}
}
