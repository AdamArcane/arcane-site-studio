# AI engine design

The first AI milestone will turn a business brief into a proposal that users can open in Puck. Use a Laravel queue job and a provider interface with an OpenAI adapter. Keep provider keys and requests on the server. The current app has no provider dependency or runtime AI configuration.

## Generation

1. Authorize the request for the site, validate the brief, and record an idempotency key, source draft versions, and job status.
2. Ask the provider for a structured list of proposed pages and sections, using the same allowed fields as the editor.
3. Validate page titles, slugs, component props, and document size before the proposal is available to the user. Map failures and timeouts to a retryable job status where appropriate.
4. Show the proposal before applying it. When the user applies it, verify current versions and save the pages together in a transaction.

## Conversational edits

Send the relevant page state and permitted operations with the user’s request. Return a proposed set of changes tied to its source version. Show what will change. A user-approved write must pass the same authorization and validation as visual edits and preserve history so it can be reversed.

Test provider behavior with a fake adapter. Cover invalid structured output, duplicate jobs, stale proposals, and cross-tenant access before enabling the live adapter. Record request IDs and operational status with minimal customer content in logs.
