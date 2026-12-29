<script lang="ts">
  import { createQuery } from "@tanstack/svelte-query";
  import { afterNavigate } from "$app/navigation";
  import { page } from "$app/state";
  import { libraryQuery } from "#lib/api/queries.ts";
  import DetailPane from "#lib/components/DetailPane.svelte";
  import FilterDialog from "#lib/components/FilterDialog.svelte";
  import Icon from "#lib/components/Icon.svelte";
  import LibraryRow from "#lib/components/LibraryRow.svelte";
  import QueryState from "#lib/components/QueryState.svelte";
  import { genreName } from "#lib/format.ts";
  import { locale, t } from "#lib/i18n/index.svelte.ts";
  import {
    defaultDirection,
    filterItems,
    type FilterName,
    type Filters,
    initialOf,
    isIn,
    keyOf,
    NO_FILTERS,
    readFilters,
    sortItems,
    STATES,
    TYPES,
    writeFilters,
  } from "#lib/library.ts";
  import { createSelection, setView } from "#lib/selection.svelte.ts";

  const library = createQuery(() => libraryQuery);
  const all = $derived(library.data ?? []);

  // Leads the url instead of following it, so typing is never overwritten by a late navigation.
  let filters = $state.raw(readFilters(page.url.searchParams));
  let choosing = $state(false);
  // The tab to return to when the search is cleared, null once another one was picked during it.
  let before = tabBefore();

  const items = $derived(sortItems(filterItems(all, filters), filters, locale.current));
  const byType = $derived(filterItems(all, filters, "type"));
  const byState = $derived(filterItems(all, filters, "state"));
  const genres = $derived([...new Set(all.flatMap((item) => item.genres))]);
  const selection = createSelection(() => items);

  const tags = $derived.by(() => {
    const { genre, from, to, rating, available, status, sort, dir } = filters;
    const turned = !!dir && dir !== defaultDirection(sort) && t(dir === "asc" ? "filter.asc" : "filter.desc");
    const sorted = [t(`sort.${sort}` as "sort.title"), turned].filter(Boolean).join(", ");
    const tags: [name: FilterName, label: string | false][] = [
      ["genre", !!genre && genre.split(",").map(genreName).join(", ")],
      ["status", !!status && t(status === "running" ? "filter.running" : "filter.ended")],
      ["from", !!from && t("filter.fromTag", { n: from })],
      ["to", !!to && t("filter.toTag", { n: to })],
      ["rating", !!rating && t("filter.ratingTag", { n: rating })],
      ["available", !!available && t(available === "yes" ? "filter.availableYes" : "filter.availableNo")],
      ["sort", (sort !== NO_FILTERS.sort || !!turned) && t("filter.sortTag", { name: sorted })],
    ];
    return tags.filter((tag): tag is [FilterName, string] => !!tag[1]);
  });

  afterNavigate(({ type }) => {
    if (type === "popstate" || type === "link") {
      filters = readFilters(page.url.searchParams);
      before = tabBefore();
    }
  });

  function set(change: Partial<Filters>) {
    filters = { ...filters, ...change };
    setView(writeFilters(filters));
  }

  function tabBefore() {
    return filters.q.trim() && filters.state === "all" ? NO_FILTERS.state : null;
  }

  /** What was watched long ago should be found too, so a search starts with the whole library. */
  function search(q: string) {
    if (q.trim() && !filters.q.trim()) {
      before = filters.state;
      set({ q, state: "all" });
    } else if (!q.trim() && before !== null) {
      set({ q, state: before });
      before = null;
    } else set({ q });
  }

  const pickType = (type: string) => set({ type });
  function pickState(state: string) {
    before = null;
    set({ state });
  }

  const remove = (name: FilterName) => set(name === "sort" ? { sort: NO_FILTERS.sort, dir: "" } : { [name]: "" });
  /** Everything the dialog can set. The search text and the tabs are visible on their own. */
  const reset = () => set({ ...NO_FILTERS, q: filters.q, type: filters.type, state: filters.state });
</script>

{#snippet tab(name: "type" | "state", value: string, label: string, count: number, pick: (value: string) => void)}
  <button type="button" aria-pressed={filters[name] === value} disabled={!count && filters[name] !== value} onclick={() => pick(value)}>
    {label} <span class="muted">{count}</span>
  </button>
{/snippet}

<main class="page" inert={selection.covers}>
  <h1>{t("nav.library")}</h1>
  <div class="toolbar">
    <div class="row">
      <label class="field grow">
        <Icon name="search" />
        <input
          type="search"
          value={filters.q}
          oninput={(event) => search(event.currentTarget.value)}
          placeholder={t("nav.search")}
          aria-label={t("library.search")}
        />
      </label>
      <button class={["btn", { active: tags.length }]} type="button" onclick={() => (choosing = true)}>
        <Icon name="filter" />{t("filter.title")}{tags.length ? ` ${tags.length}` : ""}
      </button>
      {#if tags.length}<button
          class="icon-btn"
          type="button"
          aria-label={t("filter.resetAll")}
          title={t("filter.resetAll")}
          onclick={reset}
        >
          <Icon name="close" />
        </button>{/if}
    </div>
    <div class="choices">
      {@render tab("type", "", t("type.all"), byType.length, pickType)}
      {#each TYPES as type (type)}{@render tab(
          "type",
          type,
          t(`type.${type}s`),
          byType.filter((item) => item.type === type).length,
          pickType,
        )}{/each}
    </div>
    <div class="choices">
      {#each STATES as state (state)}{@render tab(
          "state",
          state,
          t(`state.${state}`),
          byState.filter((item) => isIn(item, state)).length,
          pickState,
        )}{/each}
      {@render tab("state", "all", t("state.all"), byState.length, pickState)}
    </div>
  </div>
  <div class="row wrap">
    {#each tags as [name, label] (name)}
      <button class="link" type="button" aria-label={t("filter.remove", { name: label })} onclick={() => remove(name)}>{label} ×</button>
    {/each}
  </div>
  {#if library.data}<p class="unseen" role="status">{t("library.count", { n: items.length })}</p>{/if}
  <QueryState query={library}>
    {#if items.length}
      <ul class="list dense">
        {#each items as item, index (keyOf(item))}
          {const letter = $derived(filters.sort === "title" ? initialOf(item.title) : "")}
          {#if letter && (index === 0 || letter !== initialOf(items[index - 1].title))}<li class="letter">{letter}</li>{/if}
          <LibraryRow {item} current={selection.key === keyOf(item)} />
        {/each}
      </ul>
    {:else}
      <p>
        {t("library.empty")}
        <button class="link" type="button" onclick={() => ((before = null), set({ ...NO_FILTERS, state: "all" }))}>
          {t("library.showAll")}
        </button>
      </p>
    {/if}
  </QueryState>
</main>
<FilterDialog bind:open={choosing} {filters} {genres} count={items.length} {set} {reset} />
<DetailPane {selection} list={items} section={t("nav.library")} />
