<script lang="ts">
  import { PersistQueryClientProvider } from "@tanstack/svelte-query-persist-client";
  import { persistOptions, queryClient } from "#lib/api/queries.ts";
  import Shell from "#lib/components/Shell.svelte";
  import "../app.css";

  let { children } = $props();
</script>

<!-- What was stored may be a moment behind, for example after a quick reload. -->
<PersistQueryClientProvider client={queryClient} {persistOptions} onSuccess={() => queryClient.invalidateQueries()}>
  <Shell>{@render children()}</Shell>
</PersistQueryClientProvider>
