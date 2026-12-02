<?php
/**
 * URL Rewriter and WordPress head bloat stripper.
 *
 * @package OpenPressToStatic
 */

declare(strict_types=1);

namespace OpenPressToStatic\Crawler;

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
                        $html = (string) preg_replace( $pattern, '', $html );
                }

                $html = (string) preg_replace( '/<script[^>]*type=["\']text\/javascript["\'][^>]*>[\s\S]*?wpemojiSettings[\s\S]*?<\/script>/i', '', $html );

                return $html;
        }

        /**
         * Rewrite site URL occurrences to target URL or root-relative paths.
         *
         * @param string $html HTML content.
         * @param string $site_url Site URL.
         * @param string $target_url Target URL.
         * @return string Rewritten HTML.
         */
        public static function rewrite_urls( string $html, string $site_url, string $target_url = '' ): string {
                $site_url   = rtrim( $site_url, '/' );
                $target_url = rtrim( $target_url, '/' );

                $parsed_site = parse_url( $site_url );
                $site_host   = $parsed_site['host'] ?? '';

                $hosts_to_match = [ 'localhost', '127\.0\.0\.1' ];
                if ( $site_host !== '' ) {
                        $hosts_to_match[] = preg_quote( $site_host, '/' );
                }
                $hosts_pattern = implode( '|', array_unique( $hosts_to_match ) );

                // 1. Rewrite full http(s):// or protocol-relative // internal URLs to root-relative paths.
                $url_regex = '/(?:https?:)?\/\/(?:' . $hosts_pattern . ')(?::\d+)?(\/[^"\'\s<>]*)?/i';
                $html = (string) preg_replace_callback(
                        $url_regex,
                        static function ( array $matches ) use ( $target_url ): string {
                                $path = $matches[1] ?? '/';
                                if ( $path === '' ) {
                                        $path = '/';
                                }
                                return $target_url !== '' ? $target_url . $path : $path;
                        },
                        $html
                );

                // 2. Strip ?ver=... query strings on static asset URLs inside href/src attributes safely.
                $attr_regex = '/\b(href|src)=(["\'])([^"\']+\.(?:css|js|png|jpg|jpeg|webp|svg|woff|woff2|ttf|eot))\?[^"\']*\2/i';
                $html = (string) preg_replace_callback(
                        $attr_regex,
                        static function ( array $matches ): string {
                                return $matches[1] . '=' . $matches[2] . $matches[3] . $matches[2];
                        },
                        $html
                );

                return $html;
        }
}
