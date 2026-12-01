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

		// If target URL is empty, we can convert absolute site URLs to root-relative or leave domain-relative
		// For static sites, absolute paths matching $site_url can be replaced with $target_url (or relative).
		if ( $target_url !== '' && $target_url !== $site_url ) {
			// Replace escaped and unescaped variants
			$html = str_replace( $site_url, $target_url, $html );
			$html = str_replace( str_replace( 'https://', 'http://', $site_url ), str_replace( 'https://', 'http://', $target_url ), $html );
		}

		return $html;
	}
}
