<?php
/**
 * FormHandler.php
 *
 * Provides static JS webhook forwarder / form handler script injection for static sites.
 *
 * @package OpenStaticPress\Features
 */

declare(strict_types=1);

namespace OpenStaticPress\Features;

/**
 * Class FormHandler
 *
 * Injects a lightweight client-side script into static HTML exports to intercept form submissions
 * and forward them asynchronously to a configured webhook endpoint (e.g. Formspree, Basin, Getform, or custom API).
 */
class FormHandler {

	/**
	 * Inject form handler script into generated HTML files or export assets.
	 *
	 * @param string $export_dir Path to the directory containing static HTML files.
	 * @param string $webhook_url Default webhook URL to forward form submissions to.
	 * @return int Number of HTML files processed.
	 */
	public static function process_export( string $export_dir, string $webhook_url = '' ): int {
		if ( ! is_dir( $export_dir ) ) {
			return 0;
		}

		if ( '' === trim( $webhook_url ) ) {
			return 0;
		}
		self::generate_handler_script( $export_dir, $webhook_url );

		$count = 0;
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

				$modified = false;

				// Check if forms exist in HTML and inject form handler script if not already present.
				if ( false !== stripos( $html, '<form' ) && false === stripos( $html, 'osp-form-handler.js' ) ) {
					// Inject script right before closing </body> tag.
					$script_tag = '<script src="/assets/osp-form-handler.js" defer></script>';
					if ( false !== stripos( $html, '</body>' ) ) {
						$html = str_ireplace( '</body>', $script_tag . "\n</body>", $html );
						$modified = true;
					}
				}

				if ( $modified ) {
					file_put_contents( $filepath, $html );
					$count++;
				}
			}
		}

		return $count;
	}

	/**
	 * Generate the frontend form handler JavaScript asset.
	 *
	 * @param string $export_dir Path to the export directory.
	 * @param string $webhook_url Webhook endpoint URL.
	 */
	private static function generate_handler_script( string $export_dir, string $webhook_url ): void {
		$sanitized_url = esc_url_raw( $webhook_url );
		
		$js_content = <<<JS
(function() {
    document.addEventListener('DOMContentLoaded', function() {
        const webhookUrl = "{$sanitized_url}";
        if (!webhookUrl) return;

        const forms = document.querySelectorAll('form');
        forms.forEach(form => {
            // Prevent handling if form already has action pointing elsewhere or explicitly opted out
            if (form.hasAttribute('data-osp-ignore')) return;

            form.addEventListener('submit', function(e) {
                e.preventDefault();
                const formData = new FormData(form);
                const data = {};
                formData.forEach((value, key) => { data[key] = value; });

                const submitButton = form.querySelector('[type="submit"]');
                if (submitButton) submitButton.disabled = true;

                let statusMsg = form.querySelector('.osp-form-status');
                if (!statusMsg) {
                    statusMsg = document.createElement('div');
                    statusMsg.className = 'osp-form-status';
                    form.appendChild(statusMsg);
                }
                statusMsg.textContent = 'Submitting...';
                statusMsg.style.color = 'inherit';

                fetch(webhookUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(data)
                })
                .then(response => {
                    if (response.ok) {
                        statusMsg.textContent = 'Thank you! Your message has been sent successfully.';
                        statusMsg.style.color = 'green';
                        form.reset();
                    } else {
                        throw new Error('Server returned status ' + response.status);
                    }
                })
                .catch(error => {
                    console.error('Form submission error:', error);
                    statusMsg.textContent = 'Oops! There was a problem submitting your form. Please try again later.';
                    statusMsg.style.color = 'red';
                })
                .finally(() => {
                    if (submitButton) submitButton.disabled = false;
                });
            });
        });
    });
})();
JS;

		$assets_dir = rtrim( $export_dir, '/' . DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR . 'assets';
		if ( ! is_dir( $assets_dir ) ) {
			wp_mkdir_p( $assets_dir );
		}
		file_put_contents( $assets_dir . '/osp-form-handler.js', $js_content );
	}
}
