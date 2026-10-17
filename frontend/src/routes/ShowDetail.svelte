<script lang="ts">
  import { fetchShowDetail, refreshShow, hideShow, unhideShow, type ShowListItem } from "../lib/api/library";
  import { setStreaming, unsetStreaming } from "../lib/api/streaming";
  import { removeFromWatchlist, addToWatchlist } from "../lib/api/watchlist";
  import { fetchRelatedShows, type SearchResult } from "../lib/api/search";
  import { fetchShowCast, type CastMember } from "../lib/api/people";
  import {
    fetchShowWatchProviders, fetchShowKeywords,
    type WatchProviders, type Keyword,
  } from "../lib/api/tmdbExtras";
  import { apiErrorMessage } from "../lib/api/errors";
  import { formatAirDate, formatRelativeTime, formatRuntime } from "../lib/utils/time";
  import { translateGenre } from "../lib/utils/genres";
  import { translateStatus } from "../lib/utils/status";
  import { createLoadGuard } from "../lib/utils/loadGuard";
  import RatingWidget from "../lib/components/RatingWidget.svelte";
  import DetailMetaLine from "../lib/components/DetailMetaLine.svelte";
  import NoteModal from "../lib/components/NoteModal.svelte";
  import WatchProvidersModal from "../lib/components/WatchProvidersModal.svelte";
  import MyProviders from "../lib/components/MyProviders.svelte";
  import EpisodeList from "../lib/components/EpisodeList.svelte";
  import SearchResultCard from "../lib/components/SearchResultCard.svelte";
  import CastRow from "../lib/components/CastRow.svelte";
  import StateMessage from "../lib/components/StateMessage.svelte";
  import DetailHeaderSkeleton from "../lib/components/DetailHeaderSkeleton.svelte";
  import DetailNavRow from "../lib/components/DetailNavRow.svelte";
  import ConfirmDialog from "../lib/components/ConfirmDialog.svelte";
  import { language } from "../lib/stores/settings";
  import { toasts } from "../lib/stores/toast";
  import { t } from "../lib/i18n";

  let { id }: { id: string } = $props();

  let show = $state<ShowListItem | null>(null);
  let error = $state("");
  let hiddenPending = $state(false);
  let menuOpen = $state(false);
  let menuRef: HTMLDivElement | undefined = $state();
  let noteModalOpen = $state(false);
  let watchProvidersModalOpen = $state(false);
  let removeConfirmOpen = $state(false);
  let streamingPending = $state(false);
  // "More like this" -- purely supplementary, a failed/empty fetch just leaves it hidden
  // instead of surfacing its own error state.
  let related = $state<SearchResult[] | null>(null);
  let cast = $state<CastMember[] | null>(null);
  // undefined while loading (MyProviders waits for it), null when TMDB has no offers here.
  let providers = $state<WatchProviders | null | undefined>(undefined);
  let keywords = $state<Keyword[] | null>(null);
  // Bumped after a background metadata refresh, so EpisodeList reloads (new episodes) in place.
  let episodeListVersion = $state(0);

  const guard = createLoadGuard();
  const refreshGuard = createLoadGuard();

  let started = $derived((show?.progress?.completed ?? 0) > 0);
  // Ended and fully watched: the streaming flag would be dropped right away (see SyncService),
  // so the toggle isn't offered.
  let finished = $derived(
    !!show?.progress && started && show.progress.completed >= show.progress.aired
      && (show.status === "ended" || show.status === "canceled")
  );

  // TMDB-style single meta line, see MovieDetail.svelte's identical treatment.
  let metaLine = $derived(
    [
      show?.status ? translateStatus(show.status, $language) : null,
      show?.network,
      show?.certification,
      show?.genres.length ? show.genres.map((g) => translateGenre(g, $language)).join(", ") : null,
      show?.runtime ? formatRuntime(show.runtime, $language) : null,
    ]
      .filter((part) => part)
      .join(" • "),
  );

  async function loadShow(id: number, token: number) {
    try {
      const result = await fetchShowDetail(id);
      if (!guard.isCurrent(token)) return;
      show = result;
      if (result.inLibrary) refreshMetadata(id, token);
    } catch (e) {
      if (!guard.isCurrent(token)) return;
      error = apiErrorMessage(e, "common.loadError", $t);
    }
  }

  /** The page paints from the local cache first and never waits for TMDB: the backend only
   *  re-fetches when the cached metadata is older than a day, and only then is the fresh show
   *  swapped in place. Failures are silent, the cached data is still perfectly usable. */
  async function refreshMetadata(id: number, token: number) {
    const { refreshed } = await refreshShow(id).catch(() => ({ refreshed: false }));
    if (!refreshed || !guard.isCurrent(token)) return;
    const result = await fetchShowDetail(id).catch(() => null);
    if (!result || !guard.isCurrent(token)) return;
    show = result;
    episodeListVersion++;
  }

  async function loadCast(id: number, token: number) {
    const result = await fetchShowCast(id).catch(() => null);
    if (!guard.isCurrent(token)) return;
    cast = result;
  }

  async function loadRelated(id: number, token: number) {
    const result = await fetchRelatedShows(id).catch(() => null);
    if (!guard.isCurrent(token)) return;
    related = result;
  }

  async function loadProviders(id: number, token: number) {
    providers = undefined;
    const result = await fetchShowWatchProviders(id).catch(() => null);
    if (!guard.isCurrent(token)) return;
    providers = result;
  }

  async function loadKeywords(id: number, token: number) {
    const result = await fetchShowKeywords(id).catch(() => null);
    if (!guard.isCurrent(token)) return;
    keywords = result;
  }

  // None of these five depend on each other -- fired independently instead of gated behind a
  // single Promise.allSettled, so the header can paint as soon as the primary show fetch
  // resolves instead of waiting for the slowest of the five (cast/related/providers/keywords
  // proxy to TMDB and can take noticeably longer than the local show lookup).
  async function load(showId: string) {
    const token = guard.next();
    error = "";
    const id = Number(showId);
    // Each loadX() commits its own field as soon as ITS OWN fetch resolves (that's what lets
    // the header paint early) -- Promise.all here only makes `load()` itself resolve once
    // everything has settled, for callers that need to know the whole page is up to date
    // (none right now, the in-place refreshProgress() covers every mutation on this page).
    await Promise.all([
      loadShow(id, token),
      loadCast(id, token),
      loadRelated(id, token),
      loadProviders(id, token),
      loadKeywords(id, token),
    ]);
  }

  /** Re-fetches the show in place (no `show = null` reset) after an episode/season watch
   *  mutation, so the progress summary card reflects it without flashing the whole page back
   *  to a loading state and collapsing the episode list's expanded/pending state. */
  async function refreshProgress() {
    // Own guard: bumping the page guard here would make the still-running cast/related/
    // providers/keywords loads of load() drop their results, leaving those sections empty.
    const token = refreshGuard.next();
    const showId = Number(id);
    try {
      const result = await fetchShowDetail(showId);
      if (!refreshGuard.isCurrent(token) || Number(id) !== showId) return;
      show = result;
    } catch {
      // The episode list itself already reported success/failure for the mutation --
      // a failed background refresh just leaves the progress card slightly stale until
      // the next navigation, not worth surfacing a second, unrelated error for.
    }
  }

  /** Toggles whether the show is hidden from the Continue Watching calculation -- watch
   *  history and the library stay untouched either way. Updates show.progress.hidden in
   *  place instead of a full reload, matching refreshProgress()'s lightweight-update approach. */
  async function handleToggleHidden() {
    if (!show?.progress) return;
    const wasHidden = show.progress.hidden;
    hiddenPending = true;
    try {
      if (wasHidden) {
        await unhideShow(show.id);
      } else {
        await hideShow(show.id);
      }
      show.progress.hidden = !wasHidden;
      toasts.push($t(wasHidden ? "detail.resumeSuccess" : "detail.cancelSuccess"), "success");
    } catch (e) {
      toasts.push(apiErrorMessage(e, wasHidden ? "detail.unhideError" : "detail.hideError", $t), "error");
    } finally {
      hiddenPending = false;
    }
  }

  function handleRemoveFromWatchlist() {
    removeConfirmOpen = true;
  }

  async function confirmRemoveFromWatchlist() {
    removeConfirmOpen = false;
    if (!show) return;
    try {
      await removeFromWatchlist("show", show.id);
      show.onWatchlist = false;
      toasts.push($t("watchlist.removeSuccess"), "success");
    } catch (e) {
      toasts.push(apiErrorMessage(e, "watchlist.removeError", $t), "error");
    }
  }

  async function handleAddToWatchlist() {
    if (!show) return;
    try {
      await addToWatchlist("show", show.id);
      // addToWatchlist() syncs the show first if it wasn't local yet (e.g. added straight
      // from a preview/search result) -- refreshProgress() picks up inLibrary/collectedSeasons
      // too (not just onWatchlist), so the episode list mounts without a manual page refresh.
      // In-place refresh, no full loading-state flash (see refreshProgress()'s own comment).
      await refreshProgress();
      toasts.push($t("watchlist.addSuccess"), "success");
    } catch (e) {
      toasts.push(apiErrorMessage(e, "watchlist.addError", $t), "error");
    }
  }

  /** The manual "I can watch this via streaming" flag. Setting it on an unstarted show also
   *  puts it on the watchlist (server-side), so refetch instead of flipping the flag locally. */
  async function handleToggleStreaming() {
    if (!show) return;
    const wasStreaming = show.streaming;
    streamingPending = true;
    try {
      if (wasStreaming) {
        await unsetStreaming("show", show.id);
      } else {
        await setStreaming("show", show.id);
      }
      await refreshProgress();
      toasts.push($t(wasStreaming ? "streaming.removeSuccess" : "streaming.addSuccess"), "success");
    } catch (e) {
      toasts.push(apiErrorMessage(e, "common.actionError", $t), "error");
    } finally {
      streamingPending = false;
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
  <DetailNavRow type="show" id={Number(id)} />
  {#if error}
    <StateMessage variant="error" text={error} />
  {:else if !show}
    <DetailHeaderSkeleton />
  {:else}
    <div class="row gap-l wrap detail-head">
      <div class="poster">
        {#if show.posterUrl}
          <img src={show.posterUrl} alt={$t("detail.posterAlt", { title: show.title })} />
        {/if}
      </div>

      <div class="stack gap-s grow detail-info">
        <div class="row space-between">
          <h1 class="m-0">{show.title} {#if show.year}<span class="text-muted">({show.year})</span>{/if}</h1>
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
                  href={`https://www.themoviedb.org/tv/${show.id}`}
                  target="_blank"
                  rel="noopener"
                  onclick={() => (menuOpen = false)}
                >
                  {$t("detail.openInTmdb")}
                </a>
                {#if show.imdbId}
                  <a
                    class="menu-item"
                    role="menuitem"
                    href={`https://www.imdb.com/title/${show.imdbId}/`}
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
                <!-- Canceling only makes sense for a started show, an unstarted one is simply
                     taken off the watchlist. -->
                {#if show.progress && started}
                  <button
                    class="menu-item"
                    role="menuitem"
                    disabled={hiddenPending}
                    onclick={() => { menuOpen = false; handleToggleHidden(); }}
                  >
                    {show.progress.hidden ? $t("detail.resume") : $t("detail.cancel")}
                  </button>
                {/if}
                {#if show.onWatchlist}
                  <button
                    class="menu-item"
                    role="menuitem"
                    onclick={() => { menuOpen = false; handleRemoveFromWatchlist(); }}
                  >
                    {$t("watchlist.remove")}
                  </button>
                {:else if !started}
                  <!-- The watchlist is "not started yet", a started show would leave it again. -->
                  <button
                    class="menu-item"
                    role="menuitem"
                    onclick={() => { menuOpen = false; handleAddToWatchlist(); }}
                  >
                    {$t("watchlist.add")}
                  </button>
                {/if}
              </div>
            {/if}
          </div>
        </div>
        {#if show.note}<p class="text-muted note-preview">{show.note}</p>{/if}
        <DetailMetaLine voteAverage={show.voteAverage} voteCount={show.voteCount} {metaLine} />
        <p>{show.overview}</p>

        <div class="row gap-s wrap">
          <RatingWidget itemType="show" id={show.id} bind:rating={show.rating} />
          {#if !finished}
            <button
              type="button"
              class="btn btn-sm {show.streaming ? 'btn-primary' : 'btn-secondary'}"
              aria-pressed={show.streaming}
              disabled={streamingPending}
              onclick={handleToggleStreaming}
            >
              {$t("streaming.toggle")}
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

    {#if show.inLibrary}
      <div class="stack gap-s">
        <div class="stack gap-xs">
          <h2 class="m-0 card-subtitle">
            {$t("detail.episodesHeading")}
            {#if show.progress}
              <span class="text-muted episodes-progress">
                • {$t("detail.episodesWatchedShort", { completed: show.progress.completed, aired: show.progress.aired })}
                {#if show.progress.aired > 0}({Math.round((show.progress.completed / show.progress.aired) * 100)}%){/if}
              </span>
            {/if}
            <MyProviders {providers} onOpen={() => (watchProvidersModalOpen = true)} />
          </h2>
          {#if show.progress}
            <p class="text-muted text-sm m-0">
              {$t("detail.lastWatched", { time: formatRelativeTime(show.progress.lastWatchedAt, $language) })}
              {#if show.progress.nextEpisode}
                •
                {$t("detail.nextEpisode", {
                  code: `S${String(show.progress.nextEpisode.season).padStart(2, "0")}E${String(show.progress.nextEpisode.number).padStart(2, "0")}`,
                })}
                {#if show.progress.nextEpisode.title} · {show.progress.nextEpisode.title}{/if}
                {#if show.progress.nextEpisode.firstAired} · {formatAirDate(show.progress.nextEpisode.firstAired, $language)}{/if}
              {/if}
            </p>
          {/if}
        </div>
        <EpisodeList showId={show.id} collectedSeasons={show.collectedSeasons} version={episodeListVersion} onWatchChange={refreshProgress} />
      </div>
    {:else}
      <div class="card stack gap-s preview-hint">
        <p class="text-muted m-0">{$t("detail.notInLibraryHint")}</p>
        <div class="row gap-s wrap">
          <button
            type="button"
            class="btn btn-primary btn-sm preview-hint-action"
            onclick={handleAddToWatchlist}
          >
            {$t("watchlist.add")}
          </button>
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
        <h2 class="m-0 card-subtitle">{$t("detail.relatedShowsHeading")}</h2>
        <div class="grid">
          {#each related as result (`${result.type}-${result.id}`)}
            <SearchResultCard {result} />
          {/each}
        </div>
      </div>
    {/if}

    <ConfirmDialog
      open={removeConfirmOpen}
      title={$t("watchlist.removeConfirmTitle")}
      message={$t("watchlist.removeConfirmBody", { title: show.title })}
      confirmLabel={$t("common.confirm")}
      cancelLabel={$t("common.cancel")}
      variant="danger"
      onConfirm={confirmRemoveFromWatchlist}
      onCancel={() => (removeConfirmOpen = false)}
    />

    <NoteModal
      open={noteModalOpen}
      itemType="show"
      id={show.id}
      bind:note={show.note}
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
  .menu-container {
    position: relative;
    flex-shrink: 0;
  }

  .note-preview {
    font-size: 0.9rem;
    font-style: italic;
    white-space: pre-wrap;
  }

  .preview-hint-action {
    align-self: flex-start;
  }

  .cast-section,
  .related-section {
    margin-top: var(--space-l);
    padding-top: var(--space-xl);
    border-top: 1px solid var(--border);
  }

  .episodes-progress {
    font-size: 0.9rem;
    font-weight: 400;
  }

  @media (max-width: 640px) {
    .poster {
      width: 100%;
    }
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

  .menu-item:disabled {
    opacity: 0.6;
    cursor: default;
  }
</style>
