<?php
/**
 * CSS Asset Extractor using regular expressions.
 *
 * @package OpenPressToStatic
 */

declare(strict_types=1);

namespace OpenPressToStatic\Crawler;

/**
 * Extracts url(...) references from CSS stylesheets for asset crawling.
 */
final class CssAssetExtractor {
	/**
	 * Extract all asset URLs referenced via url(...) in CSS content.
	 *
	 * @param string $css The CSS content to parse.
	 * @param string $base_url The base URL of the CSS file for resolving relative links.
	 * @return array<int, string> Array of discovered asset absolute URLs.
	 */
	public static function extract( string $css, string $base_url ): array {
		if ( trim( $css ) === '' ) {
			return [];
		}

		// Regex to match url(...) in CSS. Matches single quotes, double quotes, or unquoted values.
		$pattern = '/url\s*\(\s*(["\']?)([^"\']+)\1\s*\)/i';

		if ( ! preg_match_all( $pattern, $css, $matches, PREG_SET_ORDER ) ) {
			return [];
		}

		$discovered = [];
		foreach ( $matches as $match ) {
			$raw_url = trim( $match[2] ?? '' );
			if ( $raw_url === '' ) {
				continue;
			}

			// Skip data URIs or fragment-only links
			if ( str_starts_with( $raw_url, 'data:' ) || str_starts_with( $raw_url, '#' ) ) {
				continue;
			}

			$resolved = UrlDiscovery::resolve_url( $raw_url, $base_url );
			if ( $resolved !== '' ) {
				$discovered[] = $resolved;
			}
		}

		return array_values( array_unique( $discovered ) );
	}
}
