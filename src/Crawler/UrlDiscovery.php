<?php
/**
 * URL Discovery engine using DOMDocument.
 *
 * @package OpenPressToStatic
 */

declare(strict_types=1);

namespace OpenPressToStatic\Crawler;

/**
 * Extracts internal and external URLs from HTML content for crawling and asset collection.
 */
final class UrlDiscovery {
	/**
	 * Extract all links, images, stylesheets, and scripts from HTML content.
	 *
	 * @param string $html The HTML content to parse.
	 * @param string $base_url The base URL for resolving relative links.
	 * @return array<int, array{url: string, type: string}> Array of discovered items with url and type.
	 */
	public static function discover( string $html, string $base_url ): array {
		if ( trim( $html ) === '' ) {
			return [];
		}

		// Suppress libxml warnings for malformed HTML.
		$previous_value = libxml_use_internal_errors( true );

		$dom = new \DOMDocument();
		// Load HTML into DOMDocument, encoding handling via meta or loadHTML options if needed.
		$loaded = $dom->loadHTML( '<? encoding "UTF-8"; ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );

		libxml_clear_errors();
		libxml_use_internal_errors( $previous_value );

		if ( ! $loaded ) {
			return [];
		}

		$discovered = [];
		$parsed_base = parse_url( $base_url );
		$base_scheme = $parsed_base['scheme'] ?? 'http';
		$base_host = $parsed_base['host'] ?? '';

		// 1. Extract <a> tags (pages/documents)
		$links = $dom->getElementsByTagName( 'a' );
		foreach ( $links as $link ) {
			/** @var \DOMElement $link */
			$href = $link->getAttribute( 'href' );
			$resolved = self::resolve_url( $href, $base_url );
			if ( $resolved !== '' && self::is_valid_crawlable( $resolved, $base_host ) ) {
				$discovered[] = [
					'url'  => $resolved,
					'type' => 'page',
				];
			}
		}

		// 2. Extract <img> tags (images)
		$images = $dom->getElementsByTagName( 'img' );
		foreach ( $images as $img ) {
			/** @var \DOMElement $img */
			$src = $img->getAttribute( 'src' );
			$resolved = self::resolve_url( $src, $base_url );
			if ( $resolved !== '' ) {
				$discovered[] = [
					'url'  => $resolved,
					'type' => 'asset',
				];
			}

			// Also check srcset if present
			$srcset = $img->getAttribute( 'srcset' );
			if ( $srcset !== '' ) {
				$srcset_urls = self::parse_srcset( $srcset );
				foreach ( $srcset_urls as $srcset_url ) {
					$resolved_srcset = self::resolve_url( $srcset_url, $base_url );
					if ( $resolved_srcset !== '' ) {
						$discovered[] = [
							'url'  => $resolved_srcset,
							'type' => 'asset',
						];
					}
				}
			}
		}

		// 3. Extract <link> tags (stylesheets, icons, etc.)
		$link_tags = $dom->getElementsByTagName( 'link' );
		foreach ( $link_tags as $tag ) {
			/** @var \DOMElement $tag */
			$href = $tag->getAttribute( 'href' );
			$resolved = self::resolve_url( $href, $base_url );
			if ( $resolved !== '' ) {
				$discovered[] = [
					'url'  => $resolved,
					'type' => 'asset',
				];
			}
		}

		// 4. Extract <script> tags (scripts)
		$scripts = $dom->getElementsByTagName( 'script' );
		foreach ( $scripts as $script ) {
			/** @var \DOMElement $script */
			$src = $script->getAttribute( 'src' );
			$resolved = self::resolve_url( $src, $base_url );
			if ( $resolved !== '' ) {
				$discovered[] = [
					'url'  => $resolved,
					'type' => 'asset',
				];
			}
		}

		// Deduplicate by URL
		$unique = [];
		foreach ( $discovered as $item ) {
			$unique[ $item['url'] ] = $item;
		}

		return array_values( $unique );
	}

	/**
	* Resolve a relative URL against a base URL.
	*
	* @param string $url The target URL (relative or absolute).
	* @param string $base_url The base URL.
	* @return string Resolved absolute URL or empty string if invalid.
	*/
	public static function resolve_url( string $url, string $base_url ): string {
		$url = trim( $url );
		if ( $url === '' || str_starts_with( $url, '#' ) || str_starts_with( $url, 'javascript:' ) || str_starts_with( $url, 'mailto:' ) || str_starts_with( $url, 'tel:' ) ) {
			return '';
		}

		// Parse base URL components
		$base_parts = parse_url( $base_url );
		if ( ! isset( $base_parts['scheme'], $base_parts['host'] ) ) {
			return '';
		}

		$scheme = $base_parts['scheme'];
		$base_host = $base_parts['host'];
		$port = isset( $base_parts['port'] ) ? ':' . $base_parts['port'] : '';
		$base_path = $base_parts['path'] ?? '/';

		$parsed_url = parse_url( $url );
		$url_scheme = $parsed_url['scheme'] ?? null;
		$url_host = $parsed_url['host'] ?? null;

		// Protocol-relative URL starting with '//'
		if ( str_starts_with( $url, '//' ) ) {
			$host = $parsed_url['host'] ?? '';
			if ( $host === '' || strcasecmp( $host, $base_host ) !== 0 ) {
				return '';
			}
			return $scheme . ':' . $url;
		}

		// If absolute URL, verify host matches base host (reject external hosts like fonts.googleapis.com)
		if ( $url_scheme !== null ) {
			if ( $url_host === null || strcasecmp( $url_host, $base_host ) !== 0 ) {
				return '';
			}
			return $url;
		}

		// Root-relative URL
		if ( str_starts_with( $url, '/' ) ) {
			$path = $parsed_url['path'] ?? '/';
			$query = isset( $parsed_url['query'] ) ? '?' . $parsed_url['query'] : '';
			$fragment = isset( $parsed_url['fragment'] ) ? '#' . $parsed_url['fragment'] : '';
			
			// Check WordPress system paths to reject
			if ( self::is_rejected_system_path( $path, $parsed_url['query'] ?? '' ) ) {
				return '';
			}

			return $scheme . '://' . $base_host . $port . $path . $query . $fragment;
		}

		// Relative to current directory
		$path = dirname( $base_path );
		if ( $path === DIRECTORY_SEPARATOR || $path === '.' ) {
			$path = '';
		}
		$combined_path = rtrim( $path, '/' ) . '/' . ltrim( $url, '/' );

		// Normalize path traversal (e.g. /a/b/../c -> /a/c)
		$normalized_path = self::normalize_path( $combined_path );

		$query = isset( $parsed_url['query'] ) ? '?' . $parsed_url['query'] : '';
		$fragment = isset( $parsed_url['fragment'] ) ? '#' . $parsed_url['fragment'] : '';

		if ( self::is_rejected_system_path( $normalized_path, $parsed_url['query'] ?? '' ) ) {
			return '';
		}

		return $scheme . '://' . $base_host . $port . $normalized_path . $query . $fragment;
	}

	/**
	 * Check if a path or query is a WordPress system path or route that should be rejected.
	 *
	 * @param string $path URL path.
	 * @param string $query URL query string.
	 * @return bool True if rejected.
	 */
	private static function is_rejected_system_path( string $path, string $query ): bool {
		$path_lower = strtolower( $path );
		$rejected_prefixes = [
			'/wp-json',
			'/xmlrpc.php',
			'/wp-admin',
			'/wp-login.php',
			'/feed',
		];

		foreach ( $rejected_prefixes as $prefix ) {
			if ( str_starts_with( $path_lower, $prefix ) ) {
				return true;
			}
		}

		if ( str_contains( $query, 'rest_route=' ) || str_contains( $query, 'rsd' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Normalize a URL path.
	 *
	 * @param string $path Path to normalize.
	 * @return string Normalized path.
	 */
	private static function normalize_path( string $path ): string {
		$parts = explode( '/', $path );
		$absolutes = [];
		foreach ( $parts as $part ) {
			if ( $part === '.' || $part === '' ) {
				continue;
			}
			if ( $part === '..' ) {
				array_pop( $absolutes );
			} else {
				$absolutes[] = $part;
			}
		}
		return '/' . implode( '/', $absolutes );
	}

	/**
	 * Check if a discovered URL should be crawled as an internal page.
	 *
	 * @param string $url Resolved URL.
	 * @param string $base_host Base host to restrict internal crawling.
	 * @return bool True if valid crawlable page.
	 */
	private static function normalize_host_check( string $url, string $base_host ): bool {
		$parsed = parse_url( $url );
		$host = $parsed['host'] ?? '';
		return strcasecmp( $host, $base_host ) === 0;
	}

	/**
	 * Wrapper for internal host check or filter logic.
	 *
	 * @param string $url Resolved URL.
	 * @param string $base_host Base host.
	 * @return bool
	 */
	private static function is_valid_crawlable( string $url, string $base_host ): bool {
		if ( ! self::normalize_host_check( $url, $base_host ) ) {
			return false;
		}

		// Ignore typical binary / non-html extensions for page discovery
		$path = parse_url( $url, PHP_URL_PATH ) ?? '';
		$ignored_exts = [ 'pdf', 'zip', 'tar', 'gz', 'dmg', 'exe', 'mp4', 'mp3', 'wav', 'ogg', 'webp', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'ico', 'css', 'js', 'woff', 'woff2', 'ttf', 'eot' ];
		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( in_array( $ext, $ignored_exts, true ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Parse srcset attribute values.
	 *
	 * @param string $srcset srcset attribute content.
	 * @return array<int, string> Array of URLs.
	 */
	private static function parse_srcset( string $srcset ): array {
		$urls = [];
		$entries = explode( ',', $srcset );
		foreach ( $entries as $entry ) {
			$entry = trim( $entry );
			if ( $entry === '' ) {
				continue;
			}
			$parts = preg_split( '/\s+/', $entry );
			if ( ! empty( $parts[0] ) ) {
				$urls[] = $parts[0];
			}
		}
		return $urls;
	}
}
