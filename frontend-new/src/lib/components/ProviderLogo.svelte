<script lang="ts">
  import type { Provider } from "#lib/api/types.ts";

  let { provider }: { provider: Provider } = $props();
</script>

{#if provider.logoUrl}<img class="provider" src={provider.logoUrl} alt="" loading="lazy" />{/if}
