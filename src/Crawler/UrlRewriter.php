<?php
/**
 * URL Rewriter, Production SEO Canonicalizer, PageSpeed Optimizer & WordPress Head Cleaner.
 *
 * @package OpenStaticPress
 */

declare(strict_types=1);

namespace OpenStaticPress\Crawler;

final class UrlRewriter {

	public static function process( string $html, string $site_url, string $target_url = '' ): string {
		if ( '' === trim( $html ) ) {
			return '';
		}

		if ( '' === $target_url ) {
			$target_url = (string) get_option( 'osp_production_url', '' );
			if ( '' === $target_url ) {
				$target_url = (string) get_option( 'osp_last_deploy_url', '' );
			}
		}

		$html = self::strip_wp_head_bloat( $html );
		$html = self::rewrite_urls( $html, $site_url, $target_url );
		$html = self::ensure_production_seo( $html, $target_url );
		$html = self::optimize_head_performance( $html );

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

		$url_regex = '/(?:https?:)?\/\/(?:' . $hosts_pattern . ')(?::\d+)?(\/[^"\'\s<>]*)?/i';
		$rewritten = preg_replace_callback(
			$url_regex,
			static function ( array $matches ): string {
				$path = $matches[1] ?? '/';
				return '' === $path ? '/' : $path;
			},
			$html
		);
		if ( null !== $rewritten ) {
			$html = $rewritten;
		}

		if ( '' !== $target_url ) {
			$escaped_target = str_replace( '/', '\/', $target_url );
			$escaped_regex  = '/https?:\\\/\\\/(?:' . $hosts_pattern . ')(?::\d+)?(\\\/[^"\'\s<>]*)?/i';
			$escaped_res    = preg_replace_callback(
				$escaped_regex,
				static function ( array $matches ) use ( $escaped_target ): string {
					$path = $matches[1] ?? '\/';
					return $escaped_target . $path;
				},
				$html
			);
			if ( null !== $escaped_res ) {
				$html = $escaped_res;
			}
		}

		$attr_regex = '/\b(href|src)=(["\'])([^"\']+\.(?:css|js|png|jpg|jpeg|webp|svg|ico|woff|woff2|ttf|eot))\?[^"\']*\2/i';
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

	public static function ensure_production_seo( string $html, string $target_url ): string {
		$target_url = rtrim( trim( $target_url ), '/' );

		if ( '' !== $target_url ) {
			$html = (string) preg_replace_callback(
				'/<link\b([^>]*\brel=["\']canonical["\'][^>]*)>/i',
				static function ( array $m ) use ( $target_url ): string {
					return '<link' . preg_replace( '/\bhref=(["\'])(\/[^"\']*)\1/i', 'href=$1' . $target_url . '$2$1', $m[1] ) . '>';
				},
				$html
			);

			$html = (string) preg_replace_callback(
				'/<meta\b([^>]*\b(?:property|name)=["\'](?:og:url|og:image|og:image:url|og:image:secure_url|twitter:image|twitter:image:src)["\'][^>]*)>/i',
				static function ( array $m ) use ( $target_url ): string {
					return '<meta' . preg_replace( '/\bcontent=(["\'])(\/[^"\']*)\1/i', 'content=$1' . $target_url . '$2$1', $m[1] ) . '>';
				},
				$html
			);
		}

		// Auto-inject <meta name="description"> if missing so Lighthouse SEO scores 100.
		if ( ! preg_match( '/<meta\b[^>]*\bname=["\']description["\']/i', $html ) ) {
			$desc = '';
			if ( preg_match( '/<p\b[^>]*>(.*?)<\/p>/is', $html, $p_match ) ) {
				$desc = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $p_match[1] ) ) );
			}
			if ( '' === $desc && preg_match( '/<title>(.*?)<\/title>/is', $html, $t_match ) ) {
				$desc = trim( wp_strip_all_tags( $t_match[1] ) );
			}
			if ( '' !== $desc ) {
				if ( strlen( $desc ) > 155 ) {
					$desc = substr( $desc, 0, 152 ) . '...';
				}
				$meta_tag = '<meta name="description" content="' . esc_attr( $desc ) . '" />';
				$html     = (string) preg_replace( '/<\/title>/i', "</title>\n" . $meta_tag, $html, 1 );
			}
		}

		// Ensure a valid favicon link exists so browsers never log a 404 console error.
		if ( ! preg_match( '/<link\b[^>]*\brel=["\'](?:shortcut )?icon["\']/i', $html ) ) {
			$default_icon = '<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 32 32%27%3E%3Crect width=%2732%27 height=%2732%27 rx=%278%27 fill=%27%230f172a%27/%3E%3Ccircle cx=%2716%27 cy=%2716%27 r=%277%27 fill=%27%2338bdf8%27/%3E%3C/svg%3E" type="image/svg+xml" />';
			$html         = (string) preg_replace( '/<\/head>/i', $default_icon . "\n</head>", $html, 1 );
		}

		return $html;
	}

	/**
	 * Make external Google Fonts stylesheets non-render-blocking to improve Mobile FCP & Speed Index.
	 */
	public static function optimize_head_performance( string $html ): string {
		$html = (string) preg_replace_callback(
			'/<link\b([^>]*href=["\']https:\/\/fonts\.googleapis\.com\/css2[^"\']*["\'][^>]*)>/i',
			static function ( array $m ): string {
				$attrs = $m[1];
				if ( str_contains( $attrs, 'onload=' ) ) {
					return '<link' . $attrs . '>';
				}
				$attrs = preg_replace( '/\bmedia=(["\'])all\1/i', 'media="print" onload="this.media=\'all\'"', $attrs );
				if ( ! str_contains( $attrs, 'onload=' ) ) {
					$attrs .= ' media="print" onload="this.media=\'all\'"';
				}
				return '<link' . $attrs . '>';
			},
			$html
		);

		return $html;
	}

	public static function rewrite_xml_or_robots( string $content, string $site_url, string $target_url = '' ): string {
		if ( '' === $target_url ) {
			$target_url = (string) get_option( 'osp_production_url', '' );
			if ( '' === $target_url ) {
				$target_url = (string) get_option( 'osp_last_deploy_url', '' );
			}
		}
		$target_url = rtrim( trim( $target_url ), '/' );
		if ( '' === $target_url ) {
			return $content;
		}

		$parsed_site    = parse_url( rtrim( $site_url, '/' ) );
		$site_host      = $parsed_site['host'] ?? '';
		$hosts_to_match = [ 'localhost', '127\.0\.0\.1' ];
		if ( '' !== $site_host ) {
			$hosts_to_match[] = preg_quote( $site_host, '/' );
		}
		$hosts_pattern = implode( '|', array_unique( $hosts_to_match ) );

		$url_regex = '/https?:\/\/(?:' . $hosts_pattern . ')(?::\d+)?(\/[^\s<>"]*)?/i';
		return (string) preg_replace_callback(
			$url_regex,
			static function ( array $matches ) use ( $target_url ): string {
				$path = $matches[1] ?? '/';
				return $target_url . ( '' === $path ? '/' : $path );
			},
			$content
		);
	}
}
