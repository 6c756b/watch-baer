<script lang="ts">
  import { createQuery } from "@tanstack/svelte-query";
  import { providersQuery } from "#lib/api/extras.ts";
  import { t } from "#lib/i18n/index.svelte.ts";
  import Icon from "./Icon.svelte";
  import ProviderLogo from "./ProviderLogo.svelte";
  import QueryState from "./QueryState.svelte";

  /** TMDB sorts by popularity, everything further down is found with the search. */
  const MAX_SHOWN = 24;

  let { picked, set }: { picked: number[]; set: (ids: number[]) => void } = $props();
  let query = $state("");

  const providers = createQuery(() => providersQuery);
  // The order from when the page was opened: a service must not jump away when it is picked.
  // svelte-ignore state_referenced_locally
  const first = new Set(picked);
  const shown = $derived.by(() => {
    const all = providers.data ?? [];
    const text = query.trim().toLocaleLowerCase();
    if (text) return all.filter(({ name }) => name.toLocaleLowerCase().includes(text)).slice(0, MAX_SHOWN);
    const own = all.filter(({ id }) => first.has(id));
    const added = all.filter(({ id }) => picked.includes(id) && !first.has(id));
    const popular = all.filter(({ id }) => !first.has(id)).slice(0, MAX_SHOWN);
    return [...own, ...popular, ...added.filter((provider) => !popular.includes(provider))];
  });

  const toggle = (id: number) => set(picked.includes(id) ? picked.filter((entry) => entry !== id) : [...picked, id]);
</script>

<label class="field">
  <Icon name="search" />
  <input type="search" bind:value={query} placeholder={t("settings.providerSearch")} aria-label={t("settings.providerSearch")} />
</label>
<QueryState query={providers}>
  <div class="choices">
    {#each shown as provider (provider.id)}
      <button type="button" aria-pressed={picked.includes(provider.id)} onclick={() => toggle(provider.id)}>
        <ProviderLogo {provider} />{provider.name}
      </button>
    {/each}
  </div>
</QueryState>
