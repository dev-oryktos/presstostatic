<?php
/**
 * Zip Deployer for PressToStatic.
 *
 * @package OpenPressToStatic
 */

declare(strict_types=1);

namespace OpenPressToStatic\Deployers;

/**
 * Bundles crawled static files into a downloadable Zip archive using ZipArchive.
 */
final class ZipDeployer {
	/**
	 * Export crawled files into a zip archive.
	 *
	 * @param string $output_path Absolute path where the zip file should be created.
	 * @param string $source_dir Absolute path of the directory containing crawled static files.
	 * @return bool True on success, false on failure.
	 */
	public static function export( string $output_path, string $source_dir ): bool {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return false;
		}

		$zip = new \ZipArchive();
		if ( $zip->open( $output_path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) !== true ) {
			return false;
		}

		$source_dir = rtrim( $source_dir, '/\\' );
		if ( ! is_dir( $source_dir ) ) {
			$zip->close();
			return false;
		}

		$files = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $source_dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::LEAVES_ONLY
		);

		foreach ( $files as $file ) {
			if ( ! $file->isFile() ) {
				continue;
			}

			$file_path = $file->getRealPath();
			if ( false === $file_path ) {
				continue;
			}

			$relative_path = substr( $file_path, strlen( $source_dir ) + 1 );
			// Normalize Windows backslashes if any
			$relative_path = str_replace( '\\', '/', $relative_path );

			$zip->addFile( $file_path, $relative_path );
		}

		return $zip->close();
	}
}
