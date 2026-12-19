<?php
/**
 * The one path every write takes.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Write;

use Connectful\Connector\Config\Product;
use Connectful\Connector\Operations\Arguments;
use Connectful\Connector\Operations\CallContext;
use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Storage\History;
use Connectful\Connector\Storage\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Order of checks (contract v3): area write, switches, arguments, revision hash, confirm_irreversible. */
class Pipeline {

	const MAX_PENDING = 50;

	/**
	 * @param WriteOperation $op      Operation.
	 * @param array          $args    Raw args.
	 * @param CallContext    $context Call; op name and origin are read from it.
	 * @param array|null     $pending Pending history row being confirmed, or null for a new call.
	 * @return array W
	 * @throws ApiError On refusal.
	 */
	public function run( WriteOperation $op, array $args, CallContext $context, $pending = null ) {
		$common = array_intersect_key( $args, array_flip( WriteOperation::COMMON ) );
		$own    = array_diff_key( $args, $common );
		$input  = new Arguments( $common, WriteOperation::COMMON );
		$note   = (string) $input->text( 'note', 500 );
		$accept = $input->flag( 'accept_irreversible', false );

		$permissions = new Permissions();
		$plan        = $op->scope( $own, $context );
		$permissions->demand( $plan->area, 'write' );
		$switches = $plan->switches;
		if ( $plan->irreversible ) {
			$switches[] = 'irreversible';
		}
		foreach ( array_unique( $switches ) as $name ) {
			if ( ! $permissions->switched_on( $name ) ) {
				throw ApiError::switch_off( esc_html( $name ) );
			}
		}
		$plan->switches = array_values( array_unique( $switches ) );
		$op->prepare( $plan, $own, $context );
		// Contract v4: a destructive or irreversible change waits for the person's approval (web page or wp-admin)
		// unless the owner turned on "Skip approvals". An approved change no longer needs accept_irreversible.
		$approved      = $pending && ! empty( $pending['result']['approval'] );
		$needs_approval = $plan->irreversible && null === $pending && ! $permissions->switched_on( 'skip_approvals' );
		if ( $plan->irreversible ) {
			$plan->undoable = false;
			if ( ! $accept && ! $approved && ! $needs_approval ) {
				throw new ApiError( 'confirm_irreversible', 409, 'This change cannot be undone. Ask the person, then repeat the same call with accept_irreversible: true.' );
			}
		}

		$history = new History();
		$row     = array(
			'connection_id' => $context->connection_id(),
			'op'            => $context->op,
			'area'          => $plan->area,
			'target'        => mb_substr( $plan->target, 0, 200 ),
			'title'         => mb_substr( $plan->title, 0, 300 ),
			'undoable'      => $plan->undoable,
			'switches'      => $plan->switches,
			'note'          => '' === $note ? ( $pending ? $pending['note'] : null ) : sanitize_textarea_field( $note ),
			'origin'        => $context->origin,
		);
		if ( $needs_approval ) {
			return $this->queue( $history, $row, $args, $plan, true );
		}
		if ( null === $pending && $permissions->switched_on( 'ask_first' ) ) {
			return $this->queue( $history, $row, $args, $plan );
		}

		ignore_user_abort( true );
		try {
			$done = $op->apply( $plan, $context );
		} catch ( \Throwable $error ) {
			$this->record( $history, $row, $pending, 'failed', $plan->before, array(), array( 'error' => self::error_of( $error ) ) );
			throw $error;
		}
		$result = array_intersect_key( $done, array_flip( array( 'id', 'url' ) ) );
		$id     = $this->record( $history, $row, $pending, 'applied', $plan->before, $done['after'], $result );
		return array_merge(
			array(
				'status'    => 'applied',
				'change_id' => $id,
			),
			$result,
			isset( $done['extra'] ) ? $done['extra'] : array()
		);
	}

	/**
	 * Ask-first: store the request; nothing is touched until it is confirmed.
	 *
	 * @param History $history Store.
	 * @param array   $row     Columns.
	 * @param array   $args    Full request args, replayed on confirmation.
	 * @param Plan    $plan    Prepared plan (for the before view).
	 * @param bool    $approval Whether only the person may apply it (contract v4 approvals).
	 * @return array W
	 * @throws ApiError When too many changes wait.
	 */
	private function queue( History $history, array $row, array $args, Plan $plan, $approval = false ) {
		if ( $history->pending_count( $row['connection_id'] ) >= self::MAX_PENDING ) {
			throw new ApiError( 'rate_limited', 429, 'Too many changes are waiting for the site owner.' );
		}
		$id = $history->insert(
			array_merge(
				$row,
				array(
					'status'       => 'pending',
					'args'         => $args,
					'before_state' => $plan->before,
					'after_state'  => $plan->writes,
					'result'       => $approval ? array( 'approval' => 'required' ) : array(),
				)
			)
		);
		if ( ! $id ) {
			throw new ApiError( 'internal_error', 500, 'The change could not be saved.' );
		}
		$w = array(
			'status'    => 'pending',
			'change_id' => $id,
		);
		if ( $approval ) {
			$w['approval'] = 'required';
		}
		return $w;
	}

	/**
	 * @param History    $history Store.
	 * @param array      $row     Columns.
	 * @param array|null $pending Row being confirmed.
	 * @param string     $status  applied or failed.
	 * @param array      $before  Snapshots.
	 * @param array      $after   Snapshots.
	 * @param array      $result  id and url.
	 * @return int Change id.
	 */
	private function record( History $history, array $row, $pending, $status, array $before, array $after, array $result ) {
		$columns = array(
			'before_state' => $before,
			'after_state'  => $after,
			'result'       => $result,
			'undoable'     => $row['undoable'] && 'applied' === $status,
			'decided_at'   => gmdate( 'Y-m-d H:i:s' ),
			'decided_by'   => get_current_user_id(),
		);
		if ( $pending ) {
			if ( ! empty( $pending['result']['approval'] ) ) {
				$columns['result']['approval'] = 'required';
			}
			$history->transition( $pending['id'], 'applying', $status, $columns );
			return (int) $pending['id'];
		}
		return $history->insert( array_merge( $row, $columns, array( 'status' => $status ) ) );
	}

	/**
	 * Why a change failed, kept in History for the owner and the server. No file paths or stack traces.
	 *
	 * @param \Throwable $error Error.
	 * @return array{code: string, message: string}
	 */
	public static function error_of( \Throwable $error ) {
		$code    = $error instanceof ApiError ? $error->error_code() : 'internal_error';
		$message = preg_replace( '#(?:[A-Za-z]:)?[\\\\/][^\s\'"]*\.php(?::\d+)?#', '[file]', (string) $error->getMessage() );
		return array(
			'code'    => $code,
			'message' => mb_substr( (string) $message, 0, 300 ),
		);
	}
}
