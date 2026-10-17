<script lang="ts">
  import { onMount } from "svelte";
  import { fetchContinueWatching, type ContinueWatchingItem, type SortOrder } from "../lib/api/continueWatching";
  import { apiErrorMessage } from "../lib/api/errors";
  import { createLoadGuard } from "../lib/utils/loadGuard";
  import { browseContext } from "../lib/stores/browseContext";
  import { libraryRefreshed } from "../lib/stores/backgroundRefresh";
  import ShowCard from "../lib/components/ShowCard.svelte";
  import StateMessage from "../lib/components/StateMessage.svelte";
  import SkeletonGrid from "../lib/components/SkeletonGrid.svelte";
  import { t } from "../lib/i18n";

  const emptyKeys = ["continueWatching.empty", "continueWatching.emptyAlt"];

  let items = $state<ContinueWatchingItem[] | null>(null);
  let error = $state("");
  let sort = $state<SortOrder>("new");

  const guard = createLoadGuard();

  async function load() {
    const token = guard.next();
    error = "";
    try {
      const result = await fetchContinueWatching(sort);
      if (!guard.isCurrent(token)) return;
      items = result.items;
    } catch (e) {
      if (!guard.isCurrent(token)) return;
      error = apiErrorMessage(e, "common.loadError", $t);
    }
  }

  onMount(load);

  // Silently reloads once the app-wide background refresh picked up new metadata (e.g. newly
  // aired episodes). load() keeps the current items until the new ones arrive, so no flash.
  let seenRefresh = $libraryRefreshed;
  $effect(() => {
    if ($libraryRefreshed === seenRefresh) return;
    seenRefresh = $libraryRefreshed;
    load();
  });

  $effect(() => {
    if (items) {
      // No filters/query params on this route -- always just "/".
      browseContext.set({ sourcePath: "/", items: items.map((item) => ({ type: "show", id: item.id })) });
    }
  });

  function setSort(next: SortOrder) {
    if (sort === next) return;
    sort = next;
    load();
  }
</script>

<!-- Rendered as the first tab inside ShowsPage, which provides the page container/heading. -->
<div class="row gap-s wrap">
  <button
    class="btn btn-sm {sort === 'new' ? 'btn-primary' : 'btn-secondary'}"
    onclick={() => setSort("new")}
  >
    {$t("continueWatching.sortNew")}
  </button>
  <button
    class="btn btn-sm {sort === 'waiting' ? 'btn-primary' : 'btn-secondary'}"
    onclick={() => setSort("waiting")}
  >
    {$t("continueWatching.sortWaiting")}
  </button>
</div>

{#if error}
  <StateMessage variant="error" text={error} />
{:else if items === null}
  <SkeletonGrid />
{:else if items.length === 0}
  <StateMessage variant="empty" text={$t(emptyKeys[Math.floor(Math.random() * emptyKeys.length)])} />
{:else}
  <div class="grid">
    {#each items as item (item.id)}
      <ShowCard {item} />
    {/each}
  </div>
{/if}
