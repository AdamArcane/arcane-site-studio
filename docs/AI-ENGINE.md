# AI drafts and edits

A website owner follows a business, personal, or other website walkthrough. An owner-authorized endpoint validates the answers and assembles a brief for review; the owner can edit it before submission. Arcane Sites records the submitted brief, a request ID, and the current page titles, slugs, IDs, and draft versions. Answers are held in the browser until brief review and are not stored separately. A Laravel queue worker sends the brief and website name to OpenAI's Responses API and requests strict structured output. The request sets `store: false`. Existing page content and other owner information stay in the app.

## Runtime

Configure `OPENAI_API_KEY` and run a supervised queue worker. The default model is `gpt-6.1-terra`. `OPENAI_SITE_MODEL` can select a Responses API model supporting strict structured output and low reasoning effort. This release uses the application's database queue by default. Run `php artisan queue:work --timeout=75` and keep the queue connection's retry-after interval greater than 75 seconds. Restart workers after deployment or configuration changes.

Proposal statuses are queued, generating, ready for review, failed, and applied. Duplicate submissions with the same request ID use the original proposal. A single worker claims each proposal. The HTTP call times out at 65 seconds and the worker makes one attempt per request. A failed proposal preserves the website's drafts and lets the owner submit a new proposal. Logs identify failed proposals and exception types without recording the provider output.

## Proposal and apply

The model proposes two to five pages, including Home, with up to six initial sections per page. It is instructed to develop useful, distinct page copy without inventing business-specific claims and can use Hero, Text, Services, FAQ, Contact form, and Call to action blocks. Calls to action can link to proposed pages. The server converts generated service and FAQ items to the existing block format, assigns section IDs, and validates slug uniqueness, section limits, and page data using the same Puck validator as normal draft saves. A successful response becomes a private proposal. Owners can reopen it, review each page in Puck, and save changes to the proposal.

The review screen identifies new pages and existing drafts matched by slug. Applying the proposal uses the reviewed proposal version and verifies each affected page against the version, title, and identity recorded when generation started. The entire apply succeeds in one transaction or leaves the site unchanged. Existing pages outside the proposal stay editable throughout the review. Applying saves website drafts. It requires a separate publishing workflow to put pages online.

The provider contract is `App\SiteGeneration\SiteGenerator`. Tests exercise the application workflow with a fake provider and verify the OpenAI request and response shape with Laravel HTTP fakes.

## Conversational editing

From the page editor, the owner submits an edit request against the saved draft version. The submission explains that OpenAI receives the request and the saved section data. The job uses the captured snapshot and the same Responses API configuration as site generation. The provider returns a complete ordered section list with the existing IDs for sections it retains. The server assigns IDs to new sections and validates the document against the Puck contract before making it available for review.

Each request creates a private proposal with the same queue status lifecycle as site generation. A repeated request key on the same page returns the original proposal. Owners can edit the proposal in Puck and use **Save proposal** to update the reviewed document. **Apply to saved draft** requires both the current proposal version and its original draft version. Applying captures the previous draft for restoration and writes the reviewed document in one transaction.

During a page edit, the provider can revise a retained Image and text section’s heading and body. The server carries its saved image reference and alternative text forward. Image IDs, descriptions, URLs, and files stay in the app. Owners can add or change images manually during Puck review. Conversational edits can update the copy on an existing contact form while retaining its identity. Owners add new forms in Puck.

AI edits can also revise the text fields of the expanded block library, including list entries and widgets inside columns. The provider receives explicitly allowlisted text with block IDs and field paths; the server applies only valid, unique field edits to the captured document and validates the result. List membership and layout stay unchanged. Image IDs and descriptions, embed and item URLs, phone numbers, addresses, hours, and appearance settings remain in the app and are preserved. Owners can change those fields and add or remove items in Puck review.

AI copy edits retain presentation settings from matched section IDs. When a section retains its ID and type, the server carries its content appearance forward, including the CTA button icon. Owners change those settings in Puck.

Each request starts from one saved page. Owners can follow up by applying a proposal and then requesting another change to the new draft. Edit requests update page sections. Existing page metadata stays in the website management workflow.
