<script lang="ts">
  import type { Snippet } from "svelte";
  import { isWide, openHref, show } from "#lib/selection.svelte.ts";

  /** `inside`: the link is part of the details, so there has to be a way back to them. */
  let {
    key,
    inside = false,
    class: className = "open",
    children,
  }: { key: string; inside?: boolean; class?: string; children: Snippet } = $props();

  function onclick(event: MouseEvent) {
    // New tab and the like stay with the browser.
    if (event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    show(key, inside || !isWide.current);
  }
</script>

<a class={className} href={openHref(key)} {onclick}>{@render children()}</a>
