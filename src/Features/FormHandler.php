<?php
/**
 * FormHandler.php
 *
 * Enterprise multi-form static webhook forwarder for static sites.
 *
 * @package OpenStaticPress\Features
 */

declare(strict_types=1);

namespace OpenStaticPress\Features;

class FormHandler {

	public static function process_export( string $export_dir, string $webhook_url = '' ): int {
		if ( ! is_dir( $export_dir ) ) {
			return 0;
		}

		$default_webhook = trim( $webhook_url );
		$has_any_form    = false;
		$count           = 0;

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $export_dir, \RecursiveDirectoryIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || 'html' !== strtolower( $file->getExtension() ) ) {
				continue;
			}

			$filepath = $file->getRealPath();
			if ( false === $filepath ) {
				continue;
			}

			$html = file_get_contents( $filepath );
			if ( false === $html ) {
				continue;
			}

			// Inject handler if page has a <form> AND either a global webhook or a per-form data-osp-webhook exists.
			$has_custom_webhook = false !== stripos( $html, 'data-osp-webhook=' );
			if ( false !== stripos( $html, '<form' ) && ( '' !== $default_webhook || $has_custom_webhook ) ) {
				$has_any_form = true;
				if ( false === stripos( $html, 'osp-form-handler.js' ) && false !== stripos( $html, '</body>' ) ) {
					$script_tag = '<script src="/assets/osp-form-handler.js" defer></script>';
					$html       = str_ireplace( '</body>', $script_tag . "\n</body>", $html );
					file_put_contents( $filepath, $html );
					$count++;
				}
			}
		}

		if ( $has_any_form ) {
			self::generate_handler_script( $export_dir, $default_webhook );
		}

		return $count;
	}

	private static function generate_handler_script( string $export_dir, string $webhook_url ): void {
		$sanitized_url = esc_url_raw( $webhook_url );

		$js_content = <<<JS
(function() {
  document.addEventListener('DOMContentLoaded', function() {
    const defaultWebhook = "{$sanitized_url}";
    const forms = document.querySelectorAll('form');

    forms.forEach((form, idx) => {
      if (form.hasAttribute('data-osp-ignore')) return;

      // Skip search forms or forms already posting to an external third-party URL unless overridden.
      const role = (form.getAttribute('role') || '').toLowerCase();
      if (role === 'search' || form.classList.contains('search-form') || form.hasAttribute('data-osp-search')) return;

      const formWebhook = (form.getAttribute('data-osp-webhook') || '').trim();
      const rawAction = (form.getAttribute('action') || '').trim();
      const isExternalAction = /^https?:\/\//i.test(rawAction) && !rawAction.includes(window.location.host);

      if (!formWebhook && isExternalAction) return;

      const targetWebhook = formWebhook || defaultWebhook;
      if (!targetWebhook) return;

      form.addEventListener('submit', function(e) {
        e.preventDefault();

        // Honeypot spam check
        const hp = form.querySelector('input[name="_gotcha"], input[name="honeypot"]');
        if (hp && hp.value) return;

        const formData = new FormData(form);
        const data = {
          _page_url: window.location.href,
          _form_id: form.id || form.getAttribute('name') || ('form-' + (idx + 1))
        };

        for (const key of formData.keys()) {
          if (key === '_gotcha' || key === 'honeypot') continue;
          const values = formData.getAll(key).filter(v => !(v instanceof File));
          data[key] = values.length > 1 ? values : (values[0] ?? '');
        }

        const submitButton = form.querySelector('[type="submit"], button:not([type="button"])');
        if (submitButton) submitButton.disabled = true;

        let statusMsg = form.querySelector('.osp-form-status');
        if (!statusMsg) {
          statusMsg = document.createElement('div');
          statusMsg.className = 'osp-form-status';
          statusMsg.setAttribute('role', 'status');
          statusMsg.setAttribute('aria-live', 'polite');
          statusMsg.style.marginTop = '12px';
          statusMsg.style.fontSize = '14px';
          form.appendChild(statusMsg);
        }
        statusMsg.textContent = form.getAttribute('data-osp-loading') || 'Submitting...';
        statusMsg.style.color = 'inherit';

        fetch(targetWebhook, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json'
          },
          body: JSON.stringify(data)
        })
        .then(response => {
          if (!response.ok) throw new Error('HTTP ' + response.status);
          const redirectUrl = form.getAttribute('data-osp-redirect');
          if (redirectUrl) {
            window.location.href = redirectUrl;
            return;
          }
          statusMsg.textContent = form.getAttribute('data-osp-success') || 'Thank you! Your submission has been received.';
          statusMsg.style.color = '#10b981';
          form.reset();
        })
        .catch(error => {
          console.error('PressToStatic form error:', error);
          statusMsg.textContent = form.getAttribute('data-osp-error') || 'Submission failed. Please try again.';
          statusMsg.style.color = '#ef4444';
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
