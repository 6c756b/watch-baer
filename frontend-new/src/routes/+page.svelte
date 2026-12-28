<script lang="ts">
  import { createQuery } from "@tanstack/svelte-query";
  import { page } from "$app/state";
  import { libraryQuery } from "#lib/api/queries.ts";
  import DetailPane from "#lib/components/DetailPane.svelte";
  import QueryState from "#lib/components/QueryState.svelte";
  import WatchingRow from "#lib/components/WatchingRow.svelte";
  import { t } from "#lib/i18n/index.svelte.ts";
  import { keyOf } from "#lib/library.ts";
  import { createSelection, setView } from "#lib/selection.svelte.ts";

  const SORTS = ["new", "waiting"] as const;

  const library = createQuery(() => libraryQuery);
  const sort = $derived(page.url.searchParams.get("sort") === "waiting" ? "waiting" : "new");
  const items = $derived.by(() => {
    const watching = library.data?.filter((item) => item.state === "watching") ?? [];
    const aired = (item: (typeof watching)[number]) => item.progress?.nextEpisode?.firstAired ?? "";
    const seen = (item: (typeof watching)[number]) => item.lastWatchedAt ?? "";
    return watching.sort((a, b) => (sort === "new" ? aired(b).localeCompare(aired(a)) : seen(a).localeCompare(seen(b))));
  });
  const selection = createSelection(() => items);

  const setSort = (value: string) => setView(new URLSearchParams(value === "new" ? "" : { sort: value }));
</script>

<main class="page" inert={selection.covers}>
  <h1>{t("nav.watching")}</h1>
  <div class="toolbar">
    <div class="choices">
      {#each SORTS as value (value)}
        <button type="button" aria-pressed={sort === value} onclick={() => setSort(value)}>{t(`watching.${value}`)}</button>
      {/each}
    </div>
  </div>
  <QueryState query={library}>
    {#if items.length}
      <ul class="list">
        {#each items as item (item.id)}<WatchingRow {item} current={selection.key === keyOf(item)} />{/each}
      </ul>
    {:else}
      <p>{t("watching.empty")}</p>
    {/if}
  </QueryState>
</main>
<DetailPane {selection} list={items} section={t("nav.watching")} />
