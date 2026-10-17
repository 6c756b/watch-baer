<script lang="ts">
  import { link } from "../router";
  import { translateGenre } from "../utils/genres";
  import { translateStatus } from "../utils/status";
  import { language } from "../stores/settings";
  import { t } from "../i18n";

  let {
    href,
    title,
    year,
    posterUrl,
    genres,
    rating,
    status,
    progress,
    showProgress = true,
    available = false,
    onRemove,
  }: {
    href: string;
    title: string;
    year: number | null;
    posterUrl: string | null;
    genres: string[];
    rating: number | null;
    status?: string | null;
    progress?: { aired: number; completed: number; hidden?: boolean } | null;
    showProgress?: boolean;
    /** Owned or streamable, shown as a dog-ear. */
    available?: boolean;
    onRemove?: () => void;
  } = $props();

  const progressPct = $derived(
    progress && progress.aired > 0 ? Math.round((progress.completed / progress.aired) * 100) : null
  );

  // Deliberately quiet -- folded into the existing muted meta line, not a colored badge
  // (unlike the rating overlay), so it doesn't compete for attention on the grid.
  const statusHint = $derived(
    progress?.hidden
      ? $t("library.statusCanceled")
      : status === "canceled" || status === "ended"
        ? translateStatus(status, $language)
        : null
  );
</script>

<div class="library-card-wrap">
  {#if rating}
    <span class="badge poster-badge" class:rating-badge-with-remove={!!onRemove}>★ {rating}</span>
  {/if}
  <a {href} use:link class="card library-card stack gap-s" class:card-available={available} title={available ? $t("availability.available") : undefined}>
    <div class="poster">
      {#if posterUrl}
        <img src={posterUrl} alt={$t("detail.posterAlt", { title })} loading="lazy" />
      {:else}
        <div class="poster-fallback text-muted">{title}</div>
      {/if}
    </div>

    <div class="stack gap-xs library-card-info">
      <h3 class="m-0 card-title">{title}</h3>
      <p class="text-muted text-sm card-meta">
        {year ?? ""}{genres.length ? ` · ${genres.slice(0, 2).map((g) => translateGenre(g, $language)).join(", ")}` : ""}{statusHint ? ` · ${statusHint}` : ""}
      </p>
      {#if progressPct !== null && showProgress}
        <div class="progress-track">
          <div class="progress-fill" style="width: {progressPct}%;"></div>
        </div>
      {/if}
    </div>
  </a>

  {#if onRemove}
    <button
      type="button"
      class="badge poster-badge remove-badge"
      onclick={() => onRemove()}
      aria-label={$t("watchlist.remove")}
      title={$t("watchlist.remove")}
    >✕</button>
  {/if}
</div>

<style>
  .library-card-wrap {
    position: relative;
  }

  .library-card {
    height: 100%;
    padding: 0;
    overflow: hidden;
    text-decoration: none;
    color: inherit;
    transition: transform var(--transition-fast) ease;
  }

  .library-card:hover {
    transform: translateY(-2px);
  }

  .library-card-info {
    padding: 0 var(--space-m) var(--space-m);
    flex: 1;
  }

  .card-title {
    font-size: 1rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  .card-meta {
    min-height: 2.4em;
    line-height: 1.2;
  }

  .poster {
    /* No position here: it must stay a plain in-flow (non-positioned) box, otherwise it
       paints above the earlier-in-DOM absolute-positioned .poster-badge/.remove-badge
       siblings instead of below them (CSS stacking order among position:auto siblings
       follows tree order, not source-order intuition). */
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

  .poster-badge {
    background: rgba(0, 0, 0, 0.7);
    transition: transform var(--transition-fast) ease;
  }

  /* .library-card's own hover-lift (below) only moves the <a> itself -- these badges are
     siblings (kept out of the anchor deliberately, see the click-through gotcha), so without
     this they'd stay put while the poster lifts underneath them and visibly detach. */
  .library-card-wrap:has(.library-card:hover) .poster-badge {
    transform: translateY(-2px);
  }

  .remove-badge {
    cursor: pointer;
    font: inherit;
    line-height: 1;
  }

  /* Pushes the rating star further left so it doesn't sit under the remove badge --
     both otherwise land in the same top-right corner (.poster-badge's default position). */
  .rating-badge-with-remove {
    right: calc(var(--space-m) + 2rem);
  }

  .remove-badge:hover {
    background: var(--danger);
  }

  /* 455px, not the usual 640px breakpoint: the shared .grid (minmax(200px, 1fr), 24px gap,
     16px page padding) only drops to a single column below ~456px viewport width. Above that
     it stays 2-column with ~200-292px card width, too narrow for poster+text side by side. */
  @media (max-width: 455px) {
    .library-card {
      flex-direction: row;
      align-items: stretch;
    }

    .poster {
      width: 110px;
      flex-shrink: 0;
    }

    .library-card-info {
      padding: var(--space-m);
    }

    /* At this width the poster+info row puts the title right under the top-right
       remove badge -- cap the width so the ellipsis kicks in before the text
       reaches under the button instead of running beneath it. */
    .card-title {
      max-width: 80%;
    }
  }
</style>
