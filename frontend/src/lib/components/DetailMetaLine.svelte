<script lang="ts">
  // Shared by MovieDetail.svelte/ShowDetail.svelte -- the TMDB-style single meta line ("16 ·
  // 25.09.2025 (DE) · Thriller, Krimi · 2h 42m") plus the gold rating badge next to it. Each
  // page still builds its own `metaLine` string (the fields differ: movies have a release
  // date, shows have a network), only the presentation is shared here.
  let {
    voteAverage,
    voteCount,
    metaLine,
  }: {
    voteAverage: number | null;
    voteCount: number | null;
    metaLine: string;
  } = $props();
</script>

{#if voteAverage || metaLine}
  <p class="row gap-xs wrap meta-line">
    {#if voteAverage}
      <span class="row gap-xs tmdb-rating">
        <span class="tmdb-rating-star">★</span>
        <span class="tmdb-rating-value">{voteAverage.toFixed(1)}</span>
        {#if voteCount}<span class="text-muted text-sm">({voteCount})</span>{/if}
      </span>
    {/if}
    {#if voteAverage && metaLine}<span class="text-muted">•</span>{/if}
    {#if metaLine}<span class="text-muted">{metaLine}</span>{/if}
  </p>
{/if}

<style>
  .meta-line {
    font-size: 0.9rem;
  }

  .tmdb-rating {
    align-items: baseline;
  }

  .tmdb-rating-star {
    font-size: 1.3rem;
    line-height: 1;
    color: #a16207;
  }

  .tmdb-rating-value {
    font-size: 1.15rem;
    font-weight: 700;
  }

  @media (prefers-color-scheme: dark) {
    .tmdb-rating-star {
      color: #fbbf24;
    }
  }

  :root[data-theme="dark"] .tmdb-rating-star {
    color: #fbbf24;
  }
</style>
