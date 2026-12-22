# Arcane Site Studio marketing

The public site serves Home, Features, Examples, and Pricing on the configured marketing host. The audience is creators, solo business owners, and hobbyists who want a simple website. The visual editor leads the product story. The AI assistant drafts and revises pages that the owner can review. The hosted Free and Plus plans appear alongside the open-source Self-hosted option.

## Scope

The public marketing site is a separate static Astro project with its own repository and Ploi site. This repository owns only what that site links to: Studio account creation, terms and privacy pages, and the live example websites.

`STUDIO_URL` is `https://app.arcanesitestudio.com`. The marketing site itself stays on `arcanesites.com`. Studio decides when registration is open.

## Public launch

1. Verify anonymous access to GitHub, the license, and the installation instructions. The configured source repo is currently private. Coordinate its release with the owner.
2. In the Studio environment, choose a verified account to own the demos, then run `php artisan marketing:publish-examples <email>`. Confirm all three public sites and their media. The marketing build then needs `DEMO_DOMAIN=arcanesite.com` to replace the screenshot links with live examples.
3. Verify both live Stripe prices, billing intervals, and currency match the offer on the marketing Pricing page. Verify the hosted plan limits and email behavior against that page. Complete the checkout checks in [Staging operations](PILOT-OPERATIONS.md).
4. Open Studio registration, then enable indexing in the marketing deployment.
5. Verify the legal links, example sites, registration, email verification, and first Free publication. Roll back by closing Studio registration if needed.

## Assets

The public site uses the existing Studio mark. Marketing screenshots come from the published demo websites and the Studio editor. The AI review screenshots use a sample proposal in a local Studio account.

The built-in imagegen tool produced the demo artwork using these prompts.

- [Field Notes Club](../database/seeders/assets/marketing-examples/field-notes-club.webp). “Photorealistic editorial website artwork for a fictional independent newsletter creator. Wide landscape. Close-up tabletop still life of a weathered ochre notebook, loose off-white pages, a dark green enamel mug and a small wildflower, strong morning side light, warm orange and tan with deep shadows, analogue photography. Full bleed, no text, no logos.”
- [Spoke & Spanner](../database/seeders/assets/marketing-examples/spoke-and-spanner.webp). “Photorealistic editorial website artwork for a fictional one-person bicycle repair shop. Wide landscape. Close view of a classic light blue bicycle in a sunny cobalt-and-cream workshop, one foreground handlebar and wheel, neatly hung tools in the background, blue pops with warm wood, gentle film grain, natural light. No people, no text, no lettering, no logos.”
- [Kiln Notes](../database/seeders/assets/marketing-examples/kiln-notes.webp). “Photorealistic editorial website artwork for a fictional ceramics journal. Wide landscape. A small collection of handmade glazed bowls and vases in olive, rust, and cream on a pale lavender tabletop, tactile clay surfaces, directional light and soft shadows, modern editorial still life. No lettering, no logos.”
