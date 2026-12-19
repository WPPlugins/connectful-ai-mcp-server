<?php
/**
 * Facts about the current call.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The verified connection, plus the post id an operation touched (for the log). */
class CallContext {

	/** @var int|null */
	public $target_id;

	/** @var string Operation name, for history. */
	public $op = '';

	/** @var string Who asked: assistant, web (the person in the web account) or admin (wp-admin). */
	public $origin = 'assistant';

	/** @var array */
	private $connection;

	/** @param array $connection Active connection. */
	public function __construct( array $connection ) {
		$this->connection = $connection;
	}

	/** @return string */
	public function connection_id() {
		return $this->connection['connection_id'];
	}

	/** @return int The admin who connected the site. */
	public function admin_id() {
		return (int) $this->connection['admin_id'];
	}
}
