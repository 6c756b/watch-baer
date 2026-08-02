<script lang="ts">
  import { onMount } from "svelte";
  import { fetchContinueWatching, markEpisodeWatched, type ContinueWatchingItem, type SortOrder } from "../lib/api/continueWatching";
  import { triggerFullSync } from "../lib/api/sync";
  import { apiErrorMessage } from "../lib/api/errors";
  import { createLoadGuard } from "../lib/utils/loadGuard";
  import { browseContext } from "../lib/stores/browseContext";
  import ShowCard from "../lib/components/ShowCard.svelte";
  import StateMessage from "../lib/components/StateMessage.svelte";
  import SkeletonGrid from "../lib/components/SkeletonGrid.svelte";
  import ConfirmDialog from "../lib/components/ConfirmDialog.svelte";
  import { t } from "../lib/i18n";
  import { toasts } from "../lib/stores/toast";

  const emptyKeys = ["continueWatching.empty", "continueWatching.emptyAlt"];

  let items = $state<ContinueWatchingItem[] | null>(null);
  let error = $state("");
  let sort = $state<SortOrder>("new");
  let backgroundSyncing = $state(false);

  const guard = createLoadGuard();

  async function load() {
    const token = guard.next();
    error = "";
    try {
      const result = await fetchContinueWatching(sort);
      if (!guard.isCurrent(token)) return;
      items = result.items;
      if (result.stale) {
        syncInBackground();
      }
    } catch (e) {
      if (!guard.isCurrent(token)) return;
      error = apiErrorMessage(e, "common.loadError", $t);
    }
  }

  /** Runs after a stale response in the background, without blocking the page --
   *  see tasks/improvements.md item 4a. Silently reload on success, so fresh
   *  data appears without another click. */
  async function syncInBackground() {
    if (backgroundSyncing) return;
    backgroundSyncing = true;
    const toastId = toasts.push($t("continueWatching.backgroundSync"), "info", 0);
    try {
      await triggerFullSync();
      await load();
    } catch {
      // Sync is already running (lock) or failed -- existing (slightly
      // stale) data simply stays as is, the next page visit tries again.
    } finally {
      backgroundSyncing = false;
      toasts.dismiss(toastId);
    }
  }

  onMount(load);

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

  let pendingMarkWatched = $state<ContinueWatchingItem | null>(null);
  let markingId = $state<number | null>(null);

  function episodeLabel(item: ContinueWatchingItem): string {
    return `S${String(item.nextEpisode.season).padStart(2, "0")}E${String(item.nextEpisode.number).padStart(2, "0")}`;
  }

  function requestMarkWatched(item: ContinueWatchingItem) {
    pendingMarkWatched = item;
  }

  async function confirmMarkWatched() {
    if (!pendingMarkWatched) return;
    const item = pendingMarkWatched;
    pendingMarkWatched = null;
    markingId = item.id;
    try {
      const { item: updated } = await markEpisodeWatched(item.id, item.nextEpisode.season, item.nextEpisode.number);
      if (!items) return;
      items = updated
        ? items.map((i) => (i.id === item.id ? updated : i))
        : items.filter((i) => i.id !== item.id);
      toasts.push($t("continueWatching.markWatchedSuccess"), "success");
    } catch (e) {
      toasts.push(apiErrorMessage(e, "common.actionError", $t), "error");
    } finally {
      markingId = null;
    }
  }
</script>

<div class="container stack gap-l page">
  <div class="row space-between wrap gap-s">
    <div class="row gap-s">
      <h1 class="m-0">{$t("nav.continueWatching")}</h1>
    </div>
    <div class="row gap-s">
      <button
        class="btn {sort === 'new' ? 'btn-primary' : 'btn-secondary'}"
        onclick={() => setSort("new")}
      >
        {$t("continueWatching.sortNew")}
      </button>
      <button
        class="btn {sort === 'waiting' ? 'btn-primary' : 'btn-secondary'}"
        onclick={() => setSort("waiting")}
      >
        {$t("continueWatching.sortWaiting")}
      </button>
    </div>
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
        <ShowCard {item} marking={markingId === item.id} onMarkWatched={requestMarkWatched} />
      {/each}
    </div>
  {/if}
</div>

<ConfirmDialog
  open={pendingMarkWatched !== null}
  title={$t("continueWatching.markWatchedConfirmTitle")}
  message={pendingMarkWatched
    ? $t("continueWatching.markWatchedConfirmBody", { show: pendingMarkWatched.title, episode: episodeLabel(pendingMarkWatched) })
    : ""}
  confirmLabel={$t("common.confirm")}
  cancelLabel={$t("common.cancel")}
  onConfirm={confirmMarkWatched}
  onCancel={() => (pendingMarkWatched = null)}
/>
