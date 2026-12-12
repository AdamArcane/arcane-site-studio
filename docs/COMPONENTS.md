# Puck components

| Category | Blocks                                                                                                                                      |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| Sections | Hero, Text, Image and text, Services grid, Gallery, Testimonials, FAQ accordion, Business info, Pricing, Team, Contact form, Call to action |
| Widgets  | Image, Button group, Social links, Click to call                                                                                            |
| Embeds   | Video, Booking calendar, Map                                                                                                                |
| Layout   | Two columns                                                                                                                                 |

Every block has a unique ID within the document. Existing section IDs and props keep their original shapes. A document can contain up to 50 blocks including the contents of columns. Two columns supports equal or asymmetric widths and stacks at phone widths. Each column can contain up to eight text, image, button group, social link, or click-to-call blocks. Slots live in block props. Existing documents with only top-level blocks use the same root and content fields.

All copy is plain text. Headings can contain up to 160 characters and section bodies up to 4,000. Repeated items have per-block limits. Images use IDs from the website’s media library and may include up to 250 characters of alternative text. A blank description marks an image as decorative. Site paths such as `/about` resolve to private previews while reviewing and to the corresponding page in the active publication. The business information, click-to-call, and shared footer phone fields accept a formatted telephone number.

Video supports standard YouTube and public Vimeo URLs. Booking calendar accepts Calendly scheduling links. Map accepts the Google Maps embed URL from **Share → Embed a map**. The owner supplies the URL. The visitor chooses to load the iframe, and each embed offers a direct link to the provider.

- [Puck slots and columns](https://puckeditor.com/docs/editor/components-and-fields/multi-column-layouts)
- [YouTube iframe format](https://developers.google.com/youtube/player_parameters), [Vimeo embeds](https://help.vimeo.com/hc/en-us/articles/12426259908881-How-to-embed-my-video/), [Calendly iframe embeds](https://calendly.com/help/how-to-embed-calendly-with-an-iframe), and [Google Maps embed links](https://support.google.com/maps/answer/7101463)

The website’s **Header and footer** tool controls its logo, navigation, phone, and footer text and links. Navigation uses the website’s page list when the custom list is empty. These settings follow publication snapshots and rollbacks along with the theme and pages.

The React registry lives in `resources/js/builder`. PHP validation lives in `app/Rules/PuckDocument.php` and `app/Builder/BlockSchema.php`. Keep field keys, defaults, and tests aligned with the stored format. AI page edits preserve the additional blocks verbatim, including column contents. Owners edit their fields in Puck.
