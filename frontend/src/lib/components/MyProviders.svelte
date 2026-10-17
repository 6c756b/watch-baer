<script lang="ts">
  // Which of the user's own streaming subscriptions (Settings) include this title, by name --
  // shown inline on the show/movie detail pages. Only flatrate and free/ad-supported offers count:
  // many services (MagentaTV, Apple, Amazon) also appear as rent/buy stores, which isn't
  // "included in my subscription". Clicking opens the full "Where to watch" dialog.
  import type { WatchProviders } from "../api/tmdbExtras";
  import { streamingProviders } from "../stores/settings";
  import { t } from "../i18n";

  let {
    providers,
    separator = true,
    onOpen,
  }: {
    /** undefined while loading, null when TMDB has no offers at all for the region. */
    providers: WatchProviders | null | undefined;
    /** Leading "•" for use inside an existing text line (show page's episodes heading). */
    separator?: boolean;
    onOpen: () => void;
  } = $props();

  const matches = $derived(
    providers
      ? [...providers.flatrate, ...providers.free].filter(
          (p, i, all) => $streamingProviders.includes(p.id) && all.findIndex((o) => o.id === p.id) === i
        )
      : []
  );
</script>

<!-- Nothing until providers have loaded, and nothing at all for users without configured services. -->
{#if providers !== undefined && $streamingProviders.length > 0}
  <span class="row gap-xs text-sm my-providers">
    {#if separator}<span class="text-muted">•</span>{/if}
    {#if matches.length > 0}
      <!-- Plain names in regular text color, logos got lost at this size. -->
      <button type="button" onclick={onOpen} aria-label={$t("detail.watchProvidersHeading")}>
        {matches.map((p) => p.name).join(", ")}
      </button>
    {:else if providers}
      <button type="button" onclick={onOpen}><span class="text-muted">{$t("detail.myProvidersNone")}</span></button>
    {:else}
      <span class="text-muted">{$t("detail.myProvidersNone")}</span>
    {/if}
  </span>
{/if}

<style>
  .my-providers {
    display: inline-flex;
    vertical-align: middle;
    font-weight: 400;
  }

  /* Plain clickable text, no button chrome -- size comes from the wrapper. */
  button {
    all: unset;
    cursor: pointer;
  }

  button:focus-visible {
    outline: 2px solid var(--primary);
    outline-offset: 2px;
    border-radius: var(--radius-s);
  }
</style>
