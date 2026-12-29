<script lang="ts">
  import { createQuery } from "@tanstack/svelte-query";
  import { libraryQuery } from "#lib/api/queries.ts";
  import type { TitleResult } from "#lib/api/types.ts";
  import { genreName, stateName } from "#lib/format.ts";
  import { t } from "#lib/i18n/index.svelte.ts";
  import { findItem, keyOf } from "#lib/library.ts";
  import OpenLink from "./OpenLink.svelte";
  import Picture from "./Picture.svelte";
  import Rating from "./Rating.svelte";

  /** `onopen` replaces the usual way of opening, for lists inside a dialog. */
  let {
    result,
    current = false,
    inside = false,
    onopen,
  }: { result: TitleResult; current?: boolean; inside?: boolean; onopen?: () => void } = $props();

  const library = createQuery(() => libraryQuery);
  const key = $derived(keyOf(result));
  // The library knows best what was watched, also right after a change.
  const item = $derived(findItem(library.data, key));
  const isNew = $derived(!item?.state && !item?.listedAt && !item?.progress?.hidden);
  const reason = $derived.by(() => {
    const ids = result.because ?? [];
    const [first, second] = ids.map((id) => findItem(library.data, keyOf({ type: result.type, id }))?.title).filter((name) => !!name);
    if (first && second) return t("discover.becauseTwo", { first, second });
    return first ? t("discover.becauseOne", { name: first }) : null;
  });
  const facts = $derived([result.year, t(`type.${result.type}`), ...result.genres.slice(0, 3).map(genreName)].filter(Boolean).join(", "));
</script>

<li class={{ current }} data-key={key}>
  <Picture item={result} kind="poster" />
  <div class="grow">
    <svelte:element this={inside ? "h4" : "h2"}>
      {#if onopen}<button class="open" type="button" onclick={onopen}>{result.title}</button>{:else}<OpenLink {key} {inside}>
          {result.title}
        </OpenLink>{/if}
    </svelte:element>
    <p class="muted clip">{facts}</p>
    <p class="muted clip">{item && !isNew ? stateName(item) : (reason ?? result.overview)}</p>
  </div>
  <Rating item={item ?? result} />
</li>
