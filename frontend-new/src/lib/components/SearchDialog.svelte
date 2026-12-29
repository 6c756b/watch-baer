<script lang="ts">
  import { createQuery } from "@tanstack/svelte-query";
  import { goto } from "$app/navigation";
  import { resolve } from "$app/paths";
  import { page } from "$app/state";
  import { searchQuery } from "#lib/api/extras.ts";
  import { libraryQuery } from "#lib/api/queries.ts";
  import type { LibraryItem } from "#lib/api/types.ts";
  import { errorText, locale, t } from "#lib/i18n/index.svelte.ts";
  import { filterItems, type Key, keyOf, NO_FILTERS, sortItems } from "#lib/library.ts";
  import { show } from "#lib/selection.svelte.ts";
  import Dialog from "./Dialog.svelte";
  import Icon from "./Icon.svelte";
  import ResultRow from "./ResultRow.svelte";

  const MAX_OWN = 6;
  /** Own titles are found with every key, TMDB is asked when the typing pauses. */
  const PAUSE = 300;

  let { open = $bindable() }: { open: boolean } = $props();
  let query = $state("");
  let asked = $state("");

  const library = createQuery(() => libraryQuery);
  const tmdb = createQuery(() => ({ ...searchQuery(asked), enabled: asked.length > 1 }));

  const own = $derived(
    query.trim()
      ? sortItems(filterItems(library.data ?? [], { ...NO_FILTERS, state: "all", q: query }), NO_FILTERS, locale.current).slice(0, MAX_OWN)
      : [],
  );
  const ownKeys = $derived(new Set(own.map(keyOf)));
  const waiting = $derived(query.trim().length > 1 && (query.trim() !== asked || tmdb.isFetching));
  // While the next answer is on its way, the last one would not match the text any more.
  const others = $derived(waiting ? [] : (tmdb.data ?? []).filter((result) => !ownKeys.has(keyOf(result))));

  const message = $derived.by(() => {
    if (query.trim().length < 2) return "";
    if (waiting) return t("search.waiting");
    if (!others.length && tmdb.isError) return errorText(tmdb.error);
    return others.length + own.length ? t("search.count", { n: others.length + own.length }) : t("search.none");
  });

  $effect(() => {
    if (open) query = "";
  });

  $effect(() => {
    const text = query.trim();
    const timer = setTimeout(() => (asked = text), PAUSE);
    return () => clearTimeout(timer);
  });

  function choose(title: Key) {
    open = false;
    const key = keyOf(title);
    if (page.route.id === "/settings") goto(`${resolve("/library")}?open=${key}`);
    else show(key, true);
  }

  function submit(event: SubmitEvent) {
    event.preventDefault();
    const first = own[0] ?? others[0];
    if (first) choose(first);
  }

  const asResult = (item: LibraryItem) => ({ ...item, overview: null });
</script>

<Dialog bind:open title={t("nav.search")} class="search">
  {#snippet bar()}
    <form class="grow" onsubmit={submit}>
      <label class="field">
        <Icon name="search" />
        <!-- svelte-ignore a11y_autofocus -->
        <input
          type="search"
          bind:value={query}
          placeholder={t("search.placeholder")}
          aria-label={t("search.placeholder")}
          autocomplete="off"
          autofocus
        />
      </label>
    </form>
  {/snippet}
  <p class="unseen" role="status">{message}</p>
  {#if own.length}
    <section>
      <p class="label">{t("search.own")}</p>
      <ul class="list">
        {#each own as item (keyOf(item))}<ResultRow result={asResult(item)} onopen={() => choose(item)} />{/each}
      </ul>
    </section>
  {/if}
  {#if query.trim().length > 1}
    <section>
      <p class="label">{t("search.tmdb")}</p>
      {#if others.length}
        <ul class="list">
          {#each others as result (keyOf(result))}<ResultRow {result} onopen={() => choose(result)} />{/each}
        </ul>
      {:else}
        <p class="muted" aria-hidden="true">{message}</p>
      {/if}
    </section>
  {/if}
</Dialog>
