<script lang="ts">
  import { createQuery } from "@tanstack/svelte-query";
  import { page } from "$app/state";
  import { listQuery, LISTS } from "#lib/api/extras.ts";
  import DetailPane from "#lib/components/DetailPane.svelte";
  import QueryState from "#lib/components/QueryState.svelte";
  import ResultRow from "#lib/components/ResultRow.svelte";
  import { t } from "#lib/i18n/index.svelte.ts";
  import { keyOf } from "#lib/library.ts";
  import { createSelection, setView } from "#lib/selection.svelte.ts";

  const name = $derived(LISTS.find((list) => list === page.url.searchParams.get("list")) ?? LISTS[0]);
  const titles = createQuery(() => listQuery(name));
  const items = $derived(titles.data ?? []);
  const selection = createSelection(() => items);

  const setList = (list: string) => setView(new URLSearchParams(list === LISTS[0] ? "" : { list }), true);
</script>

<main class="page" inert={selection.covers}>
  <h1>{t("nav.discover")}</h1>
  <div class="toolbar">
    <div class="choices">
      {#each LISTS as list (list)}
        <button type="button" aria-pressed={name === list} onclick={() => setList(list)}>{t(`discover.${list}`)}</button>
      {/each}
    </div>
  </div>
  <QueryState query={titles}>
    {#if items.length}
      <ul class="list dense">
        {#each items as result (keyOf(result))}<ResultRow {result} current={selection.key === keyOf(result)} />{/each}
      </ul>
    {:else}
      <p>{t("discover.empty")}</p>
    {/if}
  </QueryState>
</main>
<DetailPane {selection} list={items} section={t("nav.discover")} />
