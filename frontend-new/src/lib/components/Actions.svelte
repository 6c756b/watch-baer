<script lang="ts">
  import { setCanceled, setCollected, setListed, setStreaming } from "#lib/api/title.ts";
  import { unwatchMovie } from "#lib/api/watched.ts";
  import type { LibraryItem, TitleDetail } from "#lib/api/types.ts";
  import { t } from "#lib/i18n/index.svelte.ts";
  import { isUnwatched } from "#lib/progress.ts";
  import Icon from "./Icon.svelte";
  import NoteDialog from "./NoteDialog.svelte";

  let { item, detail, known }: { item: LibraryItem; detail: TitleDetail; known: boolean } = $props();

  // Owning or streaming only matters for what is left to watch, the backend drops both afterwards.
  const finished = $derived(item.state === "done");
  const listed = $derived(item.listedAt !== null);
  // A started show would leave the watchlist right away, a movie can be watched again.
  const canList = $derived(item.type === "movie" || isUnwatched(item));
</script>

<!-- The label says how things are now. Pressed or not would say the same a second time. -->
{#snippet toggle(name: "watchlist" | "collection" | "streaming", on: boolean, set: (on: boolean) => void)}
  <button class={["btn", { on }]} type="button" onclick={() => set(!on)}>
    <Icon name={on ? "check" : "plus"} />{t(`${name}.${on ? "on" : "off"}`)}
  </button>
{/snippet}

{#if canList || !finished}
  <div class="row wrap">
    {#if canList}{@render toggle("watchlist", listed, (on) => setListed(item, on))}{/if}
    {#if !finished}
      {#if item.type === "movie"}{@render toggle("collection", !!detail.inCollection, (on) => setCollected(item, detail, on))}{/if}
      {@render toggle("streaming", detail.streaming, (on) => setStreaming(item, detail, on))}
    {/if}
  </div>
{/if}
{#if known}
  <div>
    {#if detail.note}<p class="note">{detail.note}</p>{/if}
    <p class="row wrap links">
      <NoteDialog {item} note={detail.note ?? null} />
      {#if item.type === "show" && !isUnwatched(item)}
        <button class="link" type="button" onclick={() => setCanceled(item, !item.progress?.hidden)}>
          {t(item.progress?.hidden ? "show.resume" : "show.cancel")}
        </button>
      {:else if item.type === "movie" && !isUnwatched(item)}
        <button class="link" type="button" onclick={() => unwatchMovie(item)}>{t("detail.unwatchMovie")}</button>
      {/if}
    </p>
  </div>
{/if}
