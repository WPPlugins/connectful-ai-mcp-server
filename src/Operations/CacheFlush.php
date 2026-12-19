<?php
/**
 * Operation site.cache_flush.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The object cache plus the page caches of known plugins, through their own public purge calls only. */
class CacheFlush extends SiteMaintenance {

	/** {@inheritDoc} */
	protected function label() {
		return 'cache';
	}

	/** {@inheritDoc} */
	protected function flush() {
		$flushed = array();
		if ( wp_cache_flush() ) {
			$flushed[] = 'object_cache';
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$flushed[] = 'wp_rocket';
		}
		if ( defined( 'LSCWP_V' ) || has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own documented purge hook.
			$flushed[] = 'litespeed';
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
			$flushed[] = 'w3_total_cache';
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
			$flushed[] = 'wp_super_cache';
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
			$flushed[] = 'sg_optimizer';
		}
		if ( class_exists( '\autoptimizeCache' ) && method_exists( '\autoptimizeCache', 'clearall' ) ) {
			\autoptimizeCache::clearall();
			$flushed[] = 'autoptimize';
		}
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache( true );
			$flushed[] = 'wp_fastest_cache';
		}
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) && method_exists( \Elementor\Plugin::$instance->files_manager, 'clear_cache' ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
			$flushed[] = 'elementor_css';
		}
		return $flushed;
	}
}
