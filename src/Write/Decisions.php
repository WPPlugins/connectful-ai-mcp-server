<?php
/**
 * Confirm and reject recorded changes.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Write;

use Connectful\Connector\Operations\CallContext;
use Connectful\Connector\Operations\Dispatcher;
use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Storage\AuditLog;
use Connectful\Connector\Storage\History;
use Connectful\Connector\Storage\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Shared by the signed ops (change.confirm, change.reject) and the wp-admin buttons. */
class Decisions {

	/** @var History */
	private $history;

	/** Uses the changes table. */
	public function __construct() {
		$this->history = new History();
	}

	/**
	 * Applies a pending change with every check of a new write.
	 *
	 * @param int         $id      Change id.
	 * @param CallContext $context Active connection; its id must match the change's.
	 * @return array W
	 * @throws ApiError not_found, stale or any refusal of the write.
	 */
	public function confirm( $id, CallContext $context ) {
		$row = $this->history->find( $id );
		if ( ! $row || 'pending' !== $row['status'] || ! hash_equals( $row['connection_id'], $context->connection_id() ) ) {
			throw ApiError::not_found();
		}
		if ( ! empty( $row['result']['approval'] ) && 'assistant' === $context->origin ) {
			throw new ApiError( 'approval_required', 403, 'This change needs the approval of the person: on the review page or in wp-admin.' );
		}
		$op = $this->operation( $row['op'] );
		if ( ! $this->history->transition( $id, 'pending', 'applying' ) ) {
			throw ApiError::not_found();
		}
		$context->op = $row['op'];
		try {
			return ( new Pipeline() )->run( $op, $row['args'], $context, $row );
		} catch ( \Throwable $error ) {
			$stale = $error instanceof ApiError && 'stale' === $error->error_code();
			// Keep why it was refused, so the person and the server can see the reason (failed rows already have it).
			$extra = array( 'result' => array_merge( (array) $row['result'], array( 'error' => Pipeline::error_of( $error ) ) ) );
			$this->history->transition( $id, 'applying', $stale ? 'stale' : 'pending', $stale ? array_merge( $this->decision(), $extra ) : $extra );
			throw $error;
		}
	}

	/**
	 * @param int $id Change id.
	 * @return bool False when it was no longer pending.
	 */
	public function reject( $id ) {
		$row = $this->history->find( $id );
		if ( ! $row || ! $this->history->transition( $id, 'pending', 'rejected', $this->decision() ) ) {
			return false;
		}
		( new AuditLog() )->record( 'reject', $id );
		return true;
	}

	/**
	 * @param string $name Recorded op.
	 * @return WriteOperation
	 * @throws ApiError When the op is not (or no longer) a write.
	 */
	private function operation( $name ) {
		// Ops whose reads and writes are split: the recorded name maps to the write half.
		$writes = array(
		);
		$class  = isset( $writes[ $name ] ) ? $writes[ $name ] : ( isset( Dispatcher::OPERATIONS[ $name ] ) ? Dispatcher::OPERATIONS[ $name ] : null );
		$op    = $class ? new $class() : null;
		if ( ! $op instanceof WriteOperation ) {
			throw new ApiError( 'not_undoable', 409, 'This change can no longer be handled.' );
		}
		return $op;
	}

	/**
	 * A change about a post that has since become private, password protected or otherwise hidden is not
	 * shown or undone for the assistant. Deletions are exempt: their target is in the trash by design.
	 *
	 * @param array $row History row.
	 * @throws ApiError not_found.
	 */
	public static function demand_visible( array $row ) {
		if ( in_array( $row['op'], array( 'content.delete', 'media.delete' ), true ) || ! preg_match( '/^([a-z0-9_-]{1,20}) (\d+)(?: |$)/', $row['target'], $match ) ) {
			return;
		}
		$post = get_post( (int) $match[2] );
		if ( $post && $post->post_type === $match[1] && ! \Connectful\Connector\Content\Access::is_visible( $post ) ) {
			throw ApiError::not_found();
		}
	}

	/** @return array Who decided and when. */
	private function decision() {
		return array(
			'decided_at' => gmdate( 'Y-m-d H:i:s' ),
			'decided_by' => get_current_user_id(),
		);
	}
}
