# Arcane Sites

Arcane Sites is Arcane Tech’s website builder for small businesses. Create and manage websites, generate pages from a business brief, review proposals in Puck, request AI edits to saved pages, preview private drafts, publish approved versions, and receive contact messages. The app uses Laravel, React/Inertia, and Puck.

The long-term plan is to release Arcane Sites as open-source software that people can self-host and to offer a paid hosted service operated by Arcane Tech. See the [product direction](docs/PRODUCT.md#product-direction).

## Local setup

Use PHP 8.3 or later with Laravel’s required extensions and `iconv`, Composer 2, Node.js 24, and npm. The example configuration uses SQLite for local development, which requires `pdo_sqlite`. For MySQL, enable `pdo_mysql`, create an empty `arcane_sites` database, and set the `DB_*` entries in `.env` before migrating.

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

Open [the app](http://localhost:8000). Register and verify your email. The default local mailer writes verification and password-reset links to `storage/logs/laravel.log`. When using Vite hot reload, run `npm run dev` in a second terminal.

From **Your websites**, create a site. It starts with a Home page. Open **Edit design**, add or rearrange sections, and select **Save draft**. **Preview saved draft** opens the persisted draft in a separate tab. The signed-in owner can access it.

## Generate a website proposal

Set `OPENAI_API_KEY` in `.env`. Keep `QUEUE_CONNECTION=database` and start the worker in a second terminal.

```sh
php artisan queue:work --timeout=75
```

Open a website and select **Generate pages with AI**. Follow the walkthrough for a business, personal, or other website. Review and edit the assembled brief before submitting, then use **Review in Puck** to edit and save each proposed page. The review lists which drafts will be replaced and which pages will be added. **Apply proposed pages** saves the changes to the website's drafts. See the [AI engine](docs/AI-ENGINE.md) for model and queue settings.

## Request an AI edit

Open a page in the editor and select **AI edits**. Enter a request such as “Shorten the headline and make the call to action clearer.” The request uses the saved draft. Open **Review in Puck**, save any adjustments with **Save proposal**, then return to the review screen and select **Apply to saved draft**. **Revision history** lets you preview and restore the prior draft. This uses the same OpenAI configuration and queue worker as website proposals.

## Customize the theme and add an image

Open a website and select **Site theme**. Choose a brand color, page background, and fonts, then save. The editor and saved previews use the same theme across the website.

In the page editor, add **Image and text** and open **Choose library image**. Browse the thumbnails, select an image to preview it, and choose **Use image**. You can upload a JPEG, PNG, or WebP up to 5 MB directly from the picker. Enter a description if the image conveys information, then save the draft and open its preview to check the layout. Images are reusable across the website. Use **Media library** to manage uploads and archive images. Archiving hides them from new selections and keeps existing sections working.

Set PHP and your web server to accept a 5 MB file plus multipart request overhead. With local storage, back up the private media directory at `storage/app/site-media` alongside the database.

For Cloudflare R2, install the locked Composer dependencies and set `SITE_MEDIA_DRIVER=r2`, `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET`, and `R2_ENDPOINT` (the account's `https://<account-id>.r2.cloudflarestorage.com` endpoint). Grant the credential object read and write access only to the private bucket. Keep public bucket access disabled: Laravel serves images after owner or publication checks. Back up the bucket alongside the database. Before switching an existing installation, copy every object from `storage/app/site-media` to the bucket with the same relative path and verify the copy; keep the local copy until recovery is verified. Clear cached configuration and restart queue workers after changing the settings.

## Build a page and customize navigation

Select a block on the canvas and tap its pencil icon to open the inspector. Open **Block Style** for the block’s background, alignment, spacing, and content width. **Style** contains controls specific to the block’s contents, such as the relative widths in Two columns. Under **Settings**, toggle the desktop, tablet, and mobile icons to choose where the block appears, or give it an anchor name. For example, the name `faq` lets a button link to `#section-faq`. Save the draft and preview it at phone and desktop sizes before publishing.

In **Edit design**, open **Add blocks** to browse sections, widgets, embeds, and layouts. Use **Two columns** to arrange text, images, and buttons side by side. The columns stack on phones. Image fields use the website’s media library. Video, map, and booking embeds accept supported provider links and load after a visitor chooses to open them.

When a block needs content, its canvas placeholder shows what to add. Select **Edit content** on the placeholder to open the block’s fields, or use **Add widget** in an empty column. Placeholder guidance appears only on the edit canvas.

In a **Call to action** block, open **Content → Button icon** to browse Lucide icons. The selected icon appears before the button label by default. Choose **Remove icon** to return to a text-only button.

Open the CTA’s **Style** tab to customize heading, body, and button typography, spacing, button width and alignment, colors and hover states, borders, corners, and icon placement. Clear a number field or choose **Default** to inherit the original setting. Colors accept six-digit hex values. **Reset content style** restores the CTA’s defaults, and **Block Style** controls its section background, outer spacing, and content width.

The **Style** tab adapts to the selected block. For example, customize image crop and captions in Gallery, card appearance in Pricing, fields in Contact form, and the gap and vertical alignment in Two columns. Use **Block Style** for the whole block’s background, width, alignment, padding, border, and corners. Each tab resets its own settings.

In a **Social links** block, an exclamation mark identifies each profile without a link on the edit canvas. Select the block and expand a profile under **Content** to add its URL, choose its icon, or search the Lucide library. Under **Style**, choose the shape, size in pixels, icon color, and shape color for every link. Use the color swatch or enter a six-digit hex code in the field beside it. Choose **Icons only** under **Labels** to hide visible labels and button frames. With labels shown, **Button style** offers outlines, solid theme color, or platform colors. **Button layout** arranges links in a row or a vertical stack, or places each icon above its label.

On the website screen, open **Header and footer** and select **Choose logo** to use the same image picker. Set navigation, footer links, and contact details, then preview the result before publishing. Publishing and rollback include the shared header and footer.

## Publish a website

Set `PUBLISHING_DOMAIN` to a dedicated hostname such as `sites.localhost` for local development. Open the website, select **Publishing**, and preview the saved pages. Choose the subdomain and homepage, then select **Publish website**. With the example local ports and domain, a site called `studio-north` opens at `http://studio-north.sites.localhost:8000/`.

In **Page settings**, you can set an optional search title and description. The publishing screen shows the saved search metadata before approval. Publishing captures the saved pages, search metadata, site theme, and the images they reference. Save and publish a new version when you want draft edits to go live. **Restore publication** makes an earlier snapshot live, and **Unpublish** takes the public pages and images offline. Both actions leave drafts available in the editor.

For hosting, point wildcard DNS and TLS for the publishing domain at Laravel's public document root. Preserve the requested hostname and serve the compiled `/build` assets on customer hosts. Use a dashboard `APP_URL` outside the publishing domain and host-only session cookies. Public links use the scheme and port from `APP_URL`. Refresh Laravel's config and route caches after changing the publishing domain. Run the database migrations before enabling publishing.

## Receive contact messages and review revisions

In Puck, add **Contact form**, save the draft, and publish the website. Visitors can send their name, email, and message from the public page. Read submissions under **Contact inbox** on the website screen.

Open **Revision history** from the page editor or website screen. Select an earlier version to preview its sections, compare it with the current draft, or restore it. Restoring creates a new saved draft and keeps the replaced version in history.

## Checks

```sh
npm run build
composer ci:check
```

The check command runs frontend formatting, linting, TypeScript and Vitest, followed by PHP formatting, Larastan and Pest. Pest defaults to an in-memory SQLite database. To test with MySQL, set the connection variables in the command environment and use a dedicated empty test database. The test suite can migrate or drop its tables. CI uses MySQL 8.4.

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
