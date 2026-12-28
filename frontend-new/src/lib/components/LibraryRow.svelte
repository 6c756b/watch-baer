<script lang="ts">
  import type { LibraryItem } from "#lib/api/types.ts";
  import { genreName, stateName } from "#lib/format.ts";
  import { t } from "#lib/i18n/index.svelte.ts";
  import { keyOf } from "#lib/library.ts";
  import Picture from "./Picture.svelte";
  import Rating from "./Rating.svelte";
  import OpenLink from "./OpenLink.svelte";

  let { item, current }: { item: LibraryItem; current: boolean } = $props();

  const facts = $derived([item.year, t(`type.${item.type}`), ...item.genres.map(genreName)].filter(Boolean).join(", "));
  const seen = $derived(item.progress?.completed ?? 0);
  // Only what has aired counts, otherwise a show could never reach its own end.
  const out = $derived(seen + (item.progress?.open ?? 0));
</script>

<li class={{ current }} data-key={keyOf(item)}>
  <Picture {item} kind="poster" />
  <div class="grow">
    <h2><OpenLink key={keyOf(item)}>{item.title}</OpenLink></h2>
    <p class="muted clip">{facts}</p>
    <p class="muted">{stateName(item)}{item.available ? `, ${t("library.available")}` : ""}</p>
  </div>
  <div class="figures">
    <Rating {item} />
    {#if seen && seen < out}
      <p class="muted">{seen}/{out}</p>
      <progress max={out} value={seen} aria-label={t("library.progress", { seen, all: out })}></progress>
    {/if}
  </div>
</li>
