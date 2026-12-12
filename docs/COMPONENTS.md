# Puck components

| Identifier     | Props                                           | Role                                                 |
| -------------- | ----------------------------------------------- | ---------------------------------------------------- |
| `Hero`         | `id`, `heading`, `body`                         | Introductory section with prominent heading.         |
| `Text`         | `id`, `heading`, `body`                         | Standard content section.                            |
| `ImageText`    | `id`, `heading`, `body`, `assetId`, `alt`       | Text with an optional image from the site.           |
| `ContactForm`  | `id`, `heading`, `body`                         | Visitor name, email, and message on published pages. |
| `CallToAction` | `id`, `heading`, `body`, `linkLabel`, `linkUrl` | Highlighted section with an HTTPS button link.       |

Every section has a unique ID within the document. Headings can contain up to 160 characters and bodies up to 4,000. Bodies support plain text with line breaks. Button labels can contain up to 80 characters. The validator accepts up to 50 flat sections and an empty root configuration.

`ImageText` uses a nullable image UUID scoped to the website. Its alternative text can contain up to 250 characters, with a blank description for a decorative image. The image sits alongside the text on wide layouts and stacks below it on narrow layouts. Existing section identifiers and properties keep their original shapes.

`ContactForm` uses the same section ID and copy properties as a text section. Its fields are interactive on published pages and appear as a disabled preview in the editor, private previews, and revision previews.

The React registry and preview styles live in `resources/js/builder`. The PHP validator lives at `app/Rules/PuckDocument.php`. Keep defaults and tests aligned when adding a prop. Plan what happens to existing drafts and preview output when changing a saved type.

Planned sections include navigation, service and feature grids, testimonials, gallery, and footer.
