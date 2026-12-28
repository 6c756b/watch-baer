<script lang="ts" module>
  export type QueryLike = { data: unknown; isError: boolean; error: unknown; refetch: () => unknown };
</script>

<script lang="ts">
  // Cached data always wins: loading and error only show up when there is nothing to display yet.
  import type { Snippet } from "svelte";
  import { errorText, t } from "#lib/i18n/index.svelte.ts";

  let { query, children }: { query: QueryLike; children: Snippet } = $props();
</script>

{#if query.data !== undefined}
  {@render children()}
{:else if query.isError}
  <p role="alert">{errorText(query.error)}</p>
  <button class="btn" type="button" onclick={() => query.refetch()}>{t("common.retry")}</button>
{:else}
  <p class="muted">{t("common.loading")}</p>
{/if}
