<?php
/**
 * The TypeScript-like types of contract v3: checks a schema, then values against it.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Data;

use Connectful\Connector\Rest\ApiError;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * T = boolean | number{integer?,min?,max?} | string{format?,max?} | enum{values} | array{of,max?}
 *   | object{fields: {key: T + optional?, secret?}} | unknown.
 * A schema is data from the network: it is validated strictly and never names code.
 */
class TypeCheck {

	const KINDS       = array( 'boolean', 'number', 'string', 'enum', 'array', 'object', 'unknown' );
	const FORMATS     = array( 'text', 'html', 'url', 'email', 'color', 'date', 'datetime', 'slug' );
	const MAX_DEPTH   = 8;
	const MAX_NODES   = 1000;
	const MAX_STRING  = 100000;
	const MAX_ITEMS   = 1000;
	const MAX_FIELDS  = 200;
	const KEY_PATTERN = '/^(?:\*|[A-Za-z0-9_.:-]{1,100})\z/';

	/** Nesting of free-form builder JSON under an unknown node. */
	const MAX_FREE_DEPTH = 32;

	/**
	 * Words of a key under which builders keep code they print or run: custom CSS and JavaScript, code elements
	 * (Bricks, Oxygen, Breakdance), PHP, custom HTML attributes (Elementor, Bricks). A key is split into words at
	 * every non-letter and every lower-to-upper case change: custom_css, customCss, code-php, _attributes.
	 */
	const CODE_WORDS = array( 'css', 'scss', 'js', 'javascript', 'script', 'scripts', 'php', 'code', 'execute', 'attributes', 'attribute', 'customcss', 'customjs', 'jscode', 'csscode' );

	/** With one of these, "css" names a class or id list (Elementor _css_classes, Bricks _cssClasses, _cssId), not code. */
	const NAME_WORDS = array( 'class', 'classes', 'id' );

	/**
	 * Words of a key whose value builders, blocks and shortcodes print into CSS as one value (colors, sizes, fonts,
	 * spacing): such a value may not end its declaration or rule, or bring CSS of its own.
	 */
	const CSS_WORDS = array( 'color', 'colour', 'background', 'bg', 'font', 'family', 'size', 'width', 'height', 'margin', 'padding', 'border', 'radius', 'shadow', 'gap', 'spacing', 'opacity', 'transform', 'transition', 'animation', 'weight', 'decoration', 'overflow', 'unit', 'gradient', 'outline', 'style', 'hex', 'rgb', 'rgba', 'hsl', 'hsla', 'index', 'position', 'top', 'left', 'right', 'bottom', 'columns', 'rows', 'line', 'filter', 'display', 'cursor', 'flex', 'order', 'scale', 'rotate', 'duration', 'delay', 'transition', 'align', 'justify', 'inset', 'aspect', 'ratio', 'blur', 'clip', 'mask', 'zindex' );

	/** Keys that hold one form of a value whose meaning is in the key above (Bricks color.hex, Beaver size.unit). */
	const FORM_KEYS = array( 'hex', 'rgb', 'rgba', 'hsl', 'hsla', 'raw', 'value', 'unit', 'size', 'number' );

	/**
	 * @param string $keys Dotted keys (any length). The last one is read, and the one above it when the last only
	 *                     names a form (hex, value, unit).
	 * @return bool Whether the value there is printed into CSS as one value.
	 */
	public static function css_value_key( $keys ) {
		$parts = array_values( array_filter( explode( '.', (string) $keys ), static function ( $key ) {
			return '' !== $key && ! ctype_digit( $key );
		} ) );
		$last  = $parts ? array_slice( $parts, -1 ) : array();
		$read  = $last && in_array( strtolower( $last[0] ), self::FORM_KEYS, true ) ? array_slice( $parts, -2 ) : $last;
		foreach ( $read as $key ) {
			$words = array_map( 'strtolower', (array) preg_split( '/[^A-Za-z0-9]+|(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', $key, -1, PREG_SPLIT_NO_EMPTY ) );
			if ( array_intersect( $words, self::CSS_WORDS ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string $value        A CSS value.
	 * @param bool   $declarations Whether the value is a list of declarations (an inline style attribute).
	 * @return bool Whether it would end its declaration or rule, import, or run script.
	 */
	public static function css_unsafe( $value, $declarations = false ) {
		$breaks = $declarations ? '[{}<>\\\\]' : '[{};<>\\\\]';
		return (bool) preg_match( '/' . $breaks . '|@import|expression\s*\(|(?:java|vb|live)script\s*:|behavior\s*:|-moz-binding/i', (string) $value );
	}

	/** No code is ever written: a new value under a code key is refused (WordPress.org guidelines). */
	const REFUSE_CODE = true;

	/** @var int */
	private $nodes = 0;

	/** @var bool Builder data: an unknown node takes any JSON, with every string cleaned (contract v3.1). */
	private $builder;

	/** @param bool $builder Whether the location is builder data. */
	public function __construct( $builder = false ) {
		$this->builder = (bool) $builder;
	}

	/**
	 * The type of the node at a path, or null when the schema does not reach it.
	 *
	 * @param array    $type  Validated schema.
	 * @param string[] $parts Path.
	 * @return array|null
	 */
	public static function at( array $type, array $parts ) {
		foreach ( $parts as $part ) {
			if ( 'unknown' === $type['t'] ) {
				return $type;
			}
			if ( 'array' === $type['t'] && ctype_digit( $part ) ) {
				$type = $type['of'];
			} elseif ( 'object' === $type['t'] && isset( $type['fields'][ $part ] ) ) {
				$type = $type['fields'][ $part ];
			} elseif ( 'object' === $type['t'] && isset( $type['fields']['*'] ) && preg_match( self::KEY_PATTERN, $part ) ) {
				$type = $type['fields']['*'];
			} else {
				return null;
			}
		}
		return $type;
	}

	/** @var array<string,bool> Strings present in the stored value. */
	private $known = array();

	/** @var array<string,bool> Strings the stored value already holds under a code key. */
	private $known_code = array();

	/**
	 * @var array<string,array<string,bool>> Stored strings with markup wp_kses_post would remove (an HTML widget's
	 *      script), by the key chain they sit under: such a string is kept only under the same keys.
	 */
	private $known_markup = array();

	/** @var array<string,array<string,bool>> Stored strings under a key printed into CSS, by key chain. */
	private $known_css = array();

	/** @var array<string,array<string,bool>> Stored script links, by key chain: kept only where they were. */
	private $known_script = array();

	/** @var array<string,array<string,bool>> Stored strings under a code key, by key chain. */
	private $known_code_at = array();

	/**
	 * @param mixed  $value Stored value.
	 * @param string $path  Its path, for code keys.
	 */
	private function collect( $value, $path = 'value' ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$this->collect( $item, $path . '.' . $key );
			}
		} elseif ( is_string( $value ) ) {
			$this->known[ $value ] = true;
			if ( self::code_path( $path ) ) {
				$this->known_code[ $value ] = true;
				$this->known_code_at[ $value ][ self::chain( $path ) ] = true;
			}
			if ( false !== strpos( $value, '<' ) && wp_kses_post( $value ) !== $value ) {
				$this->known_markup[ $value ][ self::chain( $path ) ] = true;
			}
			if ( self::css_value_key( $path ) ) {
				$this->known_css[ $value ][ self::chain( $path ) ] = true;
			}
			if ( self::script_url( $value ) ) {
				$this->known_script[ $value ][ self::chain( $path ) ] = true;
			}
		}
	}

	/**
	 * @param string $path Dotted path.
	 * @return string Its keys without list positions: the same field of any element (value.elements.settings.html).
	 */
	private static function chain( $path ) {
		return implode( '.', array_filter( explode( '.', (string) $path ), static function ( $key ) {
			return '' !== $key && ! ctype_digit( $key );
		} ) );
	}

	/**
	 * A string the stored value already holds is kept byte for byte: under a code key only if it was code there
	 * already, and with markup kses would remove only under the same keys it had.
	 *
	 * @param string $value String.
	 * @param string $path  Where it is sent.
	 * @return bool
	 */
	private function kept( $value, $path ) {
		if ( ! isset( $this->known[ $value ] ) || ( self::code_path( $path ) && ! isset( $this->known_code[ $value ] ) ) ) {
			return false;
		}
		$chain = self::chain( $path );
		if ( self::css_value_key( $path ) && self::css_unsafe( $value, 'style' === strtolower( (string) substr( strrchr( '.' . $path, '.' ), 1 ) ) ) && ! isset( $this->known_css[ $value ][ $chain ] ) ) {
			return false;
		}
		if ( self::script_url( $value ) && ! isset( $this->known_script[ $value ][ $chain ] ) ) {
			return false;
		}
		if ( self::code_path( $path ) && ! isset( $this->known_code_at[ $value ][ $chain ] ) ) {
			return false;
		}
		return ! isset( $this->known_markup[ $value ] ) || isset( $this->known_markup[ $value ][ self::chain( $path ) ] );
	}

	/**
	 * Remembers the strings of the whole stored value, before any part of it is checked: a string it already
	 * holds (an HTML widget the administrator wrote) is kept byte for byte when it is sent back unchanged.
	 *
	 * @param mixed $stored The whole stored value (decoded), null when absent.
	 */
	public function remember( $stored ) {
		$this->known        = array();
		$this->known_code   = array();
		$this->known_markup = array();
		$this->known_css     = array();
		$this->known_script  = array();
		$this->known_code_at = array();
		$this->collect( $stored );
	}

	/**
	 * @param string $path Dotted path of a value.
	 * @return bool Whether one of its keys names code (custom CSS/JS, a code element, custom attributes).
	 */
	public static function code_path( $path ) {
		foreach ( explode( '.', (string) $path ) as $key ) {
			if ( '' === $key || ctype_digit( $key ) ) {
				continue;
			}
			$words = array_map( 'strtolower', (array) preg_split( '/[^A-Za-z0-9]+|(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', $key, -1, PREG_SPLIT_NO_EMPTY ) );
			$code  = array_intersect( $words, self::CODE_WORDS );
			if ( $code && ( array( 'css' ) !== array_values( array_unique( $code ) ) || ! array_intersect( $words, self::NAME_WORDS ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string $value Text.
	 * @return bool Whether it is a link that runs script: javascript:, vbscript:, livescript: or a data: URL that is
	 *              not an image, also when spelled with entities, spaces or control characters.
	 */
	public static function script_url( $value ) {
		$probe = strtolower( (string) preg_replace( '/[\x00-\x20]+/', '', html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		if ( preg_match( '/^(?:javascript|vbscript|livescript):/', $probe ) ) {
			return true;
		}
		return 0 === strpos( $probe, 'data:' ) && ! preg_match( '#^data:image/(?:png|gif|jpe?g|webp|avif);#', $probe );
	}

	/**
	 * Builders print many settings (colors, sizes, fonts) into the page's CSS. A value that closes the rule it sits
	 * in (a "}" with no "{" before it, or ";}"), imports a style sheet or opens a style element would add CSS of its
	 * own. Balanced braces, as in dynamic tags ({post_title} - {site_title}), and ordinary text pass.
	 *
	 * @param string $value Text.
	 * @return bool
	 */
	public static function css_breakout( $value ) {
		$value = (string) $value;
		if ( preg_match( '/;\s*\}|@import|<\/?style/i', $value ) ) {
			return true;
		}
		if ( false === strpos( $value, '}' ) ) {
			return false;
		}
		$depth = 0;
		foreach ( str_split( preg_replace( '/[^{}]/', '', $value ) ) as $brace ) {
			$depth += '{' === $brace ? 1 : -1;
			if ( $depth < 0 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Every new string, whatever type the request declared for it, passes here before it is stored.
	 *
	 * @param string $value New string.
	 * @param string $path  Its path.
	 * @throws ApiError invalid_value when it is a script link or code.
	 */
	private function guard( $value, $path ) {
		if ( self::script_url( $value ) ) {
			throw ApiError::value( esc_html( $path ), 'Links that run script (javascript:, vbscript:, data:) are never written.' );
		}
		if ( self::REFUSE_CODE && $this->builder && '' !== $value && ! isset( $this->known_code[ $value ] ) && self::code_path( $path ) ) {
			throw ApiError::value( esc_html( $path ), 'Custom CSS, JavaScript, PHP and code elements are never written. Use the builder or the Site Editor for them.' );
		}
		if ( self::REFUSE_CODE && $this->builder && preg_match( '/^\s*[\[{]/', $value ) && is_array( json_decode( $value, true ) ) ) {
			throw ApiError::value( esc_html( $path ), 'Send builder data as a tree, not as JSON text inside a value.' );
		}
		if ( self::REFUSE_CODE && $this->builder && self::css_breakout( $value ) ) {
			throw ApiError::value( esc_html( $path ), 'Text that would end a CSS rule or load a style sheet is never written into builder data.' );
		}
		if ( self::REFUSE_CODE && $this->builder && self::css_value_key( $path ) && self::css_unsafe( $value, 'style' === strtolower( (string) substr( strrchr( '.' . $path, '.' ), 1 ) ) ) ) {
			throw ApiError::value( esc_html( $path ), 'A color, size, font or spacing value is a single CSS value: braces, semicolons, imports and script are not allowed.' );
		}
	}

	/**
	 * Any JSON value; every new string goes through wp_kses_post.
	 *
	 * @param mixed  $value Value.
	 * @param string $path  Path.
	 * @param int    $depth Depth.
	 * @return mixed
	 * @throws ApiError When too deep or not JSON data.
	 */
	private function free( $value, $path, $depth ) {
		if ( $depth > self::MAX_FREE_DEPTH ) {
			throw ApiError::value( esc_html( $path ), esc_html( 'Nested deeper than ' . self::MAX_FREE_DEPTH . ' levels.' ) );
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = $this->free( $item, $path . '.' . $key, $depth + 1 );
			}
			return $value;
		}
		if ( is_string( $value ) ) {
			if ( $this->kept( $value, $path ) ) {
				return $value;
			}
			$this->guard( $value, $path );
			return wp_kses_post( $value );
		}
		if ( null === $value || is_bool( $value ) || is_int( $value ) || ( is_float( $value ) && is_finite( $value ) ) ) {
			return $value;
		}
		throw ApiError::value( esc_html( $path ), 'Not a JSON value.' );
	}

	/**
	 * @param mixed $type Schema from the request.
	 * @throws ApiError invalid_request when it does not match the meta-schema.
	 */
	public function schema( $type ) {
		$this->nodes = 0;
		$this->node( $type, 0, false );
	}

	/**
	 * @param mixed $type  Node.
	 * @param int   $depth Depth.
	 * @param bool  $field Whether optional/secret are allowed here.
	 * @throws ApiError When invalid.
	 */
	private function node( $type, $depth, $field ) {
		if ( ++$this->nodes > self::MAX_NODES || $depth > self::MAX_DEPTH || ! is_array( $type ) || ! isset( $type['t'] ) || ! in_array( $type['t'], self::KINDS, true ) ) {
			throw $this->bad();
		}
		$allowed = array(
			'boolean' => array(),
			'number'  => array( 'integer', 'min', 'max' ),
			'string'  => array( 'format', 'max' ),
			'enum'    => array( 'values' ),
			'array'   => array( 'of', 'max' ),
			'object'  => array( 'fields' ),
			'unknown' => array(),
		);
		$keys = array_merge( array( 't' ), $allowed[ $type['t'] ], $field ? array( 'optional', 'secret' ) : array() );
		if ( array_diff( array_keys( $type ), $keys ) ) {
			throw $this->bad();
		}
		foreach ( array( 'optional', 'secret', 'integer' ) as $flag ) {
			if ( isset( $type[ $flag ] ) && ! is_bool( $type[ $flag ] ) ) {
				throw $this->bad();
			}
		}
		foreach ( array( 'min', 'max' ) as $limit ) {
			if ( isset( $type[ $limit ] ) && ( ! ( is_int( $type[ $limit ] ) || is_float( $type[ $limit ] ) ) || ( 'number' !== $type['t'] && ( ! is_int( $type[ $limit ] ) || $type[ $limit ] < 0 ) ) ) ) {
				throw $this->bad();
			}
		}
		switch ( $type['t'] ) {
			case 'string':
				if ( isset( $type['format'] ) && ! in_array( $type['format'], self::FORMATS, true ) ) {
					throw $this->bad();
				}
				return;
			case 'enum':
				$values = isset( $type['values'] ) ? $type['values'] : null;
				if ( ! is_array( $values ) || ! $values || count( $values ) > 200 || array_values( $values ) !== $values ) {
					throw $this->bad();
				}
				foreach ( $values as $value ) {
					// The schema comes with the request, so its values are data like any other: plain text that
					// cannot close an attribute or a CSS rule, and no script link.
					if ( ! is_scalar( $value ) || ( is_string( $value ) && ( mb_strlen( $value ) > 200 || sanitize_text_field( $value ) !== $value || preg_match( '/["\'<>`\\\\{};]/', $value ) || self::script_url( $value ) ) ) ) {
						throw $this->bad();
					}
				}
				return;
			case 'array':
				if ( ! isset( $type['of'] ) ) {
					throw $this->bad();
				}
				$this->node( $type['of'], $depth + 1, false );
				return;
			case 'object':
				$fields = isset( $type['fields'] ) ? $type['fields'] : null;
				if ( ! is_array( $fields ) || count( $fields ) > self::MAX_FIELDS || ( $fields && array_values( $fields ) === $fields ) ) {
					throw $this->bad();
				}
				foreach ( $fields as $key => $child ) {
					if ( ! preg_match( self::KEY_PATTERN, (string) $key ) ) {
						throw $this->bad();
					}
					$this->node( $child, $depth + 1, true );
				}
				return;
		}
	}

	/**
	 * Checks a new value and merges it into the current one.
	 *
	 * @param array  $type    Validated schema.
	 * @param mixed  $value   Sent value.
	 * @param mixed  $current Stored value (null when absent).
	 * @param string $path    Dotted path for errors.
	 * @return mixed The value to store.
	 * @throws ApiError invalid_value with the field path.
	 */
	public function value( array $type, $value, $current, $path = 'value' ) {
		if ( ! empty( $type['secret'] ) ) {
			throw ApiError::value( esc_html( $path ), 'This field is secret and is never written by the assistant.' );
		}
		switch ( $type['t'] ) {
			case 'unknown':
				if ( $this->builder ) {
					// Strings the stored tree already holds (an HTML widget the admin wrote) are kept byte for byte;
					// only new or changed strings are cleaned.
					return $this->free( $value, $path, 0 );
				}
				throw ApiError::value( esc_html( $path ), 'A field of unknown type is never written.' );
			case 'boolean':
				if ( ! is_bool( $value ) ) {
					throw ApiError::value( esc_html( $path ), 'Expected true or false.' );
				}
				return $value;
			case 'number':
				return $this->number( $type, $value, $path );
			case 'string':
				return $this->text( $type, $value, $path );
			case 'enum':
				if ( ! in_array( $value, $type['values'], true ) ) {
					throw ApiError::value( esc_html( $path ), 'Not one of the allowed values.' );
				}
				if ( is_string( $value ) ) {
					// Matching the request's own list proves nothing: the value is checked like any new text.
					$this->guard( $value, $path );
					return sanitize_text_field( $value );
				}
				return $value;
			case 'array':
				$max = isset( $type['max'] ) ? min( (int) $type['max'], self::MAX_ITEMS ) : self::MAX_ITEMS;
				if ( ! is_array( $value ) || ( $value && array_values( $value ) !== $value ) || count( $value ) > $max ) {
					throw ApiError::value( esc_html( $path ), esc_html( 'Expected a list of at most ' . $max . ' items.' ) );
				}
				$list = array();
				foreach ( $value as $i => $item ) {
					$list[] = $this->value( $type['of'], $item, null, $path . '.' . $i );
				}
				return $list;
			case 'object':
				return $this->merge( $type, $value, $current, $path );
		}
		throw ApiError::value( esc_html( $path ), 'Unsupported type.' );
	}

	/**
	 * @param array  $type    Object schema.
	 * @param mixed  $value   Sent object.
	 * @param mixed  $current Stored object.
	 * @param string $path    Path.
	 * @return array
	 * @throws ApiError When a key is undeclared or a value does not fit.
	 */
	private function merge( array $type, $value, $current, $path ) {
		if ( ! is_array( $value ) || ( $value && array_values( $value ) === $value ) ) {
			throw ApiError::value( esc_html( $path ), 'Expected an object.' );
		}
		$result = is_array( $current ) && ( ! $current || array_values( $current ) !== $current ) ? $current : array();
		foreach ( $value as $key => $item ) {
			$key   = (string) $key;
			$child = $path . '.' . $key;
			if ( isset( $type['fields'][ $key ] ) ) {
				$field = $type['fields'][ $key ];
			} elseif ( isset( $type['fields']['*'] ) && preg_match( self::KEY_PATTERN, $key ) ) {
				$field = $type['fields']['*'];
			} else {
				throw ApiError::value( esc_html( $child ), 'This key is not declared in the schema.' );
			}
			if ( null === $item ) {
				if ( empty( $field['optional'] ) || ! empty( $field['secret'] ) ) {
					throw ApiError::value( esc_html( $child ), 'Only optional keys can be removed.' );
				}
				unset( $result[ $key ] );
				continue;
			}
			$result[ $key ] = $this->value( $field, $item, isset( $result[ $key ] ) ? $result[ $key ] : null, $child );
		}
		return $result;
	}

	/**
	 * @param array  $type  Schema.
	 * @param mixed  $value Value.
	 * @param string $path  Path.
	 * @return int|float
	 * @throws ApiError When it does not fit.
	 */
	private function number( array $type, $value, $path ) {
		$integer = ! empty( $type['integer'] );
		if ( is_bool( $value ) || ! ( is_int( $value ) || ( ! $integer && is_float( $value ) ) ) || ( is_float( $value ) && ! is_finite( $value ) ) ) {
			throw ApiError::value( esc_html( $path ), esc_html( $integer ? 'Expected a whole number.' : 'Expected a number.' ) );
		}
		if ( ( isset( $type['min'] ) && $value < $type['min'] ) || ( isset( $type['max'] ) && $value > $type['max'] ) ) {
			throw ApiError::value( esc_html( $path ), 'The number is out of range.' );
		}
		return $value;
	}

	/**
	 * Plain strings may not carry markup; format html is cleaned with wp_kses_post.
	 *
	 * @param array  $type  Schema.
	 * @param mixed  $value Value.
	 * @param string $path  Path.
	 * @return string
	 * @throws ApiError When it does not fit.
	 */
	private function text( array $type, $value, $path ) {
		$max = isset( $type['max'] ) ? min( (int) $type['max'], self::MAX_STRING ) : self::MAX_STRING;
		if ( ! is_string( $value ) || mb_strlen( $value ) > $max || preg_match( '/[\x00-\x08\x0b\x0c\x0e-\x1f]/', $value ) ) {
			throw ApiError::value( esc_html( $path ), esc_html( 'Expected text of at most ' . $max . ' characters.' ) );
		}
		$format = isset( $type['format'] ) ? $type['format'] : 'text';
		if ( ! $this->builder || ! $this->kept( $value, $path ) ) {
			$this->guard( $value, $path );
		}
		if ( 'html' === $format ) {
			return wp_kses_post( $value );
		}
		if ( false !== strpos( $value, '<' ) && wp_kses_post( $value ) !== $value ) {
			throw ApiError::value( esc_html( $path ), 'This text contains markup. Only fields with format html may hold HTML.' );
		}
		$valid = true;
		switch ( $format ) {
			case 'url':
				$valid = '' === $value || ( preg_match( '#^https?://[^\s]+\z#i', $value ) && false !== filter_var( $value, FILTER_VALIDATE_URL ) );
				break;
			case 'email':
				$valid = '' === $value || (bool) is_email( $value );
				break;
			case 'color':
				$valid = '' === $value || (bool) preg_match( '/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})\z/', $value );
				break;
			case 'date':
				$valid = '' === $value || (bool) preg_match( '/^\d{4}-\d{2}-\d{2}\z/', $value );
				break;
			case 'datetime':
				$valid = '' === $value || false !== rest_parse_date( $value );
				break;
			case 'slug':
				$valid = sanitize_title( $value ) === $value;
				break;
		}
		if ( ! $valid ) {
			throw ApiError::value( esc_html( $path ), esc_html( 'The text is not a valid ' . $format . '.' ) );
		}
		return $value;
	}

	/**
	 * Nulls every field the schema marks secret, at any depth.
	 *
	 * @param array|null $type  Schema or null.
	 * @param mixed      $value Value.
	 * @return mixed
	 */
	public static function hide_secrets( $type, $value ) {
		if ( ! is_array( $type ) ) {
			return $value;
		}
		if ( ! empty( $type['secret'] ) ) {
			return null;
		}
		if ( 'object' === $type['t'] && is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$field = isset( $type['fields'][ $key ] ) ? $type['fields'][ $key ] : ( isset( $type['fields']['*'] ) ? $type['fields']['*'] : null );
				if ( $field ) {
					$value[ $key ] = self::hide_secrets( $field, $item );
				}
			}
		}
		if ( 'array' === $type['t'] && is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::hide_secrets( $type['of'], $item );
			}
		}
		return $value;
	}

	/** @return ApiError */
	private function bad() {
		return ApiError::invalid( 'location.type does not match the type schema.' );
	}
}
