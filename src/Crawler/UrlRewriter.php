<?php
/**
 * URL Rewriter and WordPress head bloat stripper.
 *
 * @package OpenStaticPress
 */

declare(strict_types=1);

namespace OpenStaticPress\Crawler;

/**
 * Rewrites absolute URLs in HTML/assets to static relative/absolute paths
 * and cleans up unnecessary WordPress header tags.
 */
final class UrlRewriter {
	/**
	 * Rewrite URLs in HTML content and strip WordPress head bloat.
	 *
	 * @param string $html HTML content.
	 * @param string $site_url The original site URL (e.g., https://example.com).
	 * @param string $target_url Optional target base URL or root-relative base.
	 * @return string Processed HTML.
	 */
	public static function process( string $html, string $site_url, string $target_url = '' ): string {
		if ( trim( $html ) === '' ) {
			return '';
		}

		$html = self::strip_wp_head_bloat( $html );
		$html = self::rewrite_urls( $html, $site_url, $target_url );

		return $html;
	}

	/**
	 * Strip unnecessary WordPress head bloat (emojis, wlwmanifest, rsd, shortlinks, REST links).
	 *
	 * @param string $html HTML content.
	 * @return string Cleaned HTML.
	 */
	public static function strip_wp_head_bloat( string $html ): string {
		// Remove WordPress emoji scripts and styles
		$patterns = [
			'/<script[^>]*>[\s\S]*?window\._wpemojiSettings[\s\S]*?<\/script>/i',
			'/<link[^>]*rel=["\']dns-prefetch["\'][^>]*>/i',
			'/<link[^>]*rel=["\']api\.w\.org["\'][^>]*>/i',
			'/<link[^>]*rel=["\']EditURI["\'][^>]*>/i',
			'/<link[^>]*rel=["\']wlwmanifest["\'][^>]*>/i',
			'/<link[^>]*rel=["\']shortlink["\'][^>]*>/i',
			'/<link[^>]*rel=["\']alternate["\'][^>]*type=["\']application\/json\+json["\'][^>]*>/i',
			'/<style[^>]*id=["\']wp-block-library-inline-css["\'][^>]*>[\s\S]*?<\/style>/i',
		];

		foreach ( $patterns as $pattern ) {
			$html = preg_replace( $pattern, '', $html );
		}

		// Remove inline emoji injection script if present
		$html = preg_replace( '/<script[^>]*type=["\']text\/javascript["\'][^>]*>[\s\S]*?wpemojiSettings[\s\S]*?<\/script>/i', '', $html );

		return $html;
	}

	/**
	 * Rewrite site URL occurrences to target URL or relative paths.
	 *
	 * @param string $html HTML content.
	 * @param string $site_url Site URL.
	 * @param string $target_url Target URL.
	 * @return string Rewritten HTML.
	 */
	public static function rewrite_urls( string $html, string $site_url, string $target_url = '' ): string {
		$site_url = rtrim( $site_url, '/' );
		$target_url = rtrim( $target_url, '/' );

		$parsed_site = parse_url( $site_url );
		$site_host = $parsed_site['host'] ?? '';

		// Hosts to match: site host, localhost, 127.0.0.1
		$hosts_to_match = [];
		if ( $site_host !== '' ) {
			$hosts_to_match[] = preg_quote( $site_host, '/' );
		}
		$hosts_to_match[] = 'localhost';
		$hosts_to_match[] = '127\.0\.0\.1';
		$hosts_pattern = implode( '|', array_unique( $hosts_to_match ) );

		// 1. Rewrite ALL internal URLs matching the site's host OR localhost/127.0.0.1 (requiring https?:// or // scheme prefix) into root-relative paths.
		$regex = '/(https?:\/\/|\/\/)(' . $hosts_pattern . ')(?::\d+)?(\/[^"\' >]*)?(\?[^"\' >]*)?/i';

		$html = preg_replace_callback( $regex, function( $matches ) use ( $target_url ) {
			$scheme = $matches[1] ?? '';
			$host = $matches[2] ?? '';
			$path = $matches[3] ?? '/';
			if ( $path === '' ) {
				$path = '/';
			}
			$query = $matches[4] ?? '';

			if ( $target_url !== '' ) {
				return rtrim( $target_url, '/' ) . $path . $query;
			}

			return $path . $query;
		}, $html );

		// 2. Strip query strings like ?ver=1.0.0 from static asset attributes (href/src/srcset) (.css, .js, .png, .jpg, .jpeg, .webp, .svg, .woff, .woff2, .ttf, .eot) without corrupting extensions or eating closing quotes.
		$asset_exts_pattern = '\.(css|js|png|jpg|jpeg|webp|svg|woff|woff2|ttf|eot)';
		$asset_regex = '/((?:href|src|srcset)=["\'])([^"\']+' . $asset_exts_pattern . ')\?[^"\']*(["\'])/i';
		$html = preg_replace_callback( $asset_regex, function( $matches ) {
			$attr_prefix = $matches[1];
			$base_url = $matches[2];
			$quote = $matches[3];
			return $attr_prefix . $base_url . $quote;
		}, $html );

		return $html;
	}
}
