<script lang="ts">
  import { fetchMovieDetail, refreshMovie, markMovieWatched, type MovieListItem } from "../lib/api/library";
  import { addToWatchlist, removeFromWatchlist } from "../lib/api/watchlist";
  import { setStreaming, unsetStreaming } from "../lib/api/streaming";
  import { addToCollection, removeFromCollection } from "../lib/api/collection";
  import { fetchRelatedMovies, type SearchResult } from "../lib/api/search";
  import { fetchMovieCast, type CastMember } from "../lib/api/people";
  import {
    fetchMovieWatchProviders, fetchMovieKeywords, fetchCollection,
    type WatchProviders, type Keyword, type TmdbCollectionDetail,
  } from "../lib/api/tmdbExtras";
  import { apiErrorMessage } from "../lib/api/errors";
  import { formatAirDate, formatRuntime } from "../lib/utils/time";
  import { translateGenre } from "../lib/utils/genres";
  import { translateStatus } from "../lib/utils/status";
  import { createLoadGuard } from "../lib/utils/loadGuard";
  import RatingWidget from "../lib/components/RatingWidget.svelte";
  import DetailMetaLine from "../lib/components/DetailMetaLine.svelte";
  import NoteModal from "../lib/components/NoteModal.svelte";
  import WatchProvidersModal from "../lib/components/WatchProvidersModal.svelte";
  import MyProviders from "../lib/components/MyProviders.svelte";
  import SearchResultCard from "../lib/components/SearchResultCard.svelte";
  import CastRow from "../lib/components/CastRow.svelte";
  import StateMessage from "../lib/components/StateMessage.svelte";
  import DetailHeaderSkeleton from "../lib/components/DetailHeaderSkeleton.svelte";
  import DetailNavRow from "../lib/components/DetailNavRow.svelte";
  import { language } from "../lib/stores/settings";
  import { toasts } from "../lib/stores/toast";
  import { t } from "../lib/i18n";

  let { id }: { id: string } = $props();

  let movie = $state<MovieListItem | null>(null);
  let error = $state("");
  let markWatchedPending = $state(false);
  let watchlistPending = $state(false);
  let streamingPending = $state(false);
  let collectionPending = $state(false);
  let menuOpen = $state(false);
  let menuRef: HTMLDivElement | undefined = $state();
  let noteModalOpen = $state(false);
  let watchProvidersModalOpen = $state(false);
  // "More like this" -- purely supplementary, a failed/empty fetch just leaves it hidden
  // instead of surfacing its own error state.
  let related = $state<SearchResult[] | null>(null);
  let cast = $state<CastMember[] | null>(null);
  // undefined while loading (MyProviders waits for it), null when TMDB has no offers here.
  let providers = $state<WatchProviders | null | undefined>(undefined);
  let keywords = $state<Keyword[] | null>(null);
  let collectionDetail = $state<TmdbCollectionDetail | null>(null);

  const guard = createLoadGuard();

  // TMDB-style single meta line ("16 · 25.09.2025 (DE) · Thriller, Krimi · 2h 42m") instead
  // of a row of pill badges -- this is descriptive metadata, not tags, so it shouldn't look
  // like any of the tag-shaped things (genres used to live here too, folded in below).
  let metaLine = $derived(
    [
      movie?.status ? translateStatus(movie.status, $language) : null,
      movie?.certification,
      movie?.released ? formatAirDate(movie.released, $language) : null,
      movie?.genres.length ? movie.genres.map((g) => translateGenre(g, $language)).join(", ") : null,
      movie?.runtime ? formatRuntime(movie.runtime, $language) : null,
    ]
      .filter((part) => part)
      .join(" • "),
  );

  async function loadMovie(id: number, token: number) {
    try {
      const result = await fetchMovieDetail(id);
      if (!guard.isCurrent(token)) return;
      movie = result;
      if (result.inLibrary) refreshMetadata(id, token);
    } catch (e) {
      if (!guard.isCurrent(token)) return;
      error = apiErrorMessage(e, "common.loadError", $t);
      return;
    }

    // Depends on movie.tmdbCollection, only known once the primary fetch above resolved.
    if (movie.tmdbCollection) {
      try {
        const result = await fetchCollection(movie.tmdbCollection.id);
        if (!guard.isCurrent(token)) return;
        collectionDetail = result;
      } catch {
        if (!guard.isCurrent(token)) return;
        collectionDetail = null;
      }
    } else {
      collectionDetail = null;
    }
  }

  /** See ShowDetail.svelte's refreshMetadata(): paint from cache, swap in fresh metadata only
   *  if the backend actually re-fetched it (cache older than a day). */
  async function refreshMetadata(id: number, token: number) {
    const { refreshed } = await refreshMovie(id).catch(() => ({ refreshed: false }));
    if (!refreshed || !guard.isCurrent(token)) return;
    const result = await fetchMovieDetail(id).catch(() => null);
    if (!result || !guard.isCurrent(token)) return;
    movie = result;
  }

  async function loadCast(id: number, token: number) {
    const result = await fetchMovieCast(id).catch(() => null);
    if (!guard.isCurrent(token)) return;
    cast = result;
  }

  async function loadRelated(id: number, token: number) {
    const result = await fetchRelatedMovies(id).catch(() => null);
    if (!guard.isCurrent(token)) return;
    related = result;
  }

  async function loadProviders(id: number, token: number) {
    providers = undefined;
    const result = await fetchMovieWatchProviders(id).catch(() => null);
    if (!guard.isCurrent(token)) return;
    providers = result;
  }

  async function loadKeywords(id: number, token: number) {
    const result = await fetchMovieKeywords(id).catch(() => null);
    if (!guard.isCurrent(token)) return;
    keywords = result;
  }

  // None of these five depend on each other (collectionDetail depends on movie, but that's
  // chained inside loadMovie itself) -- fired independently instead of gated behind a single
  // Promise.allSettled, so the header can paint as soon as the primary movie fetch resolves
  // instead of waiting for the slowest of the five (cast/related/providers/keywords proxy to
  // TMDB and can take noticeably longer than the local movie lookup).
  async function load(movieId: string) {
    const token = guard.next();
    error = "";
    const id = Number(movieId);
    // Each loadX() commits its own field as soon as ITS OWN fetch resolves (that's what lets
    // the header paint early) -- Promise.all here only makes `load()` itself resolve once
    // everything has settled, for any future caller that needs to know the whole page is up
    // to date (see ShowDetail.svelte's identical pattern).
    await Promise.all([
      loadMovie(id, token),
      loadCast(id, token),
      loadRelated(id, token),
      loadProviders(id, token),
      loadKeywords(id, token),
    ]);
  }

  async function handleMarkWatched() {
    if (!movie) return;
    markWatchedPending = true;
    try {
      await markMovieWatched(movie.id);
      movie.watchedAt = new Date().toISOString();
      // Mirrors the server: a watched movie leaves the watchlist.
      movie.onWatchlist = false;
      toasts.push($t("continueWatching.markWatchedSuccess"), "success");
    } catch (e) {
      toasts.push(apiErrorMessage(e, "detail.markWatchedError", $t), "error");
    } finally {
      markWatchedPending = false;
    }
  }

  /** No confirm dialog (unlike the Watchlist grid view) -- a deliberate single action on a
   *  detail page, low accidental-click risk. */
  async function handleToggleWatchlist() {
    if (!movie) return;
    const wasOnWatchlist = movie.onWatchlist;
    watchlistPending = true;
    try {
      if (wasOnWatchlist) {
        await removeFromWatchlist("movie", movie.id);
      } else {
        await addToWatchlist("movie", movie.id);
      }
      movie.onWatchlist = !wasOnWatchlist;
      toasts.push($t(wasOnWatchlist ? "watchlist.removeSuccess" : "watchlist.addSuccess"), "success");
    } catch (e) {
      toasts.push(apiErrorMessage(e, wasOnWatchlist ? "watchlist.removeError" : "watchlist.addError", $t), "error");
    } finally {
      watchlistPending = false;
    }
  }

  /** No confirm dialog, same reasoning as handleToggleWatchlist(). */
  /** The manual "I can watch this via streaming" flag, same watchlist rule as the collection. */
  async function handleToggleStreaming() {
    if (!movie) return;
    const wasStreaming = movie.streaming;
    streamingPending = true;
    try {
      if (wasStreaming) {
        await unsetStreaming("movie", movie.id);
      } else {
        await setStreaming("movie", movie.id);
      }
      movie.streaming = !wasStreaming;
      if (!wasStreaming && !movie.watchedAt) movie.onWatchlist = true;
      toasts.push($t(wasStreaming ? "streaming.removeSuccess" : "streaming.addSuccess"), "success");
    } catch (e) {
      toasts.push(apiErrorMessage(e, "common.actionError", $t), "error");
    } finally {
      streamingPending = false;
    }
  }

  async function handleToggleCollection() {
    if (!movie) return;
    const wasInCollection = movie.inCollection;
    collectionPending = true;
    try {
      if (wasInCollection) {
        await removeFromCollection(movie.id);
      } else {
        await addToCollection(movie.id);
      }
      movie.inCollection = !wasInCollection;
      // Mirrors the server: an unwatched movie you own goes onto the watchlist.
      if (!wasInCollection && !movie.watchedAt) movie.onWatchlist = true;
      toasts.push($t(wasInCollection ? "collection.removeSuccess" : "collection.addSuccess"), "success");
    } catch (e) {
      toasts.push(apiErrorMessage(e, wasInCollection ? "collection.removeError" : "collection.addError", $t), "error");
    } finally {
      collectionPending = false;
    }
  }

  function handleWindowClick(e: MouseEvent) {
    if (menuOpen && menuRef && !menuRef.contains(e.target as Node)) {
      menuOpen = false;
    }
  }

  function handleWindowKeydown(e: KeyboardEvent) {
    if (e.key === "Escape") {
      menuOpen = false;
    }
  }

  $effect(() => {
    load(id);
  });
</script>

<svelte:window onclick={handleWindowClick} onkeydown={handleWindowKeydown} />

<div class="container stack gap-l page">
  <DetailNavRow type="movie" id={Number(id)} />
  {#if error}
    <StateMessage variant="error" text={error} />
  {:else if !movie}
    <DetailHeaderSkeleton />
  {:else}
    <div class="row gap-l wrap detail-head">
      <div class="poster">
        {#if movie.posterUrl}
          <img src={movie.posterUrl} alt={$t("detail.posterAlt", { title: movie.title })} />
        {/if}
      </div>

      <div class="stack gap-s grow detail-info">
        <div class="row space-between">
          <h1 class="m-0">{movie.title} {#if movie.year}<span class="text-muted">({movie.year})</span>{/if}</h1>
          <div class="menu-container" bind:this={menuRef}>
            <button
              class="btn-icon"
              onclick={() => (menuOpen = !menuOpen)}
              aria-expanded={menuOpen}
              aria-label={$t("detail.moreActions")}
            >⋮</button>
            {#if menuOpen}
              <div class="menu-popover stack gap-xs" role="menu">
                <a
                  class="menu-item"
                  role="menuitem"
                  href={`https://www.themoviedb.org/movie/${movie.id}`}
                  target="_blank"
                  rel="noopener"
                  onclick={() => (menuOpen = false)}
                >
                  {$t("detail.openInTmdb")}
                </a>
                {#if movie.imdbId}
                  <a
                    class="menu-item"
                    role="menuitem"
                    href={`https://www.imdb.com/title/${movie.imdbId}/`}
                    target="_blank"
                    rel="noopener"
                    onclick={() => (menuOpen = false)}
                  >
                    {$t("detail.openInImdb")}
                  </a>
                {/if}
                {#if providers}
                  <button
                    class="menu-item"
                    role="menuitem"
                    onclick={() => { menuOpen = false; watchProvidersModalOpen = true; }}
                  >
                    {$t("detail.watchProvidersHeading")}
                  </button>
                {/if}
                <button
                  class="menu-item"
                  role="menuitem"
                  onclick={() => { menuOpen = false; noteModalOpen = true; }}
                >
                  {$t("notes.menuLabel")}
                </button>
              </div>
            {/if}
          </div>
        </div>
        {#if movie.note}<p class="text-muted note-preview">{movie.note}</p>{/if}
        <DetailMetaLine voteAverage={movie.voteAverage} voteCount={movie.voteCount} {metaLine} />
        <MyProviders {providers} separator={false} onOpen={() => (watchProvidersModalOpen = true)} />
        <p>{movie.overview}</p>

        <div class="row gap-s wrap">
          <RatingWidget itemType="movie" id={movie.id} bind:rating={movie.rating} />
          <!-- Toggles: fixed label, green while it applies (same pattern as the streaming one). -->
          <button
            type="button"
            class="btn btn-sm {movie.onWatchlist ? 'btn-primary' : 'btn-secondary'}"
            aria-pressed={movie.onWatchlist}
            disabled={watchlistPending}
            onclick={handleToggleWatchlist}
          >
            {$t("watchlist.toggle")}
          </button>
          <!-- Owning/streaming only matters for what's still to watch, a watched movie loses both. -->
          {#if !movie.watchedAt}
            <button
              type="button"
              class="btn btn-sm {movie.inCollection ? 'btn-primary' : 'btn-secondary'}"
              aria-pressed={movie.inCollection}
              disabled={collectionPending}
              onclick={handleToggleCollection}
            >
              {$t("collection.toggle")}
            </button>
            <button
              type="button"
              class="btn btn-sm {movie.streaming ? 'btn-primary' : 'btn-secondary'}"
              aria-pressed={movie.streaming}
              disabled={streamingPending}
              onclick={handleToggleStreaming}
            >
              {$t("streaming.toggle")}
            </button>
          {/if}
          {#if movie.watchedAt}
            <span class="badge">{$t("detail.watched")}</span>
          {:else}
            <button type="button" class="btn btn-secondary btn-sm" disabled={markWatchedPending} onclick={handleMarkWatched}>
              {$t("detail.markWatched")}
            </button>
          {/if}
        </div>

        {#if keywords && keywords.length > 0}
          <p class="row gap-xs wrap">
            {#each keywords as kw (kw.id)}<span class="badge">{kw.name}</span>{/each}
          </p>
        {/if}
      </div>
    </div>

    {#if collectionDetail && collectionDetail.parts.length > 0}
      <div class="stack gap-s collection-section">
        <h2 class="m-0 card-subtitle">{$t("detail.collectionHeading", { name: collectionDetail.name })}</h2>
        <div class="grid">
          {#each collectionDetail.parts as result (`${result.type}-${result.id}`)}
            <SearchResultCard {result} />
          {/each}
        </div>
      </div>
    {/if}

    {#if cast && cast.length > 0}
      <div class="stack gap-s cast-section">
        <h2 class="m-0 card-subtitle">{$t("detail.castHeading")}</h2>
        <CastRow {cast} />
      </div>
    {/if}

    {#if related && related.length > 0}
      <div class="stack gap-s related-section">
        <h2 class="m-0 card-subtitle">{$t("detail.relatedMoviesHeading")}</h2>
        <div class="grid">
          {#each related as result (`${result.type}-${result.id}`)}
            <SearchResultCard {result} />
          {/each}
        </div>
      </div>
    {/if}

    <NoteModal
      open={noteModalOpen}
      itemType="movie"
      id={movie.id}
      bind:note={movie.note}
      onClose={() => (noteModalOpen = false)}
    />
    <WatchProvidersModal
      open={watchProvidersModalOpen}
      providers={providers ?? null}
      onClose={() => (watchProvidersModalOpen = false)}
    />
  {/if}
</div>

<style>
  .cast-section,
  .related-section,
  .collection-section {
    margin-top: var(--space-l);
    padding-top: var(--space-xl);
    border-top: 1px solid var(--border);
  }

  .menu-container {
    position: relative;
    flex-shrink: 0;
  }

  .note-preview {
    font-size: 0.9rem;
    font-style: italic;
    white-space: pre-wrap;
  }

  .btn-icon {
    background: none;
    border: 1px solid var(--border);
    border-radius: var(--radius-s);
    color: var(--text-muted);
    cursor: pointer;
    font-size: 1.1rem;
    line-height: 1;
    padding: var(--space-xs) var(--space-s);
  }

  .btn-icon:hover {
    color: var(--text);
    border-color: var(--text-muted);
  }

  .menu-popover {
    position: absolute;
    top: calc(100% + var(--space-xs));
    right: 0;
    z-index: 10;
    min-width: 180px;
    width: max-content;
    max-width: 320px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: var(--space-xs);
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.15);
  }

  .menu-item {
    display: block;
    width: 100%;
    background: none;
    border: none;
    border-radius: var(--radius-s);
    color: var(--text);
    cursor: pointer;
    font: inherit;
    text-align: left;
    text-decoration: none;
    padding: var(--space-s);
  }

  .menu-item:hover {
    background: var(--border);
  }

  @media (max-width: 640px) {
    .poster {
      width: 100%;
    }
  }
</style>
