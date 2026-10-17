<script lang="ts">
  // One filterable poster grid for a section tab (Shows: Watchlist/Waiting/Finished/All,
  // Movies: Watchlist/Watched/All). `base` fixes what the tab is about, everything else
  // (availability, FilterBar, sort) is the user's and lives in the URL.
  import { onMount } from "svelte";
  import { navigate, currentPath, currentSearch } from "../router";
  import { apiErrorMessage } from "../api/errors";
  import {
    fetchShows, fetchMovies, fetchGenres,
    type ShowCardItem, type MovieCardItem, type LibraryFilters, type AvailableFilter,
  } from "../api/library";
  import { removeFromWatchlist } from "../api/watchlist";
  import { toasts } from "../stores/toast";
  import { browseContext } from "../stores/browseContext";
  import { libraryRefreshed } from "../stores/backgroundRefresh";
  import { isAvailable } from "../utils/availability";
  import { createLoadGuard } from "../utils/loadGuard";
  import FilterBar from "./FilterBar.svelte";
  import LibraryCard from "./LibraryCard.svelte";
  import StateMessage from "./StateMessage.svelte";
  import SkeletonGrid from "./SkeletonGrid.svelte";
  import ConfirmDialog from "./ConfirmDialog.svelte";
  import { t } from "../i18n";

  let {
    type,
    base,
    defaultSort,
    sortOptions,
    emptyKey,
    emptyIcon,
    removable = false,
    showStatusToggle = false,
  }: {
    type: "shows" | "movies";
    base: Pick<LibraryFilters, "view" | "progress">;
    defaultSort: string;
    sortOptions: { value: string; label: string }[];
    emptyKey: string;
    emptyIcon?: string;
    /** Watchlist tabs: a remove badge on each card (with confirm). */
    removable?: boolean;
    showStatusToggle?: boolean;
  } = $props();

  function filtersFromUrl(): LibraryFilters {
    const params = new URLSearchParams(window.location.search);
    const filters: LibraryFilters = {
      ...base,
      sort: params.get("sort") ?? defaultSort,
      dir: (params.get("dir") as LibraryFilters["dir"]) ?? "",
    };
    if (params.get("genres")) filters.genres = params.get("genres")!.split(",");
    if (params.get("statuses")) filters.statuses = params.get("statuses")!.split(",");
    if (params.get("year_min")) filters.yearMin = Number(params.get("year_min"));
    if (params.get("year_max")) filters.yearMax = Number(params.get("year_max"));
    if (params.get("rating_min")) filters.ratingMin = Number(params.get("rating_min"));
    if (params.get("search")) filters.search = params.get("search")!;
    const available = params.get("available");
    if (available === "yes" || available === "no") filters.available = available;
    return filters;
  }

  // Captured once: the tab's own path, the URL query is rewritten on it below.
  const path = $currentPath;
  let filters = $state<LibraryFilters>(filtersFromUrl());
  let items = $state<(ShowCardItem | MovieCardItem)[] | null>(null);
  let genreOptions = $state<string[]>([]);
  let error = $state("");

  const guard = createLoadGuard();

  const availableOptions: { value: AvailableFilter | undefined; key: string }[] = [
    { value: undefined, key: "filter.all" },
    { value: "yes", key: "availability.available" },
    { value: "no", key: "availability.unavailable" },
  ];

  async function load() {
    const token = guard.next();
    error = "";
    try {
      const result = type === "shows" ? await fetchShows(filters) : await fetchMovies(filters);
      if (!guard.isCurrent(token)) return;
      items = result;
    } catch (e) {
      if (!guard.isCurrent(token)) return;
      error = apiErrorMessage(e, "common.loadError", $t);
    }
  }

  function syncUrl() {
    const params = new URLSearchParams();
    if (filters.available) params.set("available", filters.available);
    if (filters.genres?.length) params.set("genres", filters.genres.join(","));
    if (filters.statuses?.length) params.set("statuses", filters.statuses.join(","));
    if (filters.yearMin) params.set("year_min", String(filters.yearMin));
    if (filters.yearMax) params.set("year_max", String(filters.yearMax));
    if (filters.ratingMin) params.set("rating_min", String(filters.ratingMin));
    if (filters.search) params.set("search", filters.search);
    if (filters.sort && filters.sort !== defaultSort) params.set("sort", filters.sort);
    if (filters.dir) params.set("dir", filters.dir);
    const query = params.toString();
    navigate(query ? `${path}?${query}` : path, true);
  }

  $effect(() => {
    // Explicitly read dependencies, but do NOT touch items here --
    // otherwise the effect would retrigger itself via load() (infinite loop).
    JSON.stringify(filters);
    syncUrl();
    load();
  });

  onMount(async () => {
    // Genres are a convenience for the filter bar, a failed fetch just leaves the chips empty.
    genreOptions = await fetchGenres(type, base.view ?? "all").catch(() => []);
  });

  // Silently reloads after the app-wide background refresh picked up new metadata.
  let seenRefresh = $libraryRefreshed;
  $effect(() => {
    if ($libraryRefreshed === seenRefresh) return;
    seenRefresh = $libraryRefreshed;
    load();
  });

  $effect(() => {
    if (items) {
      browseContext.set({
        sourcePath: $currentPath + $currentSearch,
        items: items.map((item) => ({ type: type === "shows" ? "show" : "movie", id: item.id })),
      });
    }
  });

  function setAvailable(next: AvailableFilter | undefined) {
    if (filters.available === next) return;
    filters = { ...filters, available: next };
  }

  let pendingRemove = $state<{ id: number; title: string } | null>(null);

  async function confirmRemove() {
    if (!pendingRemove) return;
    const { id } = pendingRemove;
    pendingRemove = null;
    try {
      await removeFromWatchlist(type === "shows" ? "show" : "movie", id);
      items = items ? items.filter((item) => item.id !== id) : items;
      toasts.push($t("watchlist.removeSuccess"), "success");
    } catch (e) {
      toasts.push(apiErrorMessage(e, "watchlist.removeError", $t), "error");
    }
  }
</script>

<div class="row gap-s wrap">
  {#each availableOptions as option (option.key)}
    <button class="btn btn-sm {filters.available === option.value ? 'btn-primary' : 'btn-secondary'}" onclick={() => setAvailable(option.value)}>{$t(option.key)}</button>
  {/each}
</div>

<FilterBar bind:filters {genreOptions} {showStatusToggle} {sortOptions} />

{#if error}
  <StateMessage variant="error" text={error} />
{:else if items === null}
  <SkeletonGrid />
{:else if items.length === 0}
  <StateMessage variant="empty" text={$t(emptyKey)} icon={emptyIcon} />
{:else}
  <div class="grid">
    {#each items as item (item.id)}
      {#if type === "shows"}
        {@const show = item as ShowCardItem}
        <LibraryCard
          href={`/show/${show.id}`}
          title={show.title}
          year={show.year}
          posterUrl={show.posterUrl}
          genres={show.genres}
          rating={show.rating}
          status={show.status}
          progress={show.progress}
          showProgress={base.view !== "watchlist"}
          available={isAvailable(show)}
          onRemove={removable ? () => (pendingRemove = { id: show.id, title: show.title }) : undefined}
        />
      {:else}
        {@const movie = item as MovieCardItem}
        <LibraryCard
          href={`/movie/${movie.id}`}
          title={movie.title}
          year={movie.year}
          posterUrl={movie.posterUrl}
          genres={movie.genres}
          rating={movie.rating}
          status={movie.status}
          available={isAvailable(movie)}
          onRemove={removable ? () => (pendingRemove = { id: movie.id, title: movie.title }) : undefined}
        />
      {/if}
    {/each}
  </div>
{/if}

<ConfirmDialog
  open={pendingRemove !== null}
  title={$t("watchlist.removeConfirmTitle")}
  message={$t("watchlist.removeConfirmBody", { title: pendingRemove?.title ?? "" })}
  confirmLabel={$t("common.confirm")}
  cancelLabel={$t("common.cancel")}
  variant="danger"
  onConfirm={confirmRemove}
  onCancel={() => (pendingRemove = null)}
/>
