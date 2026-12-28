<script lang="ts">
  import { imageUrl } from "#lib/format.ts";

  type Pictures = { posterUrl: string | null; backdropUrl?: string | null };
  /** tile: a poster in a strip, hero: the large picture above the details. */
  let { item, kind }: { item: Pictures; kind: "poster" | "tile" | "still" | "hero" } = $props();

  const isPoster = $derived(kind === "poster" || kind === "tile");
</script>

{#if isPoster && item.posterUrl}
  {const [small, large] = $derived(kind === "tile" ? ["w185", "w342"] : ["w92", "w154"])}
  <img
    class="poster"
    src={imageUrl(item.posterUrl, small)}
    srcset="{imageUrl(item.posterUrl, small)} 1x, {imageUrl(item.posterUrl, large)} 2x"
    alt=""
    loading="lazy"
  />
{:else if !isPoster && item.backdropUrl}
  <img
    class="still"
    src={imageUrl(item.backdropUrl, "w780")}
    srcset="{imageUrl(item.backdropUrl, 'w300')} 300w, {imageUrl(item.backdropUrl, 'w780')} 780w, {imageUrl(
      item.backdropUrl,
      'w1280',
    )} 1280w"
    sizes={kind === "hero" ? "(min-width: 800px) and (min-height: 500px) 50vw, 100vw" : "144px"}
    alt=""
    loading={kind === "hero" ? "eager" : "lazy"}
  />
{:else}
  <div class={isPoster ? "poster" : "still"}></div>
{/if}
