<script lang="ts">
  import SubTabs from "../lib/components/SubTabs.svelte";
  import MediaList from "../lib/components/MediaList.svelte";
  import type { ListView } from "../lib/api/library";
  import { t } from "../lib/i18n";

  let { tab }: { tab: ListView } = $props();

  const tabs = [
    { href: "/movies", key: "nav.watchlist" },
    { href: "/movies/watched", key: "movies.watched" },
    { href: "/movies/all", key: "filter.all" },
  ];

  // Watchlist = not watched yet (marking a movie watched takes it off), "All" also holds
  // unwatched movies taken off the watchlist, which would otherwise be unreachable.
  const defaultSorts: Record<ListView, string> = { watchlist: "listed", watched: "added", all: "title" };

  const sortOptions = $derived([
    ...(tab === "watchlist" ? [{ value: "listed", label: $t("watchlist.sort.added") }] : []),
    { value: "title", label: $t("library.sort.title") },
    { value: "year", label: $t("library.sort.year") },
    { value: "rating", label: $t("library.sort.rating") },
    ...(tab === "watched" ? [{ value: "added", label: $t("library.sort.added") }] : []),
  ]);
</script>

<div class="container stack gap-l page">
  <div class="row space-between wrap gap-s">
    <h1 class="m-0">{$t("nav.movies")}</h1>
    <SubTabs {tabs} />
  </div>

  {#key tab}
    <MediaList
      type="movies"
      base={{ view: tab }}
      defaultSort={defaultSorts[tab]}
      {sortOptions}
      emptyKey={tab === "watchlist" ? "watchlist.empty" : "library.empty"}
      emptyIcon={tab === "watchlist" ? "watchlist-empty-raccoon.png" : undefined}
      removable={tab === "watchlist"}
    />
  {/key}
</div>
