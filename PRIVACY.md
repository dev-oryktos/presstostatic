# Privacy Policy & Data Handling Disclosure

**Open Static Press** is designed with privacy and data sovereignty as core principles.

## Data Storage & Local Processing
- **100% Local Execution**: All crawling, DOM parsing, asset extraction, URL rewriting, static file generation, and zip archiving happen locally on your WordPress server.
- **Credential Storage**: Deployment API tokens (GitHub, Cloudflare, Netlify) and webhook URLs are stored securely in your WordPress database (`wp_options` table via WordPress Options API) and are never transmitted to any third-party server except when you explicitly trigger a deployment.

## External API Communications
Open Static Press communicates with external services **only** when explicitly requested by the administrator:
1. **Target Deployments**:
   - **GitHub API** (`api.github.com`): When pushing static files via the GitHub Trees API.
   - **Cloudflare API** (`api.cloudflare.com`): When uploading static ZIP archives to Cloudflare Pages.
   - **Netlify API** (`api.netlify.com`): When uploading static ZIP archives to Netlify.
2. **Form Webhooks**:
   - Forwards form submissions to your configured webhook URL (e.g. Formspree) asynchronously via client-side JavaScript.

## Telemetry & Tracking
- Open Static Press contains **zero** tracking scripts, **zero** telemetry collection, and **zero** external ad networks or analytics.
