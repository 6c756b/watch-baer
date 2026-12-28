<script lang="ts">
  /** Tells tabs and history entries apart, from the most to the least specific. */
  let { parts }: { parts: (string | false | undefined)[] } = $props();

  const title = $derived([...parts, "[watch]Bär"].filter(Boolean).join(" | "));
</script>

<svelte:head><title>{title}</title></svelte:head>
