import { useState, useEffect } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';

export default function App() {
    const [status, setStatus] = useState(null);
    const [settings, setSettings] = useState({
        export_format: 'html',
        deployer_type: 'zip',
        github_repo: '',
        github_branch: 'main',
        github_token: '',
        cf_project: '',
        cf_account_id: '',
        cf_token: '',
        netlify_site_id: '',
        netlify_token: '',
        form_webhook_url: '',
        auto_deploy_on_save: false
    });
    const [loading, setLoading] = useState(false);
    const [message, setMessage] = useState('');
    const [downloadUrl, setDownloadUrl] = useState('');
    const [liveUrl, setLiveUrl] = useState('');
    const [liveUrl, setLiveUrl] = useState('');

    const fetchStatus = () => {
        apiFetch({ path: '/open-static-press/v1/status' })
            .then(res => setStatus(res.data))
            .catch(err => console.error('Error fetching status', err));
    };

    const fetchSettings = () => {
        apiFetch({ path: '/open-static-press/v1/settings' })
            .then(res => {
                if (res.data) {
                    setSettings(prev => ({ ...prev, ...res.data }));
                }
            })
            .catch(err => console.error('Error fetching settings', err));
    };

    useEffect(() => {
        fetchStatus();
        fetchSettings();
    }, []);

    const handleSaveSettings = (e) => {
        e.preventDefault();
        setLoading(true);
        apiFetch({
            path: '/open-static-press/v1/settings',
            method: 'POST',
            data: settings
        })
        .then(res => {
            setMessage(res.message || 'Settings saved.');
            setLoading(false);
        })
        .catch(err => {
            const errorMsg = err.message || (err.data && err.data.message) || 'Failed to save settings.';
            setMessage(errorMsg);
            setLoading(false);
        });
    };

    const handleCrawl = () => {
        setLoading(true);
        setMessage('Starting crawl discovery...');
        setDownloadUrl('');
        apiFetch({ path: '/open-static-press/v1/crawl', method: 'POST' })
            .then(res => {
                setMessage(res.message);
                setLoading(false);
                fetchStatus();
            })
            .catch(err => {
                const errorMsg = err.message || (err.data && err.data.message) || 'Crawl failed.';
                setMessage(errorMsg);
                setLoading(false);
            });
    };

    const handleExport = () => {
        setLoading(true);
        setMessage('Generating static export, search index & form handlers...');
        setDownloadUrl('');
        apiFetch({ path: '/open-static-press/v1/export', method: 'POST' })
            .then(res => {
                setMessage(res.message);
                if (res.data && res.data.zip_url) {
                    setDownloadUrl(res.data.zip_url);
                }
                setLoading(false);
                fetchStatus();
            })
            .catch(err => {
                const errorMsg = err.message || (err.data && err.data.message) || 'Export failed.';
                setMessage(errorMsg);
                setLoading(false);
            });
    };

    const handleDeploy = () => {
        setLoading(true);
        setMessage(`Deploying via ${settings.deployer_type}...`);
        setDownloadUrl('');
        apiFetch({
            path: '/open-static-press/v1/deploy',
            method: 'POST',
            data: { deployer: settings.deployer_type }
        })
        .then(res => {
            setMessage(res.message);
            if (res.download_url) {
                setDownloadUrl(res.download_url);
            }
            if (res.live_url) {
                setLiveUrl(res.live_url);
            }
            if (res.live_url) {
                setLiveUrl(res.live_url);
            }
            setLoading(false);
        })
        .catch(err => {
            const errorMsg = err.message || (err.data && err.data.message) || 'Deployment failed.';
            setMessage(errorMsg);
            setLoading(false);
        });
    };

    return (
        <div className="wrap" style={{ maxWidth: '900px', marginTop: '20px' }}>
            <h1>StaticPress Dashboard</h1>
            {message && (
                <div className="notice notice-info inline" style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                    <p style={{ margin: '10px 0' }}>{message}</p>
                    {downloadUrl && (
                        <p style={{ margin: '10px 0' }}>
                            <a href={downloadUrl} download className="button button-primary">
                                Download ZIP
                            </a>
                        )}
                        {liveUrl && (
                            <a href={liveUrl} target="_blank" rel="noopener noreferrer" className="button button-primary" style={{ marginLeft: '8px' }}>
                                Open Live Site ↗
                            </a>
                        )}
                        {liveUrl && (
                            <a href={liveUrl} target="_blank" rel="noopener noreferrer" className="button button-primary" style={{ marginLeft: '8px' }}>
                                Open Live Site ↗
                            </a>
                        </p>
                    )}
                </div>
            )}

            <div className="card" style={{ padding: '20px', background: '#fff', marginBottom: '20px', borderRadius: '4px', boxShadow: '0 1px 3px rgba(0,0,0,0.1)' }}>
                <h2>Site Status & Crawler Queue</h2>
                {status ? (
                    <ul>
                        <li><strong>Total Discovered URLs:</strong> {status.total_urls}</li>
                        <li><strong>Crawled URLs:</strong> {status.crawled_urls}</li>
                        <li><strong>Pending Queue Jobs:</strong> {status.pending_jobs}</li>
                        <li><strong>Plugin Version:</strong> {status.version}</li>
                    </ul>
                ) : <p>Loading status...</p>}

                <div style={{ marginTop: '15px' }}>
                    <button className="button button-primary" onClick={handleCrawl} disabled={loading} style={{ marginRight: '10px' }}>
                        1. Discover & Queue URLs
                    </button>
                    <button className="button button-secondary" onClick={handleExport} disabled={loading} style={{ marginRight: '10px' }}>
                        2. Run Static Export & Build Assets
                    </button>
                    <button className="button button-secondary" onClick={handleDeploy} disabled={loading}>
                        3. Deploy Static Site
                    </button>
                </div>
            </div>

            <div className="card" style={{ padding: '20px', background: '#fff', borderRadius: '4px', boxShadow: '0 1px 3px rgba(0,0,0,0.1)' }}>
                <h2>Deployment & Feature Settings</h2>
                <details style={{ marginBottom: '20px', background: '#f6f7f7', padding: '15px', border: '1px solid #c3c4c7', borderRadius: '4px' }}>
                    <summary style={{ fontWeight: '600', cursor: 'pointer', fontSize: '14px' }}>📖 Setup Guide & Where to Get Credentials (Click to Expand)</summary>
                    <div style={{ marginTop: '12px', fontSize: '13px', lineHeight: '1.5' }}>
                        <p>Welcome to <strong>StaticPress</strong>! Follow this quick guide to obtain your credentials and set up automated publishing:</p>
                        
                        <h3 style={{ fontSize: '14px', margin: '10px 0 5px' }}>1. GitHub Pages / Repository Push</h3>
                        <ul style={{ listStyleType: 'disc', paddingLeft: '20px', margin: '5px 0' }}>
                            <li><strong>Repository:</strong> Create a new repo at <a href="https://github.com/new" target="_blank" rel="noopener noreferrer">github.com/new</a> (e.g., <code>username/my-static-site</code>). Enter as <code>username/my-static-site</code> in settings.</li>
                            <li><strong>Personal Access Token:</strong> Generate a Fine-grained Token at <a href="https://github.com/settings/tokens?type=beta" target="_blank" rel="noopener noreferrer">GitHub Developer Settings</a> with <code>Contents: Read & Write</code> permission for your repository.</li>
                        </ul>

                        <h3 style={{ fontSize: '14px', margin: '10px 0 5px' }}>2. Cloudflare Pages</h3>
                        <ul style={{ listStyleType: 'disc', paddingLeft: '20px', margin: '5px 0' }}>
                            <li><strong>Account ID:</strong> Copy your Account ID from the right sidebar of the <a href="https://dash.cloudflare.com/" target="_blank" rel="noopener noreferrer">Cloudflare Dashboard</a> URL or overview page.</li>
                            <li><strong>Project Name:</strong> Name of your Cloudflare Pages project (created automatically or via dashboard).</li>
                            <li><strong>API Token:</strong> Create a token at <a href="https://dash.cloudflare.com/profile/api-tokens" target="_blank" rel="noopener noreferrer">Cloudflare API Tokens</a> with the <code>Cloudflare Pages: Edit</code> template permission.</li>
                        </ul>

                        <h3 style={{ fontSize: '14px', margin: '10px 0 5px' }}>3. Netlify</h3>
                        <ul style={{ listStyleType: 'disc', paddingLeft: '20px', margin: '5px 0' }}>
                            <li><strong>Site ID:</strong> Found under your Netlify Site settings &gt; General &gt; Site information (&quot;API ID&quot;).</li>
                            <li><strong>Personal Access Token:</strong> Generate an access token at <a href="https://app.netlify.com/user/applications#personal-access-tokens" target="_blank" rel="noopener noreferrer">Netlify User Applications</a>.</li>
                        </ul>

                        <h3 style={{ fontSize: '14px', margin: '10px 0 5px' }}>4. Astro Project Export Workflow</h3>
                        <p>Choosing <strong>Astro Project Export</strong> packages your WordPress site into a modern Astro project (including <code>package.json</code>, <code>astro.config.mjs</code>, <code>src/pages/</code>, and static assets in <code>public/</code>). When pushed to GitHub or deployed to Cloudflare Pages/Netlify with Astro build settings enabled, it compiles lightning-fast static pages with client-side interactivity!</p>
                    </div>
                </details>

                <form onSubmit={handleSaveSettings}>
                    <table className="form-table">
                        <tbody>
                            <tr>
                                <th scope="row"><label htmlFor="export_format">Export Format</label></th>
                                <td>
                                    <select
                                        id="export_format"
                                        value={settings.export_format}
                                        onChange={e => setSettings({ ...settings, export_format: e.target.value })}
                                    >
                                        <option value="html">Static HTML (Standard)</option>
                                        <option value="astro">Astro Project Export</option>
                                    </select>
                                    <p className="description">Choose between standard static HTML pages or a generated Astro project structure.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label htmlFor="deployer_type">Deployer Target</label></th>
                                <td>
                                    <select
                                        id="deployer_type"
                                        value={settings.deployer_type}
                                        onChange={e => setSettings({ ...settings, deployer_type: e.target.value })}
                                    >
                                        <option value="zip">ZIP Export Download</option>
                                        <option value="github">GitHub Pages (Trees API)</option>
                                        <option value="cloudflare">Cloudflare Pages (*.pages.dev)</option>
                                        <option value="cloudflare_workers">Cloudflare Workers (*.workers.dev)</option>
                                        <option value="netlify">Netlify</option>
                                    </select>
                                </td>
                            </tr>
                            {settings.deployer_type === 'github' && (
                                <>
                                    <tr>
                                        <th scope="row"><label>GitHub Repository</label></th>
                                        <td>
                                            <input
                                                type="text"
                                                className="regular-text"
                                                placeholder="owner/repo"
                                                value={settings.github_repo}
                                                onChange={e => setSettings({ ...settings, github_repo: e.target.value })}
                                            />
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><label>GitHub Branch</label></th>
                                        <td>
                                            <input
                                                type="text"
                                                className="regular-text"
                                                value={settings.github_branch}
                                                onChange={e => setSettings({ ...settings, github_branch: e.target.value })}
                                            />
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><label>GitHub Personal Access Token</label></th>
                                        <td>
                                            <input
                                                type="password"
                                                className="regular-text"
                                                placeholder="ghp_..."
                                                value={settings.github_token}
                                                onChange={e => setSettings({ ...settings, github_token: e.target.value })}
                                            />
                                        </td>
                                    </tr>
                                </>
                            )}
                            {((settings.deployer_type === 'cloudflare' || settings.deployer_type === 'cloudflare_workers') || settings.deployer_type === 'cloudflare_workers') && (
                                <>
                                    <tr>
                                        <th scope="row"><label>Cloudflare Account ID</label></th>
                                        <td>
                                            <input
                                                type="text"
                                                className="regular-text"
                                                value={settings.cf_account_id}
                                                onChange={e => setSettings({ ...settings, cf_account_id: e.target.value })}
                                            />
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><label>Cloudflare Project Name</label></th>
                                        <td>
                                            <input
                                                type="text"
                                                className="regular-text"
                                                value={settings.cf_project}
                                                onChange={e => setSettings({ ...settings, cf_project: e.target.value })}
                                            />
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><label>Cloudflare API Token</label></th>
                                        <td>
                                            <input
                                                type="password"
                                                className="regular-text"
                                                value={settings.cf_token}
                                                onChange={e => setSettings({ ...settings, cf_token: e.target.value })}
                                            />
                                        </td>
                                    </tr>
                                </>
                            )}
                            {settings.deployer_type === 'netlify' && (
                                <>
                                    <tr>
                                        <th scope="row"><label>Netlify Site ID</label></th>
                                        <td>
                                            <input
                                                type="text"
                                                className="regular-text"
                                                value={settings.netlify_site_id}
                                                onChange={e => setSettings({ ...settings, netlify_site_id: e.target.value })}
                                            />
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><label>Netlify Personal Access Token</label></th>
                                        <td>
                                            <input
                                                type="password"
                                                className="regular-text"
                                                value={settings.netlify_token}
                                                onChange={e => setSettings({ ...settings, netlify_token: e.target.value })}
                                            />
                                        </td>
                                    </tr>
                                </>
                            )}
                            <tr>
                                <th scope="row"><label>Static Form Webhook URL</label></th>
                                <td>
                                    <input
                                        type="url"
                                        className="regular-text"
                                        placeholder="https://formspree.io/f/..."
                                        value={settings.form_webhook_url}
                                        onChange={e => setSettings({ ...settings, form_webhook_url: e.target.value })}
                                    />
                                    <p className="description">Forwards static contact form submissions asynchronously via JavaScript.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p className="submit">
                        <button type="submit" className="button button-primary" disabled={loading}>Save Settings</button>
                    </p>
                </form>
            </div>
        </div>
    );
}
