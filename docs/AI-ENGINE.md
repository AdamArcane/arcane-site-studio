# AI drafts and edits

The owner answers the website questions across tabs in **Website settings**. A settings save generates and stores the brief when the site type and description are complete. It uses the same website name shown in Website settings. An owner can import answers from an earlier brief into the tabs. The generation screen shows the saved brief and links to Website settings when more details are needed. The owner can select pages before saving a brief. The browser tab keeps those choices while the owner visits settings and clears them after a successful submission.

On submission, Laravel combines the current saved brief with Home and the selected pages. It records the resulting text, a request ID, and the current page titles, slugs, IDs, and draft versions on the proposal. A Laravel queue worker sends that text and the website name to OpenAI's Responses API and requests strict structured output. The request sets `store: false`. Existing page content and other owner information stay in the app.

## Runtime

Configure `OPENAI_API_KEY` and run a supervised queue worker. The default model is `gpt-6.1-terra`. `OPENAI_SITE_MODEL` can select a Responses API model supporting strict structured output and low reasoning effort. The application uses the database queue by default. DDEV starts a supervised worker with the project. In other environments, run `php artisan queue:work --timeout=75` and keep the queue connection's retry-after interval greater than 75 seconds. Restart workers after deployment or configuration changes.

Proposal statuses are queued, generating, ready for review, failed, and applied. Duplicate submissions with the same request ID use the original proposal. A single worker claims each proposal. The HTTP call times out at 65 seconds and the worker makes one attempt per request. A failed proposal preserves the website's drafts and lets the owner submit a new proposal. Logs identify failed proposals and exception types without recording the provider output.

The review screen polls the stored status while the proposal is queued or generating. It shows an indeterminate spinner and rotates playful messages during generation. Owners can leave and reopen the proposal while the worker runs.

## Usage records

`OpenAiProposals` saves the token usage the provider reports before it checks the response, so incomplete responses and proposals that fail validation are counted. The queued job supplies the account, website, and request ID through scoped hidden context. A response without usage, including a timeout or connection failure, leaves no record even if the provider billed for it, so compare totals with the provider's bill. A failure to save a record is reported and does not fail the proposal.

Recording works on self-hosted installations without configuration. Limits count requests, not these tokens, and apply only while Plus is for sale. See [What Plus changes](ARCHITECTURE.md#what-plus-changes).

## Proposal and apply

The model proposes two to five pages, including Home, with up to six initial sections per page. It is instructed to develop useful, distinct page copy without inventing business-specific claims and can use Hero, Text, Image and text, Services, FAQ, Contact form, and Call to action blocks. It chooses a layout for each Hero (centered, split, or image), Services (cards, icons, or rows), and Text (default, centered, or columns), and may add a Hero eyebrow and up to two Hero buttons. Hero and Image and text blocks name one of the six sample-art styles; the server adds that art to the website's media library and fills the image slot, so generated pages are never blank, and leaves the slot empty if the art cannot be made. A split Hero without a picture becomes centered, a layout that does not belong to its block type is dropped, and Hero buttons are kept only when they point at a proposed page or an HTTPS link. The blocks that would need invented facts (Testimonials, Pricing, Team, Business info, Booking, Map, Video, Gallery) stay out of generation; owners add them in the editor. Calls to action can link to proposed pages. The server converts generated service and FAQ items to the existing block format, assigns section IDs, and validates slug uniqueness, section limits, and page data using the same Puck validator as normal draft saves. Validated new pages become private drafts and can be edited from Pages. Generated versions of existing pages remain available for review in Puck.

Generation records the IDs of the new drafts it creates. It checks that each new slug was unused at submission and at save time, so drafts created concurrently are preserved. Review checks the saved review version and each affected draft’s identity, title, and version at submission before applying the remaining changes. Applying reviewed changes is atomic and skips pages already created by the job. Publishing remains a separate action.

The provider contract is `App\SiteGeneration\SiteGenerator`. Tests exercise the application workflow with a fake provider and verify the OpenAI request and response shape with Laravel HTTP fakes.

## Conversational editing

From the page editor, the owner submits an edit request against the saved draft version. The submission explains that OpenAI receives the request and the saved section data. The job uses the captured snapshot and the same Responses API configuration as site generation. The provider returns a complete ordered section list with the existing IDs for sections it retains. The server assigns IDs to new sections and validates the document against the Puck contract before making it available for review.

Each request creates a private proposal with the same queue status lifecycle as site generation. A repeated request key on the same page returns the original proposal. Owners can edit the proposal in Puck and use **Save proposal** to update the reviewed document. **Apply to saved draft** requires both the current proposal version and its original draft version. Applying captures the previous draft for restoration and writes the reviewed document in one transaction.

During a page edit, the provider can revise a retained Image and text section’s heading and body. The server carries its saved image reference and alternative text forward. Image IDs, descriptions, URLs, and files stay in the app. Owners can add or change images manually during Puck review. Conversational edits can update the copy on an existing contact form while retaining its identity. Owners add new forms in Puck.

AI edits can also revise the text fields of the expanded block library, including list entries and widgets inside columns. The provider receives explicitly allowlisted text with block IDs and field paths; the server applies only valid, unique field edits to the captured document and validates the result. List membership and layout stay unchanged. Image IDs and descriptions, embed and item URLs, phone numbers, addresses, hours, and appearance settings remain in the app and are preserved. Owners can change those fields and add or remove items in Puck review.

AI copy edits retain presentation settings from matched section IDs. When a section retains its ID and type, the server carries its content appearance forward, including the CTA button icon. Owners change those settings in Puck.

The provider receives the heading of a Text block with a formatted body as an editable field. Laravel keeps its formatted body in the captured document, including for Text widgets in columns. Owners edit formatting and formatted body copy in Puck.

Each request starts from one saved page. Owners can follow up by applying a proposal and then requesting another change to the new draft. Edit requests update page sections. Existing page metadata stays in the website management workflow.
