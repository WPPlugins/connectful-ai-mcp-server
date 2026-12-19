<?php
/**
 * Error with a wire code.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Rest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Carries the contract's error code and HTTP status. */
class ApiError extends \RuntimeException {

	/** @var string */
	private $error_code;

	/** @var int */
	private $status;

	/** @var array<string,string> Extra wire fields such as switch or field. */
	private $extra;

	/**
	 * @param string               $error_code Wire code.
	 * @param int                  $status     HTTP status.
	 * @param string               $message    Short English explanation, read by the server.
	 * @param array<string,string> $extra      Extra fields of the error object (switch, field).
	 */
	public function __construct( $error_code, $status, $message, array $extra = array() ) {
		parent::__construct( $message );
		$this->error_code = $error_code;
		$this->status     = $status;
		$this->extra      = $extra;
	}

	/** @return string */
	public function error_code() {
		return $this->error_code;
	}

	/** @return \WP_Error */
	public function to_wp_error() {
		return new \WP_Error( $this->error_code, $this->getMessage(), array_merge( $this->extra, array( 'status' => $this->status ) ) );
	}

	/** @return int */
	public function status() {
		return $this->status;
	}

	/**
	 * @param string $field   Dotted path of the value that does not fit.
	 * @param string $message Explanation.
	 * @return ApiError
	 */
	public static function value( $field, $message ) {
		return new self( 'invalid_value', 422, $message, array( 'field' => substr( preg_replace( '/[^A-Za-z0-9_.*-]/', '_', $field ), 0, 200 ) ) );
	}

	/**
	 * @param string $name delete, install or irreversible.
	 * @return ApiError
	 */
	public static function switch_off( $name ) {
		return new self( 'switch_off', 403, 'The site owner has not turned on "' . $name . '" for the assistant.', array( 'switch' => $name ) );
	}

	/** @return ApiError */
	public static function stale() {
		return new self( 'stale', 409, 'The item changed since it was read. Read it again.' );
	}

	/**
	 * @param string $message Explanation.
	 * @return ApiError
	 */
	public static function unsupported( $message ) {
		return new self( 'unsupported', 501, $message );
	}

	/**
	 * @param string $message Explanation.
	 * @return ApiError
	 */
	public static function invalid( $message ) {
		return new self( 'invalid_request', 400, $message );
	}

	/**
	 * @param string $message Explanation.
	 * @return ApiError
	 */
	public static function not_allowed( $message = 'Not allowed.' ) {
		return new self( 'not_allowed', 403, $message );
	}

	/** @return ApiError */
	public static function not_found() {
		return new self( 'not_found', 404, 'Not found.' );
	}
}
