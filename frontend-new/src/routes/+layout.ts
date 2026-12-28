import { queryClient, sessionQuery, titleQuery } from "#lib/api/queries.ts";

// The PHP backend only delivers JSON, everything renders in the browser.
export const ssr = false;

/** SvelteKit runs this as soon as the pointer rests on a link (or a finger touches it), so the
 *  details of that title are usually there before the click. Nothing waits for it. */
export function load({ url }: { url: URL }): void {
  const [, type, id] = url.searchParams.get("open")?.match(/^(show|movie)-(\d+)$/) ?? [];
  if (!type || !queryClient.getQueryData(sessionQuery.queryKey)?.authenticated) return;
  queryClient.prefetchQuery(titleQuery(type as "show" | "movie", Number(id)));
}
