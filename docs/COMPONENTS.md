# Puck components

| Identifier     | Props                                           | Role                                           |
| -------------- | ----------------------------------------------- | ---------------------------------------------- |
| `Hero`         | `id`, `heading`, `body`                         | Introductory section with prominent heading.   |
| `Text`         | `id`, `heading`, `body`                         | Standard content section.                      |
| `CallToAction` | `id`, `heading`, `body`, `linkLabel`, `linkUrl` | Highlighted section with an HTTPS button link. |

Every section has a unique ID within the document. Headings can contain up to 160 characters and bodies up to 4,000. Bodies support plain text with line breaks. Button labels can contain up to 80 characters. The validator accepts up to 50 flat sections and an empty root configuration.

The React registry and preview styles live in `resources/js/builder`. The PHP validator lives at `app/Rules/PuckDocument.php`. Keep defaults and tests aligned when adding a prop. Plan what happens to existing drafts and preview output when changing a saved type.

Planned sections include navigation, image and text, service and feature grids, testimonials, gallery, and footer. Plan a media asset reference and responsive layouts before adding image-driven sections.
