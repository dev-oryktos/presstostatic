(function () {
  const root = document.getElementById('osp-admin-root');
  if (!root || typeof window.ospAdminData === 'undefined') return;

  const { restUrl, nonce } = window.ospAdminData;

  const state = {
    tab: 'publish',
    busy: false,
    stepStatus: { 1: 'idle', 2: 'idle', 3: 'idle' },
    logs: ['Ready. Click "Publish Site Now" to crawl, build static HTML, and deploy to your edge target.'],
    notice: null,
    updateInfo: {
      current_version: '1.0.0',
      latest_version: '1.0.0',
      has_update: false,
      release_url: ''
    },
    status: {
      total_urls: 0,
      crawled_urls: 0,
      pending_jobs: 0,
      last_deploy_url: ''
    },
    settings: {
      export_format: 'html',
      deployer_type: 'cloudflare_workers',
      cf_account_id: '',
      cf_project: '',
      cf_token: '',
      has_token: false,
      production_url: '',
      production_url: '',
      form_webhook_url: '',
      auto_update: false
    }
  };

  function addLog(msg) {
    const ts = new Date().toLocaleTimeString();
    state.logs.push(`[${ts}] ${msg}`);
    render();
  }

  async function api(path, method = 'GET', body = null) {
    const opts = {
      method,
      headers: {
        'X-WP-Nonce': nonce,
        'Content-Type': 'application/json'
      }
    };
    if (body) opts.body = JSON.stringify(body);
    const res = await fetch(`${restUrl}${path}`, opts);
    const json = await res.json();
    if (!res.ok || json.success === false) {
      throw new Error(json.message || `Request failed (${res.status})`);
    }
    return json;
  }

  async function loadInitial() {
    try {
      const [stRes, cfgRes] = await Promise.all([
        api('/status').catch(() => null),
        api('/settings').catch(() => null)
      ]);
      const st = stRes && stRes.data ? stRes.data : stRes;
      const cfg = cfgRes && cfgRes.data ? cfgRes.data : cfgRes;

      if (st) {
        state.status.total_urls = Number(st.total_urls || 0);
        state.status.crawled_urls = Number(st.crawled_urls || 0);
        state.status.pending_jobs = Number(st.pending_jobs || 0);
        if (st.last_deploy_url) state.status.last_deploy_url = st.last_deploy_url;
        if (st.version) state.updateInfo.current_version = st.version;
      }
      if (cfg) {
        state.settings.export_format = cfg.export_format === 'astro' ? 'astro' : 'html';
        state.settings.deployer_type = cfg.deployer_type || 'cloudflare_workers';
        state.settings.cf_account_id = cfg.cf_account_id || '';
        state.settings.cf_project = cfg.cf_project || '';
        state.settings.production_url = cfg.production_url || '';
        state.settings.production_url = cfg.production_url || '';
        state.settings.form_webhook_url = cfg.form_webhook_url || '';
        state.settings.auto_update = Boolean(cfg.auto_update);
        state.settings.has_token = Boolean(cfg.has_cf_token);
        if (cfg.last_deploy_url) state.status.last_deploy_url = cfg.last_deploy_url;
      }
    } catch (e) {}
    render();
  }

  async function checkUpdates() {
    if (state.busy) return;
    state.busy = true;
    state.notice = null;
    render();
    try {
      const res = await api('/check-update', 'POST');
      const info = res.data || res;
      Object.assign(state.updateInfo, info);
      if (info.has_update) {
        state.notice = {
          type: 'success',
          text: `PressToStatic v${info.latest_version} is available! Update directly from Plugins → Installed Plugins or enable Auto-Updates.`
        };
        addLog(`New release found: v${info.latest_version} (current: v${info.current_version}).`);
      } else {
        state.notice = {
          type: 'success',
          text: `You are running the latest version (v${info.current_version}).`
        };
        addLog(`Plugin is up to date (v${info.current_version}).`);
      }
    } catch (err) {
      state.notice = { type: 'error', text: err.message };
    } finally {
      state.busy = false;
      render();
    }
  }

  async function runStep(stepNum) {
    state.stepStatus[stepNum] = 'active';
    render();
    try {
      if (stepNum === 1) {
        addLog('Step 1/3: Discovering & queuing WordPress URLs...');
        const res = await api('/crawl', 'POST');
        const discovered = res.data && res.data.discovered !== undefined ? res.data.discovered : 0;
        addLog(res.message || `Discovered ${discovered} URLs.`);
      } else if (stepNum === 2) {
        addLog(`Step 2/3: Building static bundle (${state.settings.export_format === 'astro' ? 'Astro' : 'Static HTML'})...`);
        const res = await api('/export', 'POST', { export_format: state.settings.export_format });
        addLog(res.message || 'Static export & asset build completed.');
      } else if (stepNum === 3) {
        addLog(`Step 3/3: Deploying to ${state.settings.deployer_type}...`);
        const res = await api('/deploy', 'POST', { deployer: state.settings.deployer_type });
        if (res.live_url) state.status.last_deploy_url = res.live_url;
        addLog(res.message || `Deployment live at ${state.status.last_deploy_url || 'edge target'}`);
      }
      state.stepStatus[stepNum] = 'done';
      await loadInitial();
    } catch (err) {
      state.stepStatus[stepNum] = 'idle';
      state.notice = { type: 'error', text: err.message };
      addLog(`ERROR: ${err.message}`);
      render();
      throw err;
    }
  }

  async function publishAll() {
    if (state.busy) return;
    state.busy = true;
    state.notice = null;
    state.stepStatus = { 1: 'idle', 2: 'idle', 3: 'idle' };
    render();
    try {
      await runStep(1);
      await runStep(2);
      await runStep(3);
      state.notice = {
        type: 'success',
        text: `Site published live to ${state.status.last_deploy_url || 'Cloudflare'}!`
      };
    } catch (e) {
    } finally {
      state.busy = false;
      render();
    }
  }

  async function persistSettings() {
    const payload = {
      export_format: state.settings.export_format,
      deployer_type: state.settings.deployer_type,
      cf_account_id: state.settings.cf_account_id.trim(),
      cf_project: state.settings.cf_project.trim(),
      production_url: state.settings.production_url.trim(),
      production_url: state.settings.production_url.trim(),
      form_webhook_url: state.settings.form_webhook_url.trim(),
      auto_update: state.settings.auto_update
    };
    if (state.settings.cf_token.trim()) {
      payload.cf_token = state.settings.cf_token.trim();
    }
    await api('/settings', 'POST', payload);
    if (state.settings.cf_token.trim()) {
      state.settings.has_token = true;
    }
    state.settings.cf_token = '';
    await loadInitial();
    addLog(`Saved settings (Target: ${payload.deployer_type}, Format: ${payload.export_format}, Auto-Updates: ${state.settings.auto_update ? 'Enabled' : 'Disabled'}).`);
  }

  async function saveSettings(e) {
    e.preventDefault();
    if (state.busy) return;
    state.busy = true;
    state.notice = null;
    render();
    try {
      await persistSettings();
      state.notice = { type: 'success', text: 'Settings saved! Click "Publish Site Now" whenever you are ready to deploy.' };
    } catch (err) {
      state.notice = { type: 'error', text: err.message };
    } finally {
      state.busy = false;
      render();
    }
  }

  async function saveAndPublish() {
    if (state.busy) return;
    state.busy = true;
    state.notice = null;
    state.stepStatus = { 1: 'idle', 2: 'idle', 3: 'idle' };
    render();
    try {
      await persistSettings();
      state.tab = 'publish';
      render();
      await runStep(1);
      await runStep(2);
      await runStep(3);
      state.notice = {
        type: 'success',
        text: `Settings saved and site published live to ${state.status.last_deploy_url || 'Cloudflare'}!`
      };
    } catch (err) {
      state.notice = { type: 'error', text: err.message };
    } finally {
      state.busy = false;
      render();
    }
  }

  function selectPreset(target, format) {
    state.settings.deployer_type = target;
    state.settings.export_format = format;
    render();
  }

  function esc(str) {
    return String(str || '')
      .replace(/&/g, '&')
      .replace(/</g, '<')
      .replace(/>/g, '>')
      .replace(/"/g, '"');
  }

  function render() {
    const liveUrl = state.status.last_deploy_url;
    const isConfigured = Boolean(state.settings.cf_account_id && state.settings.cf_project && state.settings.has_token);
    const targetLabel = state.settings.deployer_type === 'cloudflare_workers'
      ? 'Cloudflare Workers (*.workers.dev)'
      : state.settings.deployer_type === 'cloudflare'
      ? 'Cloudflare Pages (*.pages.dev)'
      : 'Local / Custom Target';

    root.innerHTML = `
      <div class="pts-header">
        <div class="pts-brand">
          <div class="pts-logo-badge">P2S</div>
          <div class="pts-title-group">
            <h1>PressToStatic <span style="font-size:12px;font-weight:600;color:var(--pts-muted);margin-left:6px;">v${esc(state.updateInfo.current_version)}</span></h1>
            <p>Active Target: <strong>${esc(targetLabel)}</strong> • Output: <strong>${state.settings.export_format === 'astro' ? 'Astro Project' : 'Static HTML'}</strong></p>
          </div>
        </div>
        <div class="pts-header-actions">
          <button id="pts-check-update" class="pts-btn" ${state.busy ? 'disabled' : ''}>
            ${state.updateInfo.has_update ? `⬆ Update v${esc(state.updateInfo.latest_version)}` : 'Check Updates'}
          </button>
          ${liveUrl ? `<span class="pts-pill"><span class="pts-dot"></span>Live</span>
            <a class="pts-btn" href="${esc(liveUrl)}" target="_blank" rel="noopener">Open Live Site ↗</a>` : ''}
        </div>
      </div>

      ${state.updateInfo.has_update ? `
        <div class="pts-banner success">
          <span><strong>New version available:</strong> PressToStatic v${esc(state.updateInfo.latest_version)} is ready.</span>
          <a class="pts-btn" href="plugins.php">Update in Plugins →</a>
        </div>
      ` : ''}

      ${state.notice ? `
        <div class="pts-banner ${state.notice.type}">
          <span>${esc(state.notice.text)}</span>
          ${liveUrl && state.notice.type === 'success' && !state.updateInfo.has_update ? `<a href="${esc(liveUrl)}" target="_blank" rel="noopener">Visit ${esc(liveUrl)} ↗</a>` : ''}
        </div>
      ` : ''}

      <div class="pts-tabs">
        <button class="pts-tab ${state.tab === 'publish' ? 'active' : ''}" data-tab="publish">1. Publish & Pipeline</button>
        <button class="pts-tab ${state.tab === 'settings' ? 'active' : ''}" data-tab="settings">2. Target, Credentials & Updates</button>
      </div>

      ${state.tab === 'publish' ? `
        <div class="pts-card pts-hero">
          <div>
            <h2>One-Click Static Publish</h2>
            <p>${isConfigured
              ? `Ready to crawl WordPress, build ${state.settings.export_format === 'astro' ? 'Astro files' : 'Static HTML'}, and deploy to <strong>${esc(state.settings.cf_project)}</strong>.`
              : 'Enter your Cloudflare Account ID, Project Name, and API Token in Tab 2 first.'}</p>
          </div>
          <div style="display:flex;gap:10px;flex-wrap:wrap;">
            ${!isConfigured ? `<button type="button" class="pts-btn" data-tab="settings">Configure Target →</button>` : ''}
            <button id="pts-publish-all" class="pts-btn pts-btn-primary" ${state.busy ? 'disabled' : ''}>
              ${state.busy ? 'Publishing...' : '🚀 Publish Site Now'}
            </button>
          </div>
        </div>

        <div class="pts-card">
          <div class="pts-stats-grid">
            <div class="pts-stat">
              <div class="pts-stat-label">Discovered URLs</div>
              <div class="pts-stat-val">${state.status.total_urls}</div>
            </div>
            <div class="pts-stat">
              <div class="pts-stat-label">Exported Pages</div>
              <div class="pts-stat-val">${state.status.crawled_urls}</div>
            </div>
            <div class="pts-stat">
              <div class="pts-stat-label">Queue Pending</div>
              <div class="pts-stat-val">${state.status.pending_jobs}</div>
            </div>
            <div class="pts-stat">
              <div class="pts-stat-label">Auto-Updates</div>
              <div class="pts-stat-val" style="font-size:15px;padding-top:4px;">${state.settings.auto_update ? 'Enabled ✓' : 'Manual'}</div>
            </div>
          </div>

          <div class="pts-stepper">
            <div class="pts-step ${state.stepStatus[1]}">
              <div class="pts-step-num">Stage 1</div>
              <div class="pts-step-title">Discover & Queue</div>
              <div class="pts-step-desc">Scans all public posts, pages, and custom post types.</div>
            </div>
            <div class="pts-step ${state.stepStatus[2]}">
              <div class="pts-step-num">Stage 2</div>
              <div class="pts-step-title">Compile Static Assets</div>
              <div class="pts-step-desc">Renders clean HTML & rewrites local asset URLs.</div>
            </div>
            <div class="pts-step ${state.stepStatus[3]}">
              <div class="pts-step-num">Stage 3</div>
              <div class="pts-step-title">Edge Deployment</div>
              <div class="pts-step-desc">Uploads manifest & files to your live domain.</div>
            </div>
          </div>

          <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;padding-top:8px;border-top:1px solid var(--pts-border);">
            <span style="font-size:12px;color:var(--pts-muted);font-weight:600;">Run Single Stage (Advanced):</span>
            <button class="pts-btn" data-step="1" ${state.busy ? 'disabled' : ''}>1. Discover URLs</button>
            <button class="pts-btn" data-step="2" ${state.busy ? 'disabled' : ''}>2. Build Static Files</button>
            <button class="pts-btn" data-step="3" ${state.busy ? 'disabled' : ''}>3. Deploy Only</button>
          </div>

          <div class="pts-console">${state.logs.map(l => `<div>${esc(l)}</div>`).join('')}</div>
        </div>
      ` : `
        <form id="pts-settings-form" class="pts-card">
          <div style="margin-bottom:20px;padding-bottom:14px;border-bottom:1px solid var(--pts-border);">
            <h2 style="margin:0 0 4px;font-size:17px;">Configure Hosting Target & Plugin Updates</h2>
            <p style="margin:0;font-size:13px;color:var(--pts-muted);">Choose a hosting preset below—PressToStatic automatically pairs the compatible build format so your live URL never serves a 404.</p>
          </div>

          <h3 style="margin-top:0;font-size:14px;">Step 1: Choose Deployment Preset</h3>
          <div class="pts-presets">
            <button type="button" class="pts-preset-card ${state.settings.deployer_type === 'cloudflare_workers' ? 'selected' : ''}" data-preset="cloudflare_workers" data-format="html">
              <h4>Cloudflare Workers ✓</h4>
              <span>Publishes compiled Static HTML to <strong>*.workers.dev</strong> (Recommended)</span>
            </button>
            <button type="button" class="pts-preset-card ${state.settings.deployer_type === 'cloudflare' && state.settings.export_format === 'html' ? 'selected' : ''}" data-preset="cloudflare" data-format="html">
              <h4>Cloudflare Pages (HTML)</h4>
              <span>Publishes compiled Static HTML directly to <strong>*.pages.dev</strong></span>
            </button>
            <button type="button" class="pts-preset-card ${state.settings.export_format === 'astro' ? 'selected' : ''}" data-preset="cloudflare" data-format="astro">
              <h4>Astro Project Export</h4>
              <span>Generates Astro source components & ZIP bundle for Git/CI</span>
            </button>
          </div>

          <h3 style="font-size:14px;">Step 2: Cloudflare Credentials & Project</h3>
          <div class="pts-form-grid">
            <div class="pts-field">
              <label>Deployer Target</label>
              <select id="pts-deployer">
                <option value="cloudflare_workers" ${state.settings.deployer_type === 'cloudflare_workers' ? 'selected' : ''}>Cloudflare Workers (*.workers.dev)</option>
                <option value="cloudflare" ${state.settings.deployer_type === 'cloudflare' ? 'selected' : ''}>Cloudflare Pages (*.pages.dev)</option>
              </select>
              <span style="font-size:11px;color:var(--pts-muted);">Where your static site files will be hosted.</span>
            </div>
            <div class="pts-field">
              <label>Build Output Format</label>
              <select id="pts-format">
                <option value="html" ${state.settings.export_format !== 'astro' ? 'selected' : ''}>Static HTML (Ready to serve immediately)</option>
                <option value="astro" ${state.settings.export_format === 'astro' ? 'selected' : ''}>Astro Project Export (Source code)</option>
              </select>
              <span style="font-size:11px;color:var(--pts-muted);">Use Static HTML for direct Workers/Pages hosting.</span>
            </div>
            <div class="pts-field">
              <label>Cloudflare Account ID</label>
              <input type="text" id="pts-account" value="${esc(state.settings.cf_account_id)}" placeholder="e.g. a1b2c3d4e5f60718293a4b5c6d7e8f90" />
              <span style="font-size:11px;color:var(--pts-muted);">Found on the right sidebar of Cloudflare Workers & Pages.</span>
            </div>
            <div class="pts-field">
              <label>Worker / Project Name</label>
              <input type="text" id="pts-project" value="${esc(state.settings.cf_project)}" placeholder="e.g. my-static-site" />
              <span style="font-size:11px;color:var(--pts-muted);">Becomes <strong><name>.your-subdomain.workers.dev</strong>.</span>
            </div>
            <div class="pts-field full">
              <label>Cloudflare API Token ${state.settings.has_token ? '<span style="color:#059669;font-weight:600;">(Saved ✓ — leave blank to keep current token)</span>' : '<span style="color:#dc2626;font-weight:600;">(Required — paste your Cloudflare API token below)</span>'}</label>
              <input type="password" id="pts-token" value="${esc(state.settings.cf_token)}" placeholder="${state.settings.has_token ? '•••••••••••••••••••••••••••••••• (Token stored securely)' : 'Paste your Cloudflare API token here'}" />
            </div>
            <div class="pts-field full">
              <label>Production Public Domain <span style="font-weight:400;color:var(--pts-muted);">(Optional — used for canonical SEO tags, Open Graph images & sitemap.xml; defaults to your live Cloudflare URL)</span></label>
              <input type="url" id="pts-prod-url" value="${esc(state.settings.production_url)}" placeholder="https://www.yourdomain.com" />
            </div>
            <div class="pts-field full">
              <label>Production Public Domain <span style="font-weight:400;color:var(--pts-muted);">(Optional — used for canonical SEO tags, Open Graph images & sitemap.xml; defaults to your live Cloudflare URL)</span></label>
              <input type="url" id="pts-prod-url" value="${esc(state.settings.production_url)}" placeholder="https://www.yourdomain.com" />
            </div>
            <div class="pts-field full">
              <label>Static Form Webhook URL <span style="font-weight:400;color:var(--pts-muted);">(Optional — Formspree, Basin, or custom endpoint)</span></label>
              <input type="url" id="pts-webhook" value="${esc(state.settings.form_webhook_url)}" placeholder="https://formspree.io/f/..." />
            </div>
          </div>

          <h3 style="font-size:14px;margin-top:22px;">Step 3: Plugin Updates</h3>
          <div class="pts-field full" style="background:#f8fafc;border:1px solid var(--pts-border);border-radius:8px;padding:14px 16px;">
            <label style="display:flex;align-items:center;gap:10px;cursor:pointer;margin:0;">
              <input type="checkbox" id="pts-autoupdate" ${state.settings.auto_update ? 'checked' : ''} style="width:16px;height:16px;" />
              <span>Enable automatic background updates when new PressToStatic versions or patches are released on GitHub</span>
            </label>
          </div>

          <div style="margin-top:24px;padding-top:16px;border-top:1px solid var(--pts-border);display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
            <button type="submit" class="pts-btn" ${state.busy ? 'disabled' : ''}>
              ${state.busy ? 'Saving...' : 'Save Settings Only'}
            </button>
            <button type="button" id="pts-save-and-publish" class="pts-btn pts-btn-primary" ${state.busy ? 'disabled' : ''}>
              ${state.busy ? 'Working...' : '🚀 Save & Publish Site Now'}
            </button>
          </div>
        </form>
      `}
    `;

    root.querySelectorAll('[data-tab]').forEach(btn => {
      btn.addEventListener('click', () => {
        state.tab = btn.getAttribute('data-tab');
        render();
      });
    });

    const checkBtn = document.getElementById('pts-check-update');
    if (checkBtn) checkBtn.addEventListener('click', checkUpdates);

    const pubBtn = document.getElementById('pts-publish-all');
    if (pubBtn) pubBtn.addEventListener('click', publishAll);

    const savePubBtn = document.getElementById('pts-save-and-publish');
    if (savePubBtn) savePubBtn.addEventListener('click', saveAndPublish);

    root.querySelectorAll('[data-step]').forEach(btn => {
      btn.addEventListener('click', async () => {
        if (state.busy) return;
        state.busy = true;
        state.notice = null;
        try {
          await runStep(Number(btn.getAttribute('data-step')));
        } finally {
          state.busy = false;
          render();
        }
      });
    });

    root.querySelectorAll('[data-preset]').forEach(card => {
      card.addEventListener('click', () => {
        selectPreset(card.getAttribute('data-preset'), card.getAttribute('data-format'));
      });
    });

    const form = document.getElementById('pts-settings-form');
    if (form) {
      document.getElementById('pts-deployer').addEventListener('change', e => state.settings.deployer_type = e.target.value);
      document.getElementById('pts-format').addEventListener('change', e => state.settings.export_format = e.target.value);
      document.getElementById('pts-account').addEventListener('input', e => state.settings.cf_account_id = e.target.value);
      document.getElementById('pts-project').addEventListener('input', e => state.settings.cf_project = e.target.value);
      document.getElementById('pts-token').addEventListener('input', e => state.settings.cf_token = e.target.value);
      document.getElementById('pts-prod-url').addEventListener('input', e => state.settings.production_url = e.target.value);
      document.getElementById('pts-prod-url').addEventListener('input', e => state.settings.production_url = e.target.value);
      document.getElementById('pts-webhook').addEventListener('input', e => state.settings.form_webhook_url = e.target.value);
      document.getElementById('pts-autoupdate').addEventListener('change', e => state.settings.auto_update = e.target.checked);
      form.addEventListener('submit', saveSettings);
    }
  }

  render();
  loadInitial();
})();
