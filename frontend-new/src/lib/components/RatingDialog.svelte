<script lang="ts">
  import { rate } from "#lib/api/title.ts";
  import type { LibraryItem } from "#lib/api/types.ts";
  import { t } from "#lib/i18n/index.svelte.ts";
  import Dialog from "./Dialog.svelte";

  const VALUES = Array.from({ length: 10 }, (_, index) => index + 1);

  let { item }: { item: LibraryItem } = $props();
  let open = $state(false);

  function choose(rating: number | null) {
    open = false;
    if (rating !== item.rating) rate(item, rating);
  }
</script>

<button class="link" type="button" onclick={() => (open = true)}>{t(item.rating ? "rating.change" : "rating.add")}</button>

<Dialog bind:open title={t("rating.title")} class="sheet">
  <div class="choices ratings">
    {#each VALUES as value (value)}
      <button type="button" aria-pressed={item.rating === value} aria-label={t("rating.give", { n: value })} onclick={() => choose(value)}>
        {value}
      </button>
    {/each}
  </div>
  {#if item.rating}
    <div class="row foot"><button class="btn grow" type="button" onclick={() => choose(null)}>{t("rating.remove")}</button></div>
  {/if}
</Dialog>
