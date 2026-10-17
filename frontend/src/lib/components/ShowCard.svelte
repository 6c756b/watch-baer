<script lang="ts">
  import type { ContinueWatchingItem } from "../api/continueWatching";
  import { formatRelativeTime } from "../utils/time";
  import { link } from "../router";
  import { t } from "../i18n";
  import { language } from "../stores/settings";

  let { item }: { item: ContinueWatchingItem } = $props();

  const progressPct = $derived(item.aired > 0 ? Math.round((item.completed / item.aired) * 100) : 0);

  const episodeLabel = $derived(
    `S${String(item.nextEpisode.season).padStart(2, "0")}E${String(item.nextEpisode.number).padStart(2, "0")}`
  );
</script>

<!-- Episodes are marked watched on the show's own page, the card only shows where you are. -->
<article class="card stack gap-s show-card" class:card-available={item.available} title={item.available ? $t("availability.available") : undefined}>
  <a href="/show/{item.id}" use:link class="show-card-link stack gap-s">
    <div class="poster">
      {#if item.posterUrl}
        <img src={item.posterUrl} alt={$t("detail.posterAlt", { title: item.title })} loading="lazy" />
      {:else}
        <div class="poster-fallback text-muted">{item.title}</div>
      {/if}
    </div>

    <div class="stack gap-xs show-card-info">
      <h3 class="m-0">{item.title}</h3>
      <p class="text-muted text-sm episode-line">
        {episodeLabel}{item.nextEpisode.title ? ` · ${item.nextEpisode.title}` : ""}
      </p>
      <p class="text-muted text-sm last-watched">
        {$t("continueWatching.lastWatched", { time: formatRelativeTime(item.lastWatchedAt, $language) })}
      </p>
      <div class="progress-track">
        <div class="progress-fill" style="width: {progressPct}%;"></div>
      </div>
    </div>
  </a>
</article>

<style>
  .show-card {
    padding: 0;
    overflow: hidden;
  }

  .show-card-link {
    text-decoration: none;
    color: inherit;
    flex: 1;
    transition: transform var(--transition-fast) ease;
  }

  .show-card-link:hover {
    transform: translateY(-2px);
  }

  .show-card-info {
    padding: 0 var(--space-m) var(--space-m);
    flex: 1;
  }

  .episode-line {
    min-height: 2.4em;
    line-height: 1.2;
  }

  .last-watched {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  .poster {
    width: auto;
    aspect-ratio: 2 / 3;
    background: var(--border);
  }

  .poster img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
  }

  .poster-fallback {
    width: 100%;
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: var(--space-m);
  }

  /* 455px, not the usual 640px breakpoint: the shared .grid (minmax(200px, 1fr), 24px gap,
     16px page padding) only drops to a single column below ~456px viewport width. Above that
     it stays 2-column with ~200-292px card width, too narrow for poster+text side by side. */
  @media (max-width: 455px) {
    .show-card-link {
      flex-direction: row;
      align-items: stretch;
    }

    .poster {
      width: 110px;
      flex-shrink: 0;
    }

    .show-card-info {
      padding: var(--space-m);
    }
  }
</style>
