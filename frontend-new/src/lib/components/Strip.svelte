<script lang="ts" module>
  export type Tile = { key: string; name: string; note: string; image: string | null };

  // Coming back from a person has to find the list as long as it was left.
  const expanded = new SvelteSet<string>();
</script>

<script lang="ts">
  import { SvelteSet } from "svelte/reactivity";
  import { t } from "#lib/i18n/index.svelte.ts";
  import OpenLink from "./OpenLink.svelte";
  import Picture from "./Picture.svelte";

  /** `tiles` is undefined while loading: the space is kept free, so nothing below moves. `id` tells
   *  this list apart from those of other titles. */
  let { id, title, tiles }: { id: string; title: string; tiles: Tile[] | undefined } = $props();

  const ROWS = 2;
  /** Column width and gap as in app.css. */
  const COLUMN = 96;
  const GAP = 12;

  let width = $state(0);
  const fitting = $derived(ROWS * Math.max(1, Math.floor((width + GAP) / (COLUMN + GAP))));
  const open = $derived(expanded.has(id));
</script>

{#if !tiles || tiles.length}
  <section aria-busy={!tiles}>
    <h3>{title}</h3>
    <ul class="strip" bind:clientWidth={width}>
      {#if tiles}
        {#each open ? tiles : tiles.slice(0, fitting) as tile (tile.key)}
          <li>
            <OpenLink key={tile.key} inside class="tile">
              <Picture item={{ posterUrl: tile.image }} kind="tile" />
              <p class="clip">{tile.name}</p>
              <p class="muted clip">{tile.note}</p>
            </OpenLink>
          </li>
        {/each}
      {:else}
        {#each { length: fitting }, index (index)}
          <li>
            <Picture item={{ posterUrl: null }} kind="tile" />
            <p>&nbsp;</p>
            <p class="muted">&nbsp;</p>
          </li>
        {/each}
      {/if}
    </ul>
    {#if tiles && tiles.length > fitting}
      <button class="link" type="button" aria-expanded={open} onclick={() => (open ? expanded.delete(id) : expanded.add(id))}>
        {open ? t("strip.less") : t("strip.all", { n: tiles.length })}
      </button>
    {/if}
  </section>
{/if}
