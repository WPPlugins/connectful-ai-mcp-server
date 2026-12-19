<?php
/**
 * What a write is about to do.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Write;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Filled in two steps: scope (area, switches) before arguments are read, the rest after. */
class Plan {

	/** @var string Area key, e.g. content.page or menus. */
	public $area = '';

	/** @var string[] Switches the write needs besides the area level. */
	public $switches = array();

	/** @var bool Cannot be undone: needs the irreversible switch and accept_irreversible. */
	public $irreversible = false;

	/** @var bool */
	public $undoable = true;

	/** @var string Short, e.g. "post 12". */
	public $target = '';

	/** @var string Human title of the thing. */
	public $title = '';

	/** @var array[] Snapshots before the write (State) or an operation's own shape. */
	public $before = array();

	/** @var array[] Snapshots to write, for operations that use the generic apply. */
	public $writes = array();

	/** @var array Anything else the operation prepared. Never persisted: a pending change is planned again. */
	public $data = array();

	/**
	 * @param string   $area     Area.
	 * @param string[] $switches Switches.
	 */
	public function __construct( $area, array $switches = array() ) {
		$this->area     = $area;
		$this->switches = $switches;
	}
}
