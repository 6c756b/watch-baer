<script lang="ts">
  import { untrack } from "svelte";
  import { prefersReducedMotion } from "svelte/motion";
  import { beforeNavigate } from "$app/navigation";
  import { page } from "$app/state";
  import { createQuery } from "@tanstack/svelte-query";
  import { personQuery } from "#lib/api/extras.ts";
  import { libraryQuery, queryClient, titleQuery } from "#lib/api/queries.ts";
  import { refreshTitle } from "#lib/api/sync.ts";
  import type { TitleResult } from "#lib/api/types.ts";
  import { t } from "#lib/i18n/index.svelte.ts";
  import { findItem, type Key, keyOf, parseKey, previewItem } from "#lib/library.ts";
  import { close, isWide, type Selection, show } from "#lib/selection.svelte.ts";
  import Detail from "./Detail.svelte";
  import Icon from "./Icon.svelte";
  import PageTitle from "./PageTitle.svelte";
  import Person from "./Person.svelte";
  import QueryState from "./QueryState.svelte";

  /** Skimming through the list must not ask TMDB about every title on the way. */
  const REFRESH_AFTER = 1500;

  /** `list` is what the arrow keys walk through, `section` the name of the page it belongs to. */
  let { selection, list, section }: { selection: Selection; list: Key[]; section: string } = $props();

  const parsed = $derived(parseKey(selection.key));
  const opened = $derived(parsed && parsed.type !== "person" ? { type: parsed.type, id: parsed.id } : null);

  const library = createQuery(() => libraryQuery);
  const title = createQuery(() => ({ ...titleQuery(opened?.type ?? "show", opened?.id ?? 0), enabled: !!opened }));
  // Looked up in the whole library: a ticked off show leaves the list, but its details stay.
  const own = $derived(findItem(library.data, selection.key));
  const item = $derived(own ?? preview());

  const person = createQuery(() => ({ ...personQuery(parsed?.id ?? 0), enabled: parsed?.type === "person" }));
  // The wide layout shows the first title by itself, only a picked one names the page.
  const name = $derived(page.url.searchParams.has("open") && (parsed?.type === "person" ? person.data?.name : item?.title));

  function preview() {
    if (!opened || !library.data) return undefined;
    if (title.data) return previewItem({ ...title.data, ...opened });
    // Until TMDB answers, the list it was opened from already knows the title and poster.
    const lists = queryClient.getQueriesData<TitleResult[]>({ queryKey: ["titles"] });
    const result = lists.flatMap(([, titles]) => titles ?? []).find((entry) => keyOf(entry) === selection.key);
    return result && previewItem(result);
  }

  const depth = $derived(page.state.depth ?? 0);
  const canGoBack = $derived(depth > (isWide.current ? 0 : 1));
  const position = $derived(list.findIndex((entry) => keyOf(entry) === selection.key));
  const previous = $derived(list[position - 1]);
  const following = $derived(position < 0 ? undefined : list[position + 1]);

  let closeButton = $state<HTMLButtonElement>();

  $effect(() => {
    if (selection.covers) closeButton?.focus({ preventScroll: true });
  });

  /** Where in the list the details were opened, or stepped to since. */
  let left: { key: string; position: number } | undefined;
  $effect(() => {
    if (selection.covers) {
      if (position >= 0) left = { key: selection.key, position };
    } else if (left) {
      const { key, position } = left;
      left = undefined;
      returnFocus(key, position);
    }
  });

  /** A title that has left the list meanwhile hands over to the one in its place. */
  function returnFocus(key: string, position: number) {
    const rows = document.querySelectorAll(".list > [data-key]");
    const row = document.querySelector(`.list > [data-key="${key}"]`) ?? rows[Math.min(position, rows.length - 1)];
    row?.querySelector<HTMLElement>(".open")?.focus({ preventScroll: true });
    row?.scrollIntoView({ block: "nearest" });
  }

  const isOwn = $derived(!!own);
  $effect(() => {
    if (!opened || !isOwn) return;
    const target = opened;
    const timer = setTimeout(() => refreshTitle(target), REFRESH_AFTER);
    return () => clearTimeout(timer);
  });

  // Going back returns to the same place, not only to the same title.
  const positions = new Map<string, number>();
  let returning = false;
  beforeNavigate(({ type }) => {
    returning = type === "popstate";
  });

  // Phones: the details slide in from the list, but not when stepping from title to title.
  let shown = false;
  $effect(() => {
    shown = !!parsed;
  });

  /** The cached content is rendered a few frames after the pane, until then it cannot scroll. */
  function scrollBack(pane: HTMLElement, position: number, frames = 20) {
    pane.scrollTop = position;
    if (frames && pane.scrollTop < Math.floor(position)) requestAnimationFrame(() => scrollBack(pane, position, frames - 1));
  }

  function keepPosition(key: string) {
    return (pane: HTMLElement) => {
      if (untrack(() => selection.covers && !prefersReducedMotion.current) && !shown && !returning) {
        pane.animate([{ opacity: 0, transform: "translateY(24px)" }, {}], { duration: 180, easing: "ease-out" });
      }
      if (returning) scrollBack(pane, positions.get(key) ?? 0);
      const save = () => positions.set(key, pane.scrollTop);
      pane.addEventListener("scroll", save, { passive: true });
      return () => pane.removeEventListener("scroll", save);
    };
  }

  function onkeydown(event: KeyboardEvent) {
    const target = event.target as HTMLElement;
    if (document.querySelector("dialog[open]") || target.matches("input, select, textarea")) return;
    if (event.key === "Escape" && selection.covers) return close();
    if (!isWide.current || target.closest(".detail")) return;
    const neighbor =
      event.key === "ArrowDown" ? (following ?? (position < 0 ? list[0] : undefined)) : event.key === "ArrowUp" ? previous : undefined;
    if (!neighbor) return;
    event.preventDefault();
    const key = keyOf(neighbor);
    document.querySelector(`.list > [data-key="${key}"]`)?.scrollIntoView({ block: "nearest" });
    show(key, false);
  }
</script>

<svelte:window {onkeydown} />
<PageTitle parts={[name, section]} />

{#if parsed}
  {#key selection.key}
    <aside class="detail" aria-label={t("detail.label")} {@attach keepPosition(selection.key)}>
      <div class="bar">
        {#if canGoBack}<button class="icon-btn" type="button" aria-label={t("common.back")} onclick={() => history.back()}>
            <Icon name="back" />
          </button>{/if}
        <span class="grow"></span>
        {#if !isWide.current}
          {#if previous}<button
              class="icon-btn"
              type="button"
              aria-label={t("detail.previousTitle")}
              onclick={() => show(keyOf(previous), false)}
            >
              <Icon name="up" />
            </button>{/if}
          {#if following}<button
              class="icon-btn"
              type="button"
              aria-label={t("detail.nextTitle")}
              onclick={() => show(keyOf(following), false)}
            >
              <Icon name="chevron" />
            </button>{/if}
          <button bind:this={closeButton} class="icon-btn" type="button" aria-label={t("common.close")} onclick={close}>
            <Icon name="close" />
          </button>
        {/if}
      </div>
      {#if parsed.type === "person"}
        <Person id={parsed.id} />
      {:else if item}
        <Detail {item} known={isOwn} {title} />
      {:else}
        <div class="body"><QueryState query={title}><p></p></QueryState></div>
      {/if}
    </aside>
  {/key}
{/if}
