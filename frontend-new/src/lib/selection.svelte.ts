import { MediaQuery } from "svelte/reactivity";
import { goto } from "$app/navigation";
import { page } from "$app/state";
import { type Key, keyOf } from "./library.ts";

/** Same size as in app.css: from here on the details are a column next to the list. The height keeps
 *  phones in landscape out. */
export const isWide = new MediaQuery("(min-width: 800px) and (min-height: 500px)", false);

export type Selection = {
  /** Key of the title or person whose details are shown, "" for none. */
  readonly key: string;
  /** Phones only: the details cover the list. */
  readonly covers: boolean;
};

/** The url says which title is open. Without one the wide layout shows what was first in the list
 *  when it appeared. Only picking another title changes the details: they stay as they are while
 *  ticking, sorting or filtering changes the list, even if their title is no longer in it. */
export function createSelection(list: () => Key[]): Selection {
  const opened = $derived(page.url.searchParams.get("open") ?? "");
  let first = $state("");
  $effect.pre(() => {
    const [item] = list();
    if (item && !first) first = keyOf(item);
  });
  return {
    get key() {
      return opened || (isWide.current ? first : "");
    },
    get covers() {
      return !!opened && !isWide.current;
    },
  };
}

/** The current page with this title open, every filter stays. */
export function openHref(key: string): string {
  const params = new URLSearchParams(page.url.search);
  params.set("open", key);
  return `?${params}`;
}

/** Opens a title or person. `step` adds a history entry, so going back returns to where it was
 *  opened from. Picking from the list in the wide layout does not need one, the list stays. */
export function show(key: string, step: boolean): Promise<void> {
  const depth = page.state.depth ?? 0;
  const next = step ? depth + 1 : isWide.current ? 0 : depth;
  return goto(openHref(key), { replace: !step, reset: false, state: { depth: next } });
}

/** Changes what the list shows (filters, sorting, tab) and leaves the details alone. `reset` scrolls
 *  back to the top. */
export function setView(params: URLSearchParams, reset = false): Promise<void> {
  const open = page.url.searchParams.get("open");
  if (open) params.set("open", open);
  return goto(`?${params}`, { replace: true, reset, state: { ...page.state } });
}

/** Closes the details, however many steps were taken inside them. */
export function close(): void {
  const { depth } = page.state;
  if (depth) return history.go(-depth);
  // Opened directly by its url, there is nothing to go back to.
  const params = new URLSearchParams(page.url.search);
  params.delete("open");
  goto(`?${params}`, { replace: true, reset: false });
}
