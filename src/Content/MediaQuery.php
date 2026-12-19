<?php
/**
 * Keeps files of hidden content out of media queries.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Filtering in SQL, so that search results and totals do not reveal hidden files either. */
class MediaQuery {

	const FLAG = 'connectful_open_media';

	/**
	 * @param array $args WP_Query arguments.
	 * @return \WP_Query
	 */
	public static function run( array $args ) {
		$args[ self::FLAG ]       = true;
		$args['suppress_filters'] = false;
		add_filter( 'posts_where', array( self::class, 'where' ), 10, 2 );
		$query = new \WP_Query( $args );
		remove_filter( 'posts_where', array( self::class, 'where' ), 10 );
		return $query;
	}

	/**
	 * Unattached, or attached to visible content of an offered type. Same rule as Access::is_visible().
	 *
	 * @param string    $where SQL.
	 * @param \WP_Query $query Query being built.
	 * @return string
	 */
	public static function where( $where, $query ) {
		global $wpdb;
		if ( ! $query->get( self::FLAG ) ) {
			return $where;
		}
		$types  = array_values( array_diff( array_keys( ContentTypes::offered() ), array( ContentTypes::MEDIA ) ) );
		$values = array_merge( $types, Access::STATUSES );
		$type   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$state  = implode( ',', array_fill( 0, count( Access::STATUSES ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Only table names and %s lists are interpolated.
		return $where . $wpdb->prepare( " AND ( {$wpdb->posts}.post_parent = 0 OR {$wpdb->posts}.post_parent IN ( SELECT ID FROM {$wpdb->posts} WHERE post_type IN ($type) AND post_status IN ($state) AND post_password = '' ) )", $values );
	}
}
