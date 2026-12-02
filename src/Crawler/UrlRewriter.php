<?php
/**
 * URL Rewriter and WordPress head bloat stripper.
 *
 * @package OpenStaticPress
 */

declare(strict_types=1);

namespace OpenStaticPress\Crawler;

final class UrlRewriter {

	public static function process( string $html, string $site_url, string $target_url = '' ): string {
		if ( trim( $html ) === '' ) {
			return '';
		}

		$html = self::strip_wp_head_bloat( $html );
		$html = self::rewrite_urls( $html, $site_url, $target_url );

		return $html;
	}

	public static function strip_wp_head_bloat( string $html ): string {
		$patterns = [
			'/<script\b[^>]*>(?:(?!<\/script>)[\s\S])*?window\._wpemojiSettings(?:(?!<\/script>)[\s\S])*?<\/script>/i',
			'/<script\b[^>]*>(?:(?!<\/script>)[\s\S])*?wpemojiSettings(?:(?!<\/script>)[\s\S])*?<\/script>/i',
			'/<link[^>]*rel=["\']dns-prefetch["\'][^>]*>/i',
			'/<link[^>]*rel=["\']api\.w\.org["\'][^>]*>/i',
			'/<link[^>]*rel=["\']EditURI["\'][^>]*>/i',
			'/<link[^>]*rel=["\']wlwmanifest["\'][^>]*>/i',
			'/<link[^>]*rel=["\']shortlink["\'][^>]*>/i',
			'/<link[^>]*rel=["\']alternate["\'][^>]*type=["\']application\/json\+json["\'][^>]*>/i',
			'/<style[^>]*id=["\']wp-block-library-inline-css["\'][^>]*>(?:(?!<\/style>)[\s\S])*?<\/style>/i',
		];

		foreach ( $patterns as $pattern ) {
			$result = preg_replace( $pattern, '', $html );
			if ( null !== $result ) {
				$html = $result;
			}
		}

		return $html;
	}

	public static function rewrite_urls( string $html, string $site_url, string $target_url = '' ): string {
		$site_url   = rtrim( $site_url, '/' );
		$target_url = rtrim( $target_url, '/' );

		$parsed_site = parse_url( $site_url );
		$site_host   = $parsed_site['host'] ?? '';

		$hosts_to_match = [ 'localhost', '127\.0\.0\.1' ];
		if ( '' !== $site_host ) {
			$hosts_to_match[] = preg_quote( $site_host, '/' );
		}
		$hosts_pattern = implode( '|', array_unique( $hosts_to_match ) );

		// 1. Rewrite internal URLs to root-relative paths.
		$url_regex = '/(?:https?:)?\/\/(?:' . $hosts_pattern . ')(?::\d+)?(\/[^"\'\s<>]*)?/i';
		$rewritten = preg_replace_callback(
			$url_regex,
			static function ( array $matches ) use ( $target_url ): string {
				$path = $matches[1] ?? '/';
				if ( '' === $path ) {
					$path = '/';
				}
				return '' !== $target_url ? $target_url . $path : $path;
			},
			$html
		);
		if ( null !== $rewritten ) {
			$html = $rewritten;
		}

		// 2. Strip ?ver=... query strings on static asset URLs inside href/src attributes safely.
		$attr_regex = '/\b(href|src)=(["\'])([^"\']+\.(?:css|js|png|jpg|jpeg|webp|svg|woff|woff2|ttf|eot))\?[^"\']*\2/i';
		$cleaned    = preg_replace_callback(
			$attr_regex,
			static function ( array $matches ): string {
				return $matches[1] . '=' . $matches[2] . $matches[3] . $matches[2];
			},
			$html
		);
		if ( null !== $cleaned ) {
			$html = $cleaned;
		}

		return $html;
	}
}
