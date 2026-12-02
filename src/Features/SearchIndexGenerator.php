<?php
/**
 * SearchIndexGenerator.php
 *
 * Generates search-index.json and bundles frontend search scripts (Fuse.js based).
 *
 * @package OpenPressToStatic\Features
 */

declare(strict_types=1);

namespace OpenPressToStatic\Features;

/**
 * Class SearchIndexGenerator
 *
 * Extracts titles, content snippets, and URLs from crawled pages to generate a JSON search index
 * and injects a lightweight frontend search script/asset.
 */
class SearchIndexGenerator {

	/**
	 * Generate search-index.json from crawled files in the export directory.
	 *
	 * @param string $export_dir Path to the directory containing static HTML files.
	 * @return bool True on success, false on failure.
	 */
	public static function generate_index( string $export_dir ): bool {
		if ( ! is_dir( $export_dir ) ) {
			return false;
		}

		$index_data = [];
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $export_dir, \RecursiveDirectoryIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file ) {
			if ( $file->isFile() && 'html' === strtolower( $file->getExtension() ) ) {
				$filepath = $file->getRealPath();
				$html = file_get_contents( $filepath );
				if ( false === $html ) {
					continue;
				}

				// Extract relative path from export dir for URL.
				$relative_path = str_replace( rtrim( $export_dir, '/' . DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR, '', $filepath );
				// Normalize windows backslashes.
				$relative_path = str_replace( '\\', '/', $relative_path );

				// Parse title.
				$title = '';
				if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $matches ) ) {
					$title = trim( html_entity_decode( wp_strip_all_tags( $matches[1] ) ) );
				}

				// Extract body text snippet.
				$body_text = '';
				if ( preg_match( '/<body[^>]*>(.*?)<\/body>/is', $html, $matches ) ) {
					// Strip scripts, styles, nav, footer if needed, or just strip tags.
					$clean_body = preg_replace( '/<script\b[^>]*>(.*?)<\/script>/is', '', $matches[1] );
					$clean_body = preg_replace( '/<style\b[^>]*>(.*?)<\/style>/is', '', $clean_body );
					$body_text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $clean_body ) ) );
					if ( mb_strlen( $body_text ) > 300 ) {
						$body_text = mb_substr( $body_text, 0, 300 ) . '...';
					}
				}

				$index_data[] = [
					'title'   => '' !== $title ? $title : basename( $relative_path ),
					'url'     => '/' . ltrim( $relative_path, '/' ),
					'content' => $body_text,
				];
			}
		}

		$json_path = rtrim( $export_dir, '/' . DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR . 'search-index.json';
		$json_encoded = wp_json_encode( $index_data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );

		if ( false === $json_encoded ) {
			return false;
		}

		$result = file_put_contents( $json_path, $json_encoded );

		// Also generate or copy frontend search widget script asset if needed.
		self::generate_search_script( $export_dir );

		return false !== $result;
	}

	/**
	 * Generate a lightweight frontend JavaScript snippet for search functionality using Fuse.js (or fallback vanilla search).
	 *
	 * @param string $export_dir Path to the export directory.
	 */
	private static function generate_search_script( string $export_dir ): void {
		$js_content = <<<'JS'
(function() {
    document.addEventListener('DOMContentLoaded', function() {
        const searchInput = document.getElementById('osp-search-input');
        const searchResults = document.getElementById('osp-search-results');
        if (!searchInput || !searchResults) return;

        let searchData = [];
        fetch('/search-index.json')
            .then(res => res.json())
            .then(data => {
                searchData = data;
            })
            .catch(err => console.error('Failed to load search index', err));

        searchInput.addEventListener('input', function(e) {
            const query = e.target.value.trim().toLowerCase();
            searchResults.innerHTML = '';
            if (query.length < 2) return;

            const filtered = searchData.filter(item => 
                item.title.toLowerCase().includes(query) || 
                item.content.toLowerCase().includes(query)
            ).slice(0, 10);

            if (filtered.length === 0) {
                searchResults.innerHTML = '<li>No results found</li>';
                return;
            }

            filtered.forEach(item => {
                const li = document.createElement('li');
                const a = document.createElement('a');
                a.href = item.url;
                a.textContent = item.title;
                li.appendChild(a);
                if (item.content) {
                    const p = document.createElement('p');
                    p.textContent = item.content;
                    li.appendChild(p);
                }
                searchResults.appendChild(li);
            });
        });
    });
})();
JS;

		$assets_dir = rtrim( $export_dir, '/' . DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR . 'assets';
		if ( ! is_dir( $assets_dir ) ) {
			wp_mkdir_p( $assets_dir );
		}
		file_put_contents( $assets_dir . '/osp-search.js', $js_content );
	}
}
