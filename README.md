# Arcane Sites

Arcane Sites is Arcane Tech’s website builder for solo operators, hobbyists, families, and other individuals and small groups. Create and manage websites, add pages from a template, with AI, or from scratch, ask an editor assistant for help and changes, preview private drafts, publish approved versions, and receive contact messages. The app uses Laravel, React/Inertia, and Puck.

The long-term plan is to release Arcane Sites as open-source software that people can self-host and to offer a paid hosted service operated by Arcane Tech. See the [product direction](docs/PRODUCT.md#product-direction).

## Local setup

Use PHP 8.3 or later with Laravel’s required extensions, `exif`, `gd` (with JPEG, PNG, and WebP support), and `iconv`, Composer 2, Node.js 24, and npm. Node on the running server also renders published pages for search engines; without it they render in the browser. The example configuration uses SQLite for local development, which requires `pdo_sqlite`. For MySQL, enable `pdo_mysql`, create an empty `arcane_sites` database, and set the `DB_*` entries in `.env` before migrating.

### DDEV

DDEV runs MySQL 8.4, matching the hosted deployment, and creates the `arcane_sites_test` database used by Pest. From a fresh checkout, set `DB_CONNECTION=mysql`, `DB_HOST=db`, `DB_DATABASE=db`, `DB_USERNAME=db`, and `DB_PASSWORD=db` in `.env`, then run `ddev start`. Run the setup and check commands below inside DDEV, for example `ddev composer ci:check`.

### Without DDEV

Run these commands from a fresh checkout.

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
npm ci
npm run build
php artisan serve
```

Open [the app](http://localhost:8000). Register and verify your email. To stop others signing up, an [admin](docs/ARCHITECTURE.md#administration) can close registration under **Settings** in the admin area. The default local mailer writes verification and password-reset links to `storage/logs/laravel.log`. When using Vite hot reload, run `npm run dev` in a second terminal.

After signing in, open or create a site in **Your websites**. The site opens to **Pages** and starts with a Home page. Select **Edit page** to work on Home, or **Add page** to start a blank draft. Enter a title and adjust the suggested URL path if needed. The page editor saves the private draft after a short pause. Wait for **Draft saved** or **Draft changes** before leaving the editor. **Preview draft** on the Pages list opens the saved draft in a separate tab for the signed-in owner.

The website sidebar links to Pages, AI generation, site theme, header and footer, the media library, publishing, the contact inbox, and website settings. Use **View site** at the bottom of the sidebar to open the live website. On a phone, open the sidebar with **Toggle Sidebar**. In the page editor, use the back arrow to return to the website’s Pages list.

## Sign in with a passkey

Open **Settings → Security → Passkeys**, confirm your identity, and choose **Add passkey**. Give it a name you’ll recognize, then follow your browser’s prompts. On your next visit, select **Sign in with a passkey**. You can also use an enrolled passkey to confirm your identity in account settings or remove it from the Passkeys list. Password sign-in and email recovery remain available.

Serve the dashboard over HTTPS and set `APP_URL` to its canonical URL. List any other trusted dashboard URLs in `PASSKEYS_ADDITIONAL_URLS` as comma-separated values, including any non-default ports. This supports access through both DDEV and a Tailscale Serve proxy that preserves the browser’s Host header. For local development, `http://localhost:8000` also works. Enroll a passkey on each hostname you use. Include the passkeys table and the configured user-handle secret in recovery material. The secret defaults to `APP_KEY` unless `PASSKEYS_USER_HANDLE_SECRET` is set.

## Generate a page with AI

Set `OPENAI_API_KEY` in `.env`. DDEV starts the queue worker with the project. For other local setups, keep `QUEUE_CONNECTION=database` and start the worker in a second terminal.

```sh
php artisan queue:work --timeout=240
```

Answer the questions in the **Site type**, **About**, **Goals**, and **Style** tabs under **Website settings**. Saving generates the brief once the site type and description are filled in. In **Pages**, select **Add page** and choose **Generate with AI**. Enter a title, a URL path, and optional notes about what the page should cover. The page is written from the saved brief and opens in the editor as a private draft when it is ready. Choose **Use a template** for an editable Home, About, Services, Contact, FAQ, or Portfolio layout, or **Start from scratch** for an empty page. See the [AI engine](docs/AI-ENGINE.md) for model and queue settings.

## Use the assistant

Open a page in the editor and select **Assistant**. It sits in the right sidebar beside the canvas, and opens like the inspector on small screens. Ask how something works, or ask for a change to the open page: “Shorten the headline and make the call to action clearer.” Changes go straight into the editor and save to the private draft. Each reply lists what changed, with **View** and **Undo**; the toolbar undo and Revision history work too. Blocks you edit while the assistant is working are left as you had them. Nothing is published until you publish the page.

The assistant can rewrite text, add Hero, Rich text, and Call to action sections, and reorder or remove sections. Its how-to answers come from [the product guide](resources/assistant/guide.md), so update that file when a workflow changes. It needs `OPENAI_API_KEY` and a running queue worker.

## Customize the theme and add an image

Open a website and select **Site theme**. Choose a brand color, page background, and fonts, then save. The editor and saved previews use the same theme across the website.

In the page editor, add **Image and text** and open **Choose library image**. Browse the thumbnails, select an image to preview it, and choose **Use image**. You can upload a JPEG, PNG, or WebP up to 5 MB directly from the picker. Enter a description if the image conveys information, then save the draft and open its preview to check the layout. Images are reusable across the website. Use **Media library** to manage uploads and archive images. Archiving hides them from new selections and keeps existing sections working.

Uploads are re-encoded to remove camera metadata such as GPS location, and images wider or taller than 2560 pixels are scaled down. Processing a large photo can raise PHP’s memory limit to 512 MB for that request.

Set PHP and your web server to accept a 5 MB file plus multipart request overhead. With local storage, back up the private media directory at `storage/app/site-media` alongside the database.

For Cloudflare R2, install the locked Composer dependencies and set `SITE_MEDIA_DRIVER=r2`, `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET`, and `R2_ENDPOINT` (the account's `https://<account-id>.r2.cloudflarestorage.com` endpoint). Grant the credential object read and write access only to the private bucket. Keep public bucket access disabled: Laravel serves images after owner or publication checks. Back up the bucket alongside the database. Before switching an existing installation, copy every object from `storage/app/site-media` to the bucket with the same relative path and verify the copy; keep the local copy until recovery is verified. Clear cached configuration and restart queue workers after changing the settings.

## Build a page and customize navigation

Select a block on the canvas and tap its pencil icon to open the inspector. Open **Block Style** for the block’s background, alignment, spacing, and content width. **Style** contains controls specific to the block’s contents, such as the relative widths in Two columns. Under **Settings**, toggle the desktop, tablet, and mobile icons to choose where the block appears, or give it an anchor name. For example, the name `faq` lets a button link to `#section-faq`. Save the draft and preview it at phone and desktop sizes before publishing.

Hover a block to see its outline. Click, tap, or tab to visible editable copy to change it on the canvas. Click an image to open the media library, or click a site button to edit its label and destination under **Content**. Click the matching button when a block contains several links. Open **Preview** to follow those links. To move a block, select it and use the **Drag to reorder** grip in its action bar. The grip also works on widgets inside **Two columns**.

Find **Rich text** under **Add blocks** or a column’s **Add widget** menu. Click its body for bold, italic, and list buttons. **Content → Body** uses Puck’s toolbar with underline and a list menu. Previously saved strikethrough still displays.

In **Edit page**, open **Add blocks** to browse sections, widgets, embeds, and layouts. Use **Two columns** to arrange text, images, and buttons side by side. The columns stack on phones. Image fields use the website’s media library. Video, Calendly, and Map embeds accept supported provider links and load after a visitor chooses to open them.

When a block needs content, its canvas placeholder shows what to add. Select **Edit content** on the placeholder to open the block’s fields, or use **Add widget** in an empty column. Placeholder guidance appears only on the edit canvas.

In a **Call to action** block, open **Content → Button icon** to browse Lucide icons. The selected icon appears before the button label by default. Choose **Remove icon** to return to a text-only button.

Open the CTA’s **Style** tab to customize heading, body, and button typography, spacing, button width and alignment, colors and hover states, borders, corners, and icon placement. Clear a number field or choose **Default** to inherit the original setting. Colors accept six-digit hex values. **Reset content style** restores the CTA’s defaults, and **Block Style** controls its section background, outer spacing, and content width.

The **Style** tab adapts to the selected block. For example, customize image crop and captions in Gallery, card appearance in Pricing, fields in Contact form, and the gap and vertical alignment in Two columns. Use **Block Style** for the whole block’s background, width, alignment, padding, border, and corners. Each tab resets its own settings.

In a **Social links** block, an exclamation mark identifies each profile without a link on the edit canvas. Click a profile to open its fields under **Content**, where you can add its URL, choose its icon, or search the Lucide library. Under **Style**, choose the shape, size in pixels, icon color, and shape color for every link. Use the color swatch or enter a six-digit hex code in the field beside it. Choose **Icons only** under **Labels** to hide visible labels and button frames. With labels shown, **Button style** offers outlines, solid theme color, or platform colors. **Button layout** arranges links in a row or a vertical stack, or places each icon above its label.

On the website screen, open **Header and footer** and select **Choose logo** to use the same image picker. Pick header and footer layouts and backgrounds, add a header button, and set navigation, footer links, social profiles, and contact details; the preview beside the form shows desktop and phone widths. Each page’s settings can add it to or remove it from the automatic menus. Publishing and rollback include the shared header and footer.

## Publish a website

Set `PUBLISHING_DOMAIN` to a dedicated hostname such as `sites.localhost` for local development. In the page editor, select **Publish page**. On first publish, choose a subdomain and homepage. If you choose another page as the homepage, its saved draft goes live too. With the example local ports and domain, a site called `studio-north` opens at `http://studio-north.sites.localhost:8000/`.

In the editor, **Publish page** saves the latest edits before making that page and its search metadata live. The rocket icon on a card in **Pages** publishes that page’s saved draft. The editor shows **Draft changes** after further edits are saved. In **Publishing**, use **Publish site settings** to update the website name, theme, header, and footer. Use **Publish all saved pages** if you want a site-wide release. **Restore publication** makes an earlier snapshot live, and **Unpublish** takes public pages and images offline. Both actions leave drafts available in the editor.

On **Pages**, choose the house icon to save your homepage choice privately. Your choice is preselected on first publish and when publishing all pages. For a live website, publish the selected page to make it the homepage.

For hosting, point wildcard DNS and TLS for the publishing domain at Laravel's public document root. Preserve the requested hostname and serve the compiled `/build` assets on customer hosts. For Arcane Sites, set `APP_URL=https://studio.arcanesites.com`, `PUBLISHING_DOMAIN=arcanesites.com`, and `PUBLISHING_RESERVED_SUBDOMAINS=www`. Laravel reserves the dashboard hostname automatically. List other infrastructure names in `PUBLISHING_RESERVED_SUBDOMAINS` as comma-separated labels. Keep session cookies host-only by leaving `SESSION_DOMAIN` unset. Public links use the scheme and port from `APP_URL`. Refresh Laravel's config and route caches after changing these settings. Run the database migrations before enabling publishing.

### Custom domains

To let owners connect their own domains, set `CUSTOM_DOMAIN_TARGET` to a hostname that resolves to this application, then turn the feature on per website from **Admin → All websites**. Owners add a CNAME to that hostname and a TXT record shown on the Publishing page.

With `CUSTOM_DOMAIN_PROVIDER=manual`, your web server or proxy must accept those hostnames and issue their certificates. With `cloudflare`, set `CLOUDFLARE_SAAS_TOKEN` (SSL and Certificates edit permission for the zone) and `CLOUDFLARE_ZONE_ID`; see [staging operations](docs/PILOT-OPERATIONS.md#custom-domains). While custom domains are on, the dashboard answers only on the `APP_URL` hostname.

### Paid plans

An optional Invoice Ninja provider is staged for Arcane Tech. It is off by default; see the [billing cutover and acceptance checklist](docs/INVOICE-NINJA-BILLING.md). The current default is the legacy Stripe integration described below.

Billing is optional and off by default. With Stripe credentials and prices set, owners can buy Plus for a website from **Settings → Plan and billing**. Plus allows a custom domain, gives the website a monthly AI allowance, can email visitors a confirmation, and removes the “Made with Arcane Sites” badge. See [billing setup](docs/PILOT-OPERATIONS.md#billing).

## Receive contact messages and review revisions

In Puck, add **Contact form**, save the draft, and publish the website. Visitors can send their name, email, and message from the public page. Read submissions under **Contact inbox** on the website screen.

Open **Revision history** from the page editor or website screen. Autosaved edits are grouped, so history keeps the page as it was before each stretch of editing: a new entry starts after 10 minutes, after publishing, or after an AI change or restore. Select an earlier version to preview its sections, compare it with the current draft, or restore it. Restoring creates a new saved draft and keeps the replaced version in history.

## Admin access

Run `php artisan admin:set you@example.com` to give a verified account access to `/admin`. The account needs two-factor authentication turned on. See [operations](docs/PILOT-OPERATIONS.md#admin-access).

## Checks

```sh
npm run build
composer ci:check
```

The check command runs frontend formatting, linting, TypeScript and Vitest, followed by PHP formatting, Larastan and Pest. Pest uses MySQL and defaults to the DDEV test database, so run `ddev composer ci:check`. Outside DDEV, set the `DB_*` variables in the command environment and use a dedicated empty test database. The test suite can migrate or drop its tables. CI uses MySQL 8.4.

## Repository guide

| Document                                       | Contents                                      |
| ---------------------------------------------- | --------------------------------------------- |
| [AGENTS.md](AGENTS.md)                         | Contribution and handoff conventions          |
| [Product](docs/PRODUCT.md)                     | Audience, workflows, and release scope        |
| [Architecture](docs/ARCHITECTURE.md)           | Runtime boundaries and deployment direction   |
| [Roadmap](docs/ROADMAP.md)                     | Implementation order and acceptance criteria  |
| [Data model](docs/DATA-MODEL.md)               | Tables, invariants, and draft lifecycle       |
| [AI engine](docs/AI-ENGINE.md)                 | Proposed generation and editing contracts     |
| [Components](docs/COMPONENTS.md)               | Supported sections and stored data rules      |
| [Progress](docs/PROGRESS.md)                   | Implemented work, verification, and next step |
| [Staging operations](docs/PILOT-OPERATIONS.md) | Deployment and recovery checklist             |

The application is based on the [official Laravel React starter kit](https://github.com/laravel/react-starter-kit) at `528c23be248f19a316048a1f8fbe3f74d6c73807`.

## License

Arcane Sites is licensed under the [GNU Affero General Public License, version 3 or later](LICENSE). If you modify it and let others use it over a network, the license requires you to offer them your modified source. The Laravel starter kit it began from is MIT licensed.
