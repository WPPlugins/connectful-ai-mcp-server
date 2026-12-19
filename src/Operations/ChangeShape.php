<?php
/**
 * Wire shape C of a history row.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Content\ContentTypes;
use Connectful\Connector\Storage\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** {change_id, op, area, target, title, status, created, decided}. */
class ChangeShape {

	/** Internal transition states are shown as the state they came from. */
	const SHOWN = array(
		'applying' => 'pending',
		'undoing'  => 'applied',
	);

	/**
	 * @param array $row History row.
	 * @return array
	 */
	public static function of( array $row ) {
		$status = isset( self::SHOWN[ $row['status'] ] ) ? self::SHOWN[ $row['status'] ] : $row['status'];
		$item = array(
			'change_id' => (int) $row['id'],
			'op'        => $row['op'],
			'area'      => $row['area'],
			'target'    => $row['target'],
			'title'     => $row['title'],
			'status'    => $status,
			'created'   => self::iso( $row['created_at'] ),
			'decided'   => $row['decided_at'] ? self::iso( $row['decided_at'] ) : null,
		);
		if ( ! empty( $row['result']['error'] ) && is_array( $row['result']['error'] ) ) {
			$item['error'] = array(
				'code'    => (string) ( isset( $row['result']['error']['code'] ) ? $row['result']['error']['code'] : 'internal_error' ),
				'message' => (string) ( isset( $row['result']['error']['message'] ) ? $row['result']['error']['message'] : '' ),
			);
		}
		if ( ! empty( $row['result']['approval'] ) ) {
			$item['approval'] = 'required';
		}
		return $item;
	}

	/** @return string[] Every area the connection may read now. */
	public static function readable_areas() {
		$permissions = new Permissions();
		$areas       = array();
		foreach ( array_keys( ContentTypes::offered() ) as $type ) {
			if ( ContentTypes::MEDIA !== $type ) {
				$areas[] = 'content.' . $type;
			}
		}
		$areas = array_merge( $areas, Permissions::AREAS, array( 'full' ) );
		return array_values(
			array_filter(
				$areas,
				static function ( $area ) use ( $permissions ) {
					return $permissions->can( $area, 'read' );
				}
			)
		);
	}

	/**
	 * @param string $mysql UTC datetime.
	 * @return string
	 */
	private static function iso( $mysql ) {
		return mysql2date( 'Y-m-d\TH:i:s\Z', $mysql, false );
	}
}
