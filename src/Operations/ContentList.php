<?php
/**
 * Operation content.list.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Content\Access;
use Connectful\Connector\Content\ContentTypes;
use Connectful\Connector\Content\MediaQuery;
use Connectful\Connector\Content\PostSummary;
use Connectful\Connector\Storage\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Lists visible items of one type. */
class ContentList implements Operation {

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		$input    = new Arguments( $args, array( 'type', 'search', 'status', 'page', 'per_page' ) );
		$type     = $input->choice( 'type', array_keys( ContentTypes::offered() ) );
		$media    = ContentTypes::MEDIA === $type;
		$status   = $input->choice( 'status', $media ? array( 'any' ) : array_merge( Access::STATUSES, array( 'any' ) ), 'any' );
		$search   = $input->text( 'search', 200 );
		$page     = $input->positive( 'page', 1, 10000 );
		$per_page = $input->positive( 'per_page', 20, 50 );
		( new Permissions() )->demand( Access::area( $type ), 'read' );

		$statuses = 'any' === $status ? Access::STATUSES : array( $status );
		$query    = array(
			'post_type'           => $type,
			'post_status'         => $media ? array( 'inherit' ) : $statuses,
			'has_password'        => false,
			's'                   => (string) $search,
			'paged'               => $page,
			'posts_per_page'      => $per_page,
			'orderby'             => 'modified',
			'order'               => 'DESC',
			'ignore_sticky_posts' => true,
		);
		$found    = $media ? MediaQuery::run( $query ) : new \WP_Query( $query );

		return array(
			'items'    => $this->items( $found->posts, $type, $context->admin_id() ),
			'page'     => $page,
			'per_page' => $per_page,
			'total'    => (int) $found->found_posts,
		);
	}

	/**
	 * Checked again per item: another plugin may widen the query.
	 *
	 * @param \WP_Post[] $posts    Query result.
	 * @param string     $type     Requested type.
	 * @param int        $admin_id Connecting admin.
	 * @return array[]
	 */
	private function items( array $posts, $type, $admin_id ) {
		$items = array();
		foreach ( $posts as $post ) {
			if ( Access::is_visible( $post ) && $post->post_type === $type && user_can( $admin_id, 'edit_post', $post->ID ) ) {
				$items[] = PostSummary::of( $post );
			}
		}
		return $items;
	}
}
