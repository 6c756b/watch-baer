<script lang="ts">
  import type { LibraryItem } from "#lib/api/types.ts";
  import { locale, t } from "#lib/i18n/index.svelte.ts";
  import Icon from "./Icon.svelte";

  /** Lists show the own rating or else TMDB's. `full` is TMDB's with its source, for next to the RatingDialog. */
  let { item, full = false }: { item: Pick<LibraryItem, "voteAverage"> & Partial<LibraryItem>; full?: boolean } = $props();

  // TMDB answers 0 for titles nobody has rated yet.
  const tmdb = $derived(item.voteAverage?.toLocaleString(locale.current, { minimumFractionDigits: 1, maximumFractionDigits: 1 }));
</script>

{#if item.rating && !full}
  <span class="star accent" role="img" aria-label={t("rating.own", { n: item.rating })}>
    <Icon name="star" />{item.rating}
  </span>
{/if}
{#if item.voteAverage && tmdb && (full || !item.rating)}
  <span class="star muted" role="img" aria-label={t("rating.tmdb", { n: tmdb })}>
    <Icon name="star" />{full ? t("rating.tmdbText", { n: tmdb }) : tmdb}
  </span>
{/if}
