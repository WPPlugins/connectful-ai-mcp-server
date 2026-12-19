<?php
/**
 * Operation terms.list.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Content\ContentTypes;
use Connectful\Connector\Content\Terms;
use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Storage\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Terms of a taxonomy used by a content type the assistant may read. */
class TermsList implements Operation {

	const PER_PAGE = 50;

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		$input    = new Arguments( $args, array( 'taxonomy', 'search', 'page' ) );
		$taxonomy = (string) $input->text( 'taxonomy', 32, true );
		$search   = (string) $input->text( 'search', 200 );
		$page     = $input->positive( 'page', 1, 10000 );
		if ( ! $this->readable( $taxonomy ) ) {
			throw ApiError::not_allowed( 'No content type the assistant may read uses this taxonomy.' );
		}
		$query = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'search'     => $search,
			'number'     => self::PER_PAGE,
			'offset'     => ( $page - 1 ) * self::PER_PAGE,
			'orderby'    => 'name',
		);
		$terms = get_terms( $query );
		$total = wp_count_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'search'     => $search,
			)
		);
		$items = array();
		foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
			$items[] = array(
				'id'     => (int) $term->term_id,
				'name'   => $term->name,
				'slug'   => $term->slug,
				'parent' => (int) $term->parent,
				'count'  => (int) $term->count,
			);
		}
		return array(
			'items'    => $items,
			'page'     => $page,
			'per_page' => self::PER_PAGE,
			'total'    => is_wp_error( $total ) ? 0 : (int) $total,
		);
	}

	/**
	 * @param string $taxonomy Taxonomy key.
	 * @return bool
	 */
	private function readable( $taxonomy ) {
		$permissions = new Permissions();
		foreach ( array_keys( ContentTypes::offered() ) as $type ) {
			if ( ContentTypes::MEDIA !== $type && in_array( $taxonomy, Terms::taxonomies( $type ), true ) && $permissions->can( 'content.' . $type, 'read' ) ) {
				return true;
			}
		}
		return false;
	}
}
