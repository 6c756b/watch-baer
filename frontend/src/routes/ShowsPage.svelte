<script module lang="ts">
  export type ShowsTab = "continue" | "watchlist" | "waiting" | "done" | "all";
</script>

<script lang="ts">
  import ContinueWatching from "./ContinueWatching.svelte";
  import SubTabs from "../lib/components/SubTabs.svelte";
  import MediaList from "../lib/components/MediaList.svelte";
  import type { LibraryFilters } from "../lib/api/library";
  import { t } from "../lib/i18n";

  let { tab }: { tab: ShowsTab } = $props();

  const tabs = [
    { href: "/", key: "nav.continueWatching" },
    { href: "/shows/watchlist", key: "nav.watchlist" },
    { href: "/shows/waiting", key: "library.progress.waiting" },
    { href: "/shows/done", key: "library.progress.done" },
    { href: "/shows/all", key: "filter.all" },
  ];

  // Watchlist = not started yet (the first watched episode takes a show off it), the
  // progress tabs are started shows, "All" also holds canceled and dismissed ones.
  const lists: Record<Exclude<ShowsTab, "continue">, { base: Pick<LibraryFilters, "view" | "progress">; defaultSort: string }> = {
    watchlist: { base: { view: "watchlist" }, defaultSort: "listed" },
    waiting: { base: { progress: "waiting" }, defaultSort: "added" },
    done: { base: { progress: "done" }, defaultSort: "added" },
    all: { base: { view: "all" }, defaultSort: "title" },
  };

  const sortOptions = $derived([
    ...(tab === "watchlist" ? [{ value: "listed", label: $t("watchlist.sort.added") }] : []),
    { value: "title", label: $t("library.sort.title") },
    { value: "year", label: $t("library.sort.year") },
    { value: "rating", label: $t("library.sort.rating") },
    ...(tab === "watchlist" ? [] : [{ value: "added", label: $t("library.sort.added") }]),
  ]);
</script>

<div class="container stack gap-l page">
  <div class="row space-between wrap gap-s">
    <h1 class="m-0">{$t("nav.shows")}</h1>
    <SubTabs {tabs} />
  </div>

  {#if tab === "continue"}
    <ContinueWatching />
  {:else}
    <!-- Keyed: each tab starts with its own filters and URL instead of inheriting the last one's. -->
    {#key tab}
      <MediaList
        type="shows"
        base={lists[tab].base}
        defaultSort={lists[tab].defaultSort}
        {sortOptions}
        emptyKey={tab === "watchlist" ? "watchlist.empty" : "library.empty"}
        emptyIcon={tab === "watchlist" ? "watchlist-empty-raccoon.png" : undefined}
        removable={tab === "watchlist"}
        showStatusToggle={tab === "watchlist" || tab === "all"}
      />
    {/key}
  {/if}
</div>
