# Puck components

| Category | Blocks                                                                                                                                           |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| Sections | Hero, Rich text, Image and text, Services grid, Gallery, Testimonials, FAQ accordion, Business info, Pricing, Team, Contact form, Call to action |
| Widgets  | Image, Button group, Social links, Click to call                                                                                                 |
| Embeds   | Video, Calendly, Map                                                                                                                             |
| Layout   | Two columns                                                                                                                                      |

**Add blocks** shows square icon tiles in collapsible groups for Sections, Widgets, Embeds, and Layout. Tap a tile on a compact screen to add it to the end of the page, or drag a tile from the desktop drawer to the desired position.

Every block has a unique ID within the document. Existing section IDs and props keep their original shapes. A document can contain up to 50 blocks including the contents of columns. Two columns supports equal or asymmetric widths and stacks at phone widths. Each column can contain up to eight text, image, button group, social link, or click-to-call blocks. Slots live in block props. Existing documents with only top-level blocks use the same root and content fields.

Hover a block in Edit to see its outline. Click visible editable copy, including text inside cards and FAQ answers, to edit it in place. Click an image or its placeholder to open the site’s media library. Site buttons and links open Content, with the matching item expanded when a block contains several links. Switch to Preview to follow links and use the page as a visitor. Empty lists and embeds offer **Edit content**. Each column offers **Add widget**.

Headings use plain text and can contain up to 160 characters. The **Rich text** block offers bold, italic, and list buttons on the canvas. The stock inspector toolbar offers bold, italic, underline, and a list menu. Saved strikethrough continues to render. The stored identifier is `Text`, and the editor opens older plain Text bodies in the same field. Section bodies can contain up to 4,000 text characters. Repeated items have per-block limits. Images use IDs from the website’s media library and may include up to 250 characters of alternative text. A blank description marks an image as decorative. Site paths such as `/about` resolve to private previews while reviewing and to the corresponding page in the active publication. The business information, click-to-call, and shared footer phone fields accept a formatted telephone number.

Contact form accepts optional `confirmation` (boolean), `confirmationMessage` (up to 1,000 characters), and `confirmationSignOff` (up to 200) props, edited under **Content**. Missing values mean no confirmation email, so stored documents need no migration. AI page edits keep them and never send them to the provider. See [What Plus changes](ARCHITECTURE.md#what-plus-changes).

Call to action accepts an optional `linkIcon` with a `lucide:Name` identifier from the installed Lucide catalog. The decorative icon appears before the visible button label by default. Use **Content → Button icon** to select it or **Remove icon** to clear it to null. Missing and null values render a text-only button.

Call to action may store an optional `ctaStyle` object. The **Style** tab edits heading, body, and button fonts, sizes, weights, line heights, and letter spacing. It also edits body and button spacing, button padding, width, alignment, background, borders, corner radius, and normal and hover colors. Icons can go before, after, above, or below the label and have their own size, spacing, and colors. Styles apply across device sizes. Numeric settings use bounded integers in pixels or percentages, colors use six-digit hex, and options use fixed presets. Missing keys follow the block or theme defaults. **Reset content style** stores null and keeps the button label, destination, selected icon, and Block Style settings.

New Social links blocks start with Instagram, Facebook, TikTok, YouTube, and LinkedIn. Enter a profile URL to show its link. Automatic icons follow the supported profile domain, and other links use a generic link icon. Each row accepts an optional `icon` override with a platform preset or a `lucide:Name` identifier from the installed Lucide catalog. Unknown catalog names fall back to a generic link icon.

The Style tab edits optional `buttonStyle` (`outline`, `solid`, `brand`), `buttonLayout` (`row`, `stack`, `icon-top`), `labelDisplay` (`show`, `hide`), `iconShape` (`none`, `circle`, `square`, `rounded`), and `iconSize` (integer pixels from 12 to 48, default 18). Legacy `small`, `medium`, and `large` size presets render at 14, 18, and 24 px. Optional `iconColor` and `iconBackground` use six-digit hex colors or null to use automatic colors. The background applies when a shape is selected. Automatic icon color contrasts with a custom shape color and otherwise follows the link. Hidden labels provide accessible link names. Existing documents render with automatic icons, visible labels, outline buttons, and a wrapping row when those settings are absent.

Video supports standard YouTube and public Vimeo URLs. The Calendly block accepts Calendly scheduling links. Map accepts the Google Maps embed URL from **Share → Embed a map**. The owner supplies the URL. The visitor chooses to load the iframe, and each embed offers a direct link to the provider.

- [Puck slots and columns](https://puckeditor.com/docs/editor/components-and-fields/multi-column-layouts)
- [YouTube iframe format](https://developers.google.com/youtube/player_parameters), [Vimeo embeds](https://help.vimeo.com/hc/en-us/articles/12426259908881-How-to-embed-my-video/), [Calendly iframe embeds](https://calendly.com/help/how-to-embed-calendly-with-an-iframe), and [Google Maps embed links](https://support.google.com/maps/answer/7101463)

A block may store optional `presentation` props. **Block Style** controls the whole block’s background, alignment, spacing presets, and content width. Its optional `presentation.container` stores custom background, padding, border, and corner settings. Selecting a background preset clears the custom background color. **Settings** controls visibility and anchors. Each tab resets its own settings. Set an anchor name such as `faq` to link to it via `#section-faq`. Anchor names must be unique on the page. Visibility can be toggled independently using desktop, tablet, and mobile icons. Saved previews and published pages use 48rem and 64rem as the breakpoints. On phones, the canvas fills the available width and interactive Preview uses mobile visibility. On wider screens, interactive Preview follows the selected canvas device. **Draft editor only** excludes the block and its exclusive media from publication snapshots while keeping it editable.

Puck renders **Content**, **Style**, **Block Style**, and **Settings** as native field tabs. The controls use the existing block props and share Puck’s editing history.

The **Style** tab stores block-specific overrides in optional `contentStyle` props. CTA keeps its `ctaStyle` prop, and Social links and Two columns retain their existing appearance and width props. The shared style registry defines the field types and which controls each block offers. Missing or null overrides use the original defaults.

| Block contents            | Style controls                                                                                                                     |
| ------------------------- | ---------------------------------------------------------------------------------------------------------------------------------- |
| Section headings and copy | Font, size, weight, line height, letter spacing, color, and space above the body                                                   |
| Grids, cards, and FAQs    | Gap, spacing, responsive column limit where applicable, card background, text, border, corners, and padding                        |
| Images and captions       | Crop, fit, corners, maximum height, caption typography and alignment, and image placement in Image and text                        |
| Buttons and Social links  | Typography, layout, spacing, and supported button states and borders, plus Social links’ existing appearance and icon controls     |
| Contact form and embeds   | Form width, field spacing and appearance, submit button styling, provider link and load button styling, and embed dimensions       |
| Two columns               | Column proportions, horizontal and stacked gaps, and vertical alignment. Nested widgets have their own Style and Block Style tabs. |

The website’s **Header and footer** tool controls its logo, navigation, phone, and footer text and links. Navigation uses the website’s page list when the custom list is empty. These settings follow publication snapshots and rollbacks along with the theme and pages.

The React registry lives in `resources/js/builder`. PHP validation lives in `app/Rules/PuckDocument.php` and `app/Builder/BlockSchema.php`. Keep field keys, defaults, and tests aligned with the stored format. AI page edits can revise allowlisted copy across the library, including column widgets, while preserving other properties and list structure. Owners edit all fields in Puck.
