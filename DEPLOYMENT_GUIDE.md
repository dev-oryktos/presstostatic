# Deployment & CI/CD Guide — Open Static Press

This guide provides step-by-step instructions for obtaining credentials, setting up deployment targets, and configuring automated builds for **Open Static Press**.

---

## 1. GitHub Pages / Repository Push

To push your static export directly to a GitHub repository:

1. **Create Repository**:
   - Go to [github.com/new](https://github.com/new).
   - Enter your repository name (e.g. `my-static-site`).
   - Select **Public** or **Private** and click **Create repository**.
   - In Open Static Press settings, enter this as `owner/repo` (e.g. `octocat/my-static-site`).

2. **Generate Fine-Grained Personal Access Token**:
   - Go to [GitHub Developer Settings Tokens](https://github.com/settings/tokens?type=beta).
   - Click **Generate new token**.
   - Give it a name (e.g. `Open Static Press`), set an expiration, and select your repository under **Repository access** ("Only select repositories").
   - Under **Repository permissions**, find **Contents** and set permission to **Read and write**.
   - Click **Generate token** and copy the `ghp_...` or `github_pat_...` token into the WordPress settings.

---

## 2. Cloudflare Pages

To deploy your static site directly to Cloudflare Pages:

1. **Get Cloudflare Account ID**:
   - Log in to the [Cloudflare Dashboard](https://dash.cloudflare.com/).
   - Select your account. Look at the URL or right-hand sidebar to copy your **Account ID** (32-character hexadecimal string).

2. **Create Project Name**:
   - Choose a unique project name (e.g., `my-wordpress-static`), which will form your `.pages.dev` URL (`https://my-wordpress-static.pages.dev`).

3. **Generate API Token**:
   - Go to [Cloudflare API Tokens](https://dash.cloudflare.com/profile/api-tokens).
   - Click **Create Token**.
   - Use the **Create custom token** template or select the **Cloudflare Pages: Edit** permission template.
   - Set account resource scope to your account.
   - Click **Continue to summary** and **Create Token**, then paste the token into Open Static Press.

---

## 3. Netlify

To deploy your static export directly to Netlify:

1. **Get Netlify Site ID**:
   - Go to [Netlify Dashboard](https://app.netlify.com/) and select your site.
   - Go to **Site configuration** > **General** > **Site information**.
   - Copy the **API ID** (this is your **Site ID**).

2. **Generate Personal Access Token**:
   - Go to [Netlify User Applications](https://app.netlify.com/user/applications#personal-access-tokens).
   - Scroll down to **Personal access tokens** and click **New access token**.
   - Enter a description and click **Generate token**.
   - Copy the token into Open Static Press settings.

---

## 4. Astro Project Export & CI/CD Builds

When you choose **Astro Project Export**, Open Static Press formats your crawled site into a ready-to-build Astro project:
- `package.json` with dependencies (`astro`)
- `astro.config.mjs`
- `src/layouts/BaseLayout.astro`
- `src/pages/**/*.astro` (using `set:html` for pristine rendering)
- `public/` (all images, stylesheets, scripts, and `search-index.json`)

When pushed to GitHub, Cloudflare Pages or Netlify can automatically build the Astro project using:
- **Build Command**: `npm run build` (or `npx astro build`)
- **Publish Directory**: `dist`
