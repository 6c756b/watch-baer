<script lang="ts">
  import { setCollected, setListed, setStreaming } from "#lib/api/title.ts";
  import { unwatchMovie } from "#lib/api/watched.ts";
  import type { LibraryItem, TitleDetail } from "#lib/api/types.ts";
  import { t } from "#lib/i18n/index.svelte.ts";
  import { isUnwatched } from "#lib/progress.ts";
  import Chip from "./Chip.svelte";
  import NoteDialog from "./NoteDialog.svelte";

  let { item, detail, known }: { item: LibraryItem; detail: TitleDetail; known: boolean } = $props();

  // Owning or streaming only matters for what is left to watch, the backend drops both afterwards.
  const finished = $derived(item.state === "done");
  const listed = $derived(item.listedAt !== null);
  // A started show would leave the watchlist right away, a movie can be watched again.
  const canList = $derived(item.type === "movie" || isUnwatched(item));
  const watchedMovie = $derived(item.type === "movie" && !isUnwatched(item));
</script>

{#if canList || !finished}
  <div class="row wrap chips">
    {#if canList}<Chip label={t("watchlist.label")} on={listed} set={(on) => setListed(item, on)} />{/if}
    {#if !finished}
      {#if item.type === "movie"}<Chip
          label={t("collection.label")}
          on={!!detail.inCollection}
          set={(on) => setCollected(item, detail, on)}
        />{/if}
      <Chip label={t("streaming.label")} on={detail.streaming} set={(on) => setStreaming(item, detail, on)} />
    {/if}
  </div>
{/if}
{#if known}
  {#if detail.note}<NoteDialog {item} note={detail.note} />{/if}
  {#if !detail.note || watchedMovie}
    <p class="row wrap links">
      {#if !detail.note}<NoteDialog {item} note={null} />{/if}
      {#if watchedMovie}
        <button class="link" type="button" onclick={() => unwatchMovie(item)}>{t("detail.unwatchMovie")}</button>
      {/if}
    </p>
  {/if}
{/if}
