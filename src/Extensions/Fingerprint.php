<?php
/**
 * Identity of an installed plugin or theme on disk.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Extensions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A hash of every file (relative path, size, modification time, content hash): a copy installed again in
 * between has new times even with the same content. Undoing an install deletes the folder only when
 * it is still exactly what was installed, so the owner's own copy is never removed.
 */
class Fingerprint {

	const MAX_FILES = 5000;

	/**
	 * @param string $path Folder, or a single plugin file.
	 * @return string 64 hex characters, or '' when missing or too large to check (undo is then refused).
	 */
	public static function of( $path ) {
		$real = realpath( $path );
		if ( false === $real ) {
			return '';
		}
		if ( is_file( $real ) ) {
			return hash( 'sha256', basename( $real ) . "\n" . filesize( $real ) . "\n" . filemtime( $real ) . "\n" . hash_file( 'sha256', $real ) );
		}
		$lines = array();
		$base  = strlen( rtrim( $real, '/\\' ) ) + 1;
		try {
			$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $real, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $files as $file ) {
				if ( ! $file->isFile() ) {
					continue;
				}
				if ( count( $lines ) >= self::MAX_FILES ) {
					return '';
				}
				$name    = str_replace( '\\', '/', substr( $file->getPathname(), $base ) );
				$lines[] = $name . "\t" . $file->getSize() . "\t" . $file->getMTime() . "\t" . hash_file( 'sha256', $file->getPathname() );
			}
		} catch ( \Exception $error ) {
			return '';
		}
		sort( $lines, SORT_STRING );
		return hash( 'sha256', implode( "\n", $lines ) );
	}
}
