# Arcane Site Studio marketing

The public site serves Home, Features, Examples, and Pricing on the configured marketing host. The audience is creators, solo business owners, and hobbyists who want a simple website. The visual editor leads the product story. The AI assistant drafts and revises pages that the owner can review. The hosted Free and Plus plans appear alongside the open-source Self-hosted option.

## Build and preview

Inside `marketing/`, use Node.js 24 or later, run `npm ci`, copy `.env.example` to `.env`, and run `npm run build`. The output is `marketing/dist`. Run `npm run preview` in the same directory to serve the build locally.

The standalone Ploi site serves `/marketing/dist` at `https://arcanesites.com`. `MARKETING_URL` is `https://arcanesites.com`. The Cloudflare apex-to-Studio redirect is disabled. Keep `MARKETING_INDEXABLE=false` during prelaunch checks.

`STUDIO_URL` is `https://studio.arcanesites.com`. Studio handles account creation and decides when registration is open. Astro builds with Node.js and serves static files through Nginx.

The apex Ploi site deploys the `marketing/astro-preview` branch. Its Nginx virtual host uses a Cloudflare Origin CA certificate that expires December 14, 2029. The private key and certificate live in the apex site user’s `.arcane-marketing-tls` directory, outside the web root. Keep the apex proxied through Cloudflare so visitors receive Cloudflare’s public certificate. [Cloudflare Origin CA documentation](https://developers.cloudflare.com/ssl/origin-configuration/origin-ca/)

## Public launch

1. Verify anonymous access to GitHub, the license, and the installation instructions. The configured source repo is currently private. Coordinate its release with the owner.
2. In the Studio environment, choose a verified account to own the demos, then run `php artisan marketing:publish-examples <email>`. Confirm all three public sites and their media. Set `DEMO_DOMAIN=arcanesites.com` for the Astro build to replace the screenshot links with live examples.
3. Verify both live Stripe prices, billing intervals, and currency match the offer in `marketing/src/site.ts`. Verify the hosted plan limits and email behavior against the Pricing page. Complete the checkout checks in [Staging operations](PILOT-OPERATIONS.md).
4. Set `MARKETING_INDEXABLE=true` in Ploi and deploy when Studio registration opens. If `www` is enabled, redirect it to `https://arcanesites.com` at the edge. Studio and customer hosts keep their existing origins.
5. Verify the sitemap, legal links, example sites, registration, email verification, and first Free publication. Roll back by restoring the earlier apex redirect and closing Studio registration if needed.

## Assets

The public site uses the existing Studio mark. Marketing screenshots come from the published demo websites and the Studio editor. The AI review screenshots use a sample proposal in a local Studio account.

The built-in imagegen tool produced the demo artwork using these prompts.

- [Field Notes Club](../marketing/public/marketing/field-notes-club.webp). “Photorealistic editorial website artwork for a fictional independent newsletter creator. Wide landscape. Close-up tabletop still life of a weathered ochre notebook, loose off-white pages, a dark green enamel mug and a small wildflower, strong morning side light, warm orange and tan with deep shadows, analogue photography. Full bleed, no text, no logos.”
- [Spoke & Spanner](../marketing/public/marketing/spoke-and-spanner.webp). “Photorealistic editorial website artwork for a fictional one-person bicycle repair shop. Wide landscape. Close view of a classic light blue bicycle in a sunny cobalt-and-cream workshop, one foreground handlebar and wheel, neatly hung tools in the background, blue pops with warm wood, gentle film grain, natural light. No people, no text, no lettering, no logos.”
- [Kiln Notes](../marketing/public/marketing/kiln-notes.webp). “Photorealistic editorial website artwork for a fictional ceramics journal. Wide landscape. A small collection of handmade glazed bowls and vases in olive, rust, and cream on a pale lavender tabletop, tactile clay surfaces, directional light and soft shadows, modern editorial still life. No lettering, no logos.”
