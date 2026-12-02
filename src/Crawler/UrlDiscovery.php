<?php
/**
 * URL Discovery engine using DOMDocument + CSS/Meta asset extraction.
 *
 * @package OpenStaticPress
 */

declare(strict_types=1);

namespace OpenStaticPress\Crawler;

final class UrlDiscovery {

	public static function discover( string $html, string $base_url ): array {
		if ( trim( $html ) === '' ) {
			return [];
		}

		$previous_value = libxml_use_internal_errors( true );
		$dom            = new \DOMDocument();
		$loaded         = $dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous_value );

		if ( ! $loaded ) {
			return [];
		}

		$discovered  = [];
		$parsed_base = parse_url( $base_url );
		$base_host   = $parsed_base['host'] ?? '';

		// 1. <a> tags (pages)
		foreach ( $dom->getElementsByTagName( 'a' ) as $link ) {
			$resolved = self::resolve_url( $link->getAttribute( 'href' ), $base_url );
			if ( '' !== $resolved && self::is_valid_crawlable( $resolved, $base_host ) ) {
				$discovered[] = [ 'url' => $resolved, 'type' => 'page' ];
			}
		}

		// 2. <img> & <source> tags (images & responsive srcset)
		foreach ( [ 'img', 'source' ] as $tag_name ) {
			foreach ( $dom->getElementsByTagName( $tag_name ) as $el ) {
				foreach ( [ 'src', 'data-src' ] as $attr ) {
					$val = $el->getAttribute( $attr );
					if ( '' !== $val ) {
						$resolved = self::resolve_url( $val, $base_url );
						if ( '' !== $resolved ) {
							$discovered[] = [ 'url' => $resolved, 'type' => 'asset' ];
						}
					}
				}
				foreach ( [ 'srcset', 'data-srcset' ] as $attr ) {
					$srcset = $el->getAttribute( $attr );
					if ( '' !== $srcset ) {
						foreach ( self::parse_srcset( $srcset ) as $srcset_url ) {
							$resolved = self::resolve_url( $srcset_url, $base_url );
							if ( '' !== $resolved ) {
								$discovered[] = [ 'url' => $resolved, 'type' => 'asset' ];
							}
						}
					}
				}
			}
		}

		// 3. <link> tags (stylesheets, site icons, apple-touch-icon, manifest, preloads)
		foreach ( $dom->getElementsByTagName( 'link' ) as $tag ) {
			$rel = strtolower( $tag->getAttribute( 'rel' ) );
			if ( in_array( $rel, [ 'canonical', 'alternate', 'shortlink', 'pingback', 'profile', 'edituri', 'wlwmanifest', 'https://api.w.org/' ], true ) ) {
				continue;
			}
			$resolved = self::resolve_url( $tag->getAttribute( 'href' ), $base_url );
			if ( '' !== $resolved ) {
				$discovered[] = [ 'url' => $resolved, 'type' => 'asset' ];
			}
		}

		// 4. <script> tags
		foreach ( $dom->getElementsByTagName( 'script' ) as $script ) {
			$resolved = self::resolve_url( $script->getAttribute( 'src' ), $base_url );
			if ( '' !== $resolved ) {
				$discovered[] = [ 'url' => $resolved, 'type' => 'asset' ];
			}
		}

		// 5. <meta> Open Graph & Twitter social card images
		foreach ( $dom->getElementsByTagName( 'meta' ) as $meta ) {
			$prop = strtolower( $meta->getAttribute( 'property' ) ?: $meta->getAttribute( 'name' ) );
			if ( in_array( $prop, [ 'og:image', 'og:image:url', 'og:image:secure_url', 'twitter:image', 'twitter:image:src', 'msapplication-tileimage' ], true ) ) {
				$resolved = self::resolve_url( $meta->getAttribute( 'content' ), $base_url );
				if ( '' !== $resolved ) {
					$discovered[] = [ 'url' => $resolved, 'type' => 'asset' ];
				}
			}
		}

		// 6. Inline style="background-image: url(...)" & <style> blocks
		if ( preg_match_all( '/url\(\s*["\']?([^"\'\)\s]+)["\']?\s*\)/i', $html, $matches ) ) {
			foreach ( $matches[1] as $css_url ) {
				if ( str_starts_with( $css_url, 'data:' ) ) {
					continue;
				}
				$resolved = self::resolve_url( $css_url, $base_url );
				if ( '' !== $resolved ) {
					$discovered[] = [ 'url' => $resolved, 'type' => 'asset' ];
				}
			}
		}

		$unique = [];
		foreach ( $discovered as $item ) {
			$unique[ $item['url'] ] = $item;
		}

		return array_values( $unique );
	}

	public static function resolve_url( string $url, string $base_url ): string {
		$url = trim( $url );
		if ( '' === $url || str_starts_with( $url, '#' ) || str_starts_with( $url, 'javascript:' ) || str_starts_with( $url, 'mailto:' ) || str_starts_with( $url, 'tel:' ) || str_starts_with( $url, 'data:' ) ) {
			return '';
		}

		$base_parts = parse_url( $base_url );
		if ( ! isset( $base_parts['scheme'], $base_parts['host'] ) ) {
			return '';
		}

		$scheme    = $base_parts['scheme'];
		$base_host = $base_parts['host'];
		$port      = isset( $base_parts['port'] ) ? ':' . $base_parts['port'] : '';
		$base_path = $base_parts['path'] ?? '/';

		$parsed_url = parse_url( $url );
		$url_scheme = $parsed_url['scheme'] ?? null;
		$url_host   = $parsed_url['host'] ?? null;

		if ( str_starts_with( $url, '//' ) ) {
			$host = $parsed_url['host'] ?? '';
			if ( '' === $host || 0 !== strcasecmp( $host, $base_host ) ) {
				return '';
			}
			return $scheme . ':' . $url;
		}

		if ( null !== $url_scheme ) {
			if ( null === $url_host || 0 !== strcasecmp( $url_host, $base_host ) ) {
				return '';
			}
			return $url;
		}

		if ( str_starts_with( $url, '/' ) ) {
			$path  = $parsed_url['path'] ?? '/';
			$query = isset( $parsed_url['query'] ) ? '?' . $parsed_url['query'] : '';
			if ( self::is_rejected_system_path( $path, $parsed_url['query'] ?? '' ) ) {
				return '';
			}
			return $scheme . '://' . $base_host . $port . $path . $query;
		}

		$path = dirname( $base_path );
		if ( DIRECTORY_SEPARATOR === $path || '.' === $path ) {
			$path = '';
		}
		$combined_path   = rtrim( $path, '/' ) . '/' . ltrim( $url, '/' );
		$normalized_path = self::normalize_path( $combined_path );
		$query           = isset( $parsed_url['query'] ) ? '?' . $parsed_url['query'] : '';

		if ( self::is_rejected_system_path( $normalized_path, $parsed_url['query'] ?? '' ) ) {
			return '';
		}

		return $scheme . '://' . $base_host . $port . $normalized_path . $query;
	}

	private static function is_rejected_system_path( string $path, string $query ): bool {
		$path_lower        = strtolower( $path );
		$rejected_prefixes = [ '/wp-json', '/xmlrpc.php', '/wp-admin', '/wp-login.php', '/feed' ];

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

	private static function normalize_path( string $path ): string {
		$parts     = explode( '/', $path );
		$absolutes = [];
		foreach ( $parts as $part ) {
			if ( '.' === $part || '' === $part ) {
				continue;
			}
			if ( '..' === $part ) {
				array_pop( $absolutes );
			} else {
				$absolutes[] = $part;
			}
		}
		return '/' . implode( '/', $absolutes );
	}

	private static function is_valid_crawlable( string $url, string $base_host ): bool {
		$parsed = parse_url( $url );
		$host   = $parsed['host'] ?? '';
		if ( 0 !== strcasecmp( $host, $base_host ) ) {
			return false;
		}

		$path         = $parsed['path'] ?? '';
		$ignored_exts = [ 'pdf', 'zip', 'tar', 'gz', 'dmg', 'exe', 'mp4', 'mp3', 'wav', 'ogg', 'webp', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'ico', 'css', 'js', 'woff', 'woff2', 'ttf', 'eot', 'xml', 'txt' ];
		$ext          = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( in_array( $ext, $ignored_exts, true ) ) {
			return false;
		}

		return true;
	}

	private static function parse_srcset( string $srcset ): array {
		$urls    = [];
		$entries = explode( ',', $srcset );
		foreach ( $entries as $entry ) {
			$entry = trim( $entry );
			if ( '' === $entry ) {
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
