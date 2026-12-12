/**
 * Test-only entry for `@saas/ui`: only the HTTP client consumed by apps/faq, straight from the package sources.
 */
export { createHttpClient, HttpError } from '../../../../packages/ui/src/http/createHttpClient';
export type { HttpClient } from '../../../../packages/ui/src/http/createHttpClient';
