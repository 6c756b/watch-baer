<script lang="ts">
  import CardSkeleton from "./CardSkeleton.svelte";

  let { count = 8 }: { count?: number } = $props();
</script>

<div class="grid">
  {#each Array(count) as _}
    <CardSkeleton />
  {/each}
</div>
