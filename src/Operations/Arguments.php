<?php
/**
 * Typed, closed argument reading.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Rest\ApiError;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Rejects unknown keys and wrong types instead of guessing. */
class Arguments {

	/** @var array */
	private $values;

	/**
	 * @param array    $values  Raw args.
	 * @param string[] $allowed Accepted keys.
	 * @throws ApiError On an unknown key.
	 */
	public function __construct( array $values, array $allowed ) {
		if ( array_diff( array_keys( $values ), $allowed ) ) {
			throw ApiError::invalid( 'Unknown argument.' );
		}
		$this->values = $values;
	}

	/**
	 * @param string $name     Key.
	 * @param int    $max      Maximum characters.
	 * @param bool   $required Whether it must be present and non-empty.
	 * @return string|null Null when absent.
	 * @throws ApiError On a bad value.
	 */
	public function text( $name, $max, $required = false ) {
		$value = isset( $this->values[ $name ] ) ? $this->values[ $name ] : null;
		if ( null === $value && ! $required ) {
			return null;
		}
		if ( ! is_string( $value ) || mb_strlen( $value ) > $max || ( $required && '' === trim( $value ) ) ) {
			throw ApiError::invalid( 'Bad argument: ' . esc_html( $name ) . '.' );
		}
		return $value;
	}

	/**
	 * @param string   $name     Key.
	 * @param int|null $fallback Value when absent; null makes it required.
	 * @param int      $max      Maximum.
	 * @return int Positive integer.
	 * @throws ApiError On a bad value.
	 */
	public function positive( $name, $fallback = null, $max = PHP_INT_MAX ) {
		$value = isset( $this->values[ $name ] ) ? $this->values[ $name ] : $fallback;
		if ( ! is_int( $value ) || $value < 1 || $value > $max ) {
			throw ApiError::invalid( 'Bad argument: ' . esc_html( $name ) . '.' );
		}
		return $value;
	}

	/**
	 * @param string      $name     Key.
	 * @param string[]    $choices  Accepted values.
	 * @param string|null $fallback Value when absent; null makes it required.
	 * @return string
	 * @throws ApiError On a bad value.
	 */
	public function choice( $name, array $choices, $fallback = null ) {
		$value = isset( $this->values[ $name ] ) ? $this->values[ $name ] : $fallback;
		if ( ! in_array( $value, $choices, true ) ) {
			throw ApiError::invalid( 'Bad argument: ' . esc_html( $name ) . '.' );
		}
		return $value;
	}

	/**
	 * @param string $name Key.
	 * @return bool Whether the key was sent (even as null).
	 */
	public function has( $name ) {
		return array_key_exists( $name, $this->values );
	}

	/**
	 * @param string $name Key.
	 * @return mixed Raw value, null when absent.
	 */
	public function raw( $name ) {
		return isset( $this->values[ $name ] ) ? $this->values[ $name ] : null;
	}

	/**
	 * @param string $name     Key.
	 * @param bool   $fallback Value when absent.
	 * @return bool
	 * @throws ApiError When not a boolean.
	 */
	public function flag( $name, $fallback ) {
		$value = isset( $this->values[ $name ] ) ? $this->values[ $name ] : $fallback;
		if ( ! is_bool( $value ) ) {
			throw ApiError::invalid( 'Bad argument: ' . esc_html( $name ) . '.' );
		}
		return $value;
	}

	/**
	 * @param string   $name     Key.
	 * @param int      $min      Minimum.
	 * @param int      $max      Maximum.
	 * @param int|null $fallback Value when absent; null makes it required.
	 * @return int
	 * @throws ApiError On a bad value.
	 */
	public function integer( $name, $min, $max, $fallback = null ) {
		$value = isset( $this->values[ $name ] ) ? $this->values[ $name ] : $fallback;
		if ( ! is_int( $value ) || $value < $min || $value > $max ) {
			throw ApiError::invalid( 'Bad argument: ' . esc_html( $name ) . '.' );
		}
		return $value;
	}

	/**
	 * @param string $name Key.
	 * @return string 64 lowercase hex characters.
	 * @throws ApiError When missing or malformed.
	 */
	public function revision( $name = 'revision_hash' ) {
		$value = isset( $this->values[ $name ] ) ? $this->values[ $name ] : null;
		if ( ! is_string( $value ) || ! preg_match( '/^[0-9a-f]{64}\z/', $value ) ) {
			throw ApiError::invalid( 'Bad argument: ' . esc_html( $name ) . '.' );
		}
		return $value;
	}

	/**
	 * @param string[] $names Keys.
	 * @throws ApiError When none of them was sent.
	 */
	public function require_one( array $names ) {
		if ( ! array_intersect( $names, array_keys( $this->values ) ) ) {
			throw ApiError::invalid( 'Nothing to change.' );
		}
	}
}
