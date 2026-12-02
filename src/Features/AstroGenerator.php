<?php
/**
 * AstroGenerator.php
 *
 * Converts a crawled static site export directory into a valid Astro project.
 *
 * @package OpenPressToStatic\Features
 */

namespace OpenPressToStatic\Features;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AstroGenerator {

    /**
     * Converts a static HTML export directory into an Astro project export directory.
     *
     * @param string $source_dir Path to the directory containing crawled static HTML/assets.
     * @param string $dest_dir   Path where the Astro project will be generated.
     * @return bool|WP_Error True on success, WP_Error on failure.
     */
    public function generate( string $source_dir, string $dest_dir ) {
        if ( ! is_dir( $source_dir ) ) {
            return new \WP_Error( 'source_not_found', 'Source export directory does not exist.' );
        }

        if ( ! file_exists( $dest_dir ) ) {
            if ( ! wp_mkdir_p( $dest_dir ) ) {
                return new \WP_Error( 'dest_create_failed', 'Failed to create destination Astro project directory.' );
            }
        }

        // 1. Create package.json
        $package_json = json_encode( [
            'name'        => 'open-static-press-astro',
            'type'        => 'module',
            'version'     => '1.0.0',
            'private'     => true,
            'scripts'     => [
                'dev'   => 'astro dev',
                'start' => 'astro dev',
                'build' => 'astro build',
                'preview' => 'astro preview',
            ],
            'dependencies' => [
                'astro' => '^4.0.0',
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );

        if ( file_put_contents( $dest_dir . '/package.json', $package_json ) === false ) {
            return new \WP_Error( 'write_failed', 'Failed to write package.json for Astro project.' );
        }

        // 2. Create astro.config.mjs
        $astro_config = "import { defineConfig } from 'astro/config';\n\nexport default defineConfig({\n    site: 'https://example.com',\n});\n";
        if ( file_put_contents( $dest_dir . '/astro.config.mjs', $astro_config ) === false ) {
            return new \WP_Error( 'write_failed', 'Failed to write astro.config.mjs for Astro project.' );
        }

        // 3. Create directories: src/layouts, src/pages, public
        $layouts_dir = $dest_dir . '/src/layouts';
        $pages_dir   = $dest_dir . '/src/pages';
        $public_dir  = $dest_dir . '/public';

        if ( ! wp_mkdir_p( $layouts_dir ) || ! wp_mkdir_p( $pages_dir ) || ! wp_mkdir_p( $public_dir ) ) {
            return new \WP_Error( 'mkdir_failed', 'Failed to create Astro project subdirectories.' );
        }

        // 4. Create BaseLayout.astro
        $base_layout = <<<'ASTRO'
---
const { title = 'Static Site' } = Astro.props;
---
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>{title}</title>
    <slot name="head" />
</head>
<body>
    <slot />
</body>
</html>
ASTRO;

        if ( file_put_contents( $layouts_dir . '/BaseLayout.astro', $base_layout ) === false ) {
            return new \WP_Error( 'write_failed', 'Failed to write BaseLayout.astro.' );
        }

        // 5. Recursively scan source_dir and convert HTML files to .astro pages, copy other assets to public/
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator( $source_dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ( $iterator as $item ) {
            $sub_path = $iterator->getSubPathName();
            $target_path = $dest_dir . '/' . $sub_path;

            if ( $item->isDir() ) {
                if ( ! file_exists( $target_path ) ) {
                    wp_mkdir_p( $target_path );
                }
            } else {
                $ext = strtolower( pathinfo( $item->getFilename(), PATHINFO_EXTENSION ) );

                if ( $ext === 'html' ) {
                    $html_content = file_get_contents( $item->getRealPath() );
                    if ( $html_content === false ) {
                        continue;
                    }

                    // Extract title if present
                    $title = 'Static Site';
                    if ( preg_match( '/<title>(.*?)<\/title>/is', $html_content, $matches ) ) {
                        $title = trim( strip_tags( $matches[1] ) );
                    }

                    // Extract head extra contents and body contents if possible, or wrap whole HTML body
                    $body_content = $html_content;
                    $head_extras  = '';

                    if ( preg_match( '/<head[^>]*>(.*?)<\/head>/is', $html_content, $head_match ) ) {
                        // Keep stylesheet links or meta tags if needed, or put them in head slot
                        $head_extras = $head_match[1];
                    }

                    if ( preg_match( '/<body[^>]*>(.*?)<\/body>/is', $html_content, $body_match ) ) {
                        $body_content = $body_match[1];
                    }

                    // Escape backticks in body content to avoid breaking JS template literals if any (though Astro handles raw well)
                    // We will wrap in BaseLayout.astro
                    $astro_page = "---\nimport BaseLayout from '../layouts/BaseLayout.astro';\n---\n" .
                                  "<BaseLayout title=\"" . esc_attr( $title ) . "\">\n" .
                                  "    <Fragment slot=\"head\">\n" .
                                  "        <set:html value=\"" . htmlspecialchars( $head_extras, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . "\" />\n" .
                                  "    </Fragment>\n" .
                                  "    <set:html value=\"" . htmlspecialchars( $body_content, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . "\" />\n" .
                                  "</BaseLayout>\n";

                    // Determine pages path. If filename is index.html, map to index.astro.
                    // If path is about/index.html, map to about.astro or about/index.astro.
                    $path_info = pathinfo( $sub_path );
                    $dirname   = $path_info['dirname'] === '.' ? '' : $path_info['dirname'];
                    $filename  = $path_info['filename'];

                    if ( $filename === 'index' && $dirname === '' ) {
                        $astro_file_path = $pages_dir . '/index.astro';
                    } else {
                        if ( $dirname !== '' ) {
                            $target_page_dir = $pages_dir . '/' . $dirname;
                            if ( ! file_exists( $target_page_dir ) ) {
                                wp_mkdir_p( $target_page_dir );
                            }
                            if ( $filename === 'index' ) {
                                $astro_file_path = $target_page_dir . '/index.astro';
                            } else {
                                $astro_file_path = $target_page_dir . '/' . $filename . '.astro';
                            }
                        } else {
                            $astro_file_path = $pages_dir . '/' . $filename . '.astro';
                        }
                    }

                    file_put_contents( $astro_file_path, $astro_page );

                } else {
                    // Non-HTML assets (CSS, JS, images, fonts, json) go into public/
                    // e.g. public/css/style.css, public/search-index.json
                    $public_target = $public_dir . '/' . $sub_path;
                    $public_target_dir = dirname( $public_target );
                    if ( ! file_exists( $public_target_dir ) ) {
                        wp_mkdir_p( $public_target_dir );
                    }
                    copy( $item->getRealPath(), $public_target );
                }
            }
        }

        return true;
    }
}
