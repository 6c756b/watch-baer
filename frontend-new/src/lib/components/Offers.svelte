<script lang="ts">
  import { createQuery } from "@tanstack/svelte-query";
  import { offersQuery } from "#lib/api/extras.ts";
  import { settingsQuery } from "#lib/api/queries.ts";
  import type { LibraryItem } from "#lib/api/types.ts";
  import { t } from "#lib/i18n/index.svelte.ts";
  import Dialog from "./Dialog.svelte";
  import ProviderLogo from "./ProviderLogo.svelte";

  const KINDS = ["flatrate", "free", "rent", "buy"] as const;

  let { item }: { item: LibraryItem } = $props();
  let open = $state(false);

  const offers = createQuery(() => offersQuery(item.type, item.id));
  const settings = createQuery(() => settingsQuery);
  const mine = $derived(settings.data?.streamingProviders ?? []);

  // Only what is included counts: many services also rent and sell, that is not "my subscription".
  const included = $derived([
    ...new Set(
      [...(offers.data?.flatrate ?? []), ...(offers.data?.free ?? [])].filter(({ id }) => mine.includes(id)).map(({ name }) => name),
    ),
  ]);
  const summary = $derived.by(() => {
    if (included.length) return t("offers.mine", { names: included.join(", ") });
    if (offers.data && mine.length) return t("offers.notMine");
    return t("offers.title");
  });
</script>

<!-- Always one line, so the answer from TMDB moves nothing. -->
<p>
  {#if offers.data === null || offers.isError}
    <span class="link muted">{t("offers.none")}</span>
  {:else}
    <button class="link" type="button" disabled={!offers.data} onclick={() => (open = true)}>{summary}</button>
  {/if}
</p>

<Dialog bind:open title={t("offers.title")} class="sheet">
  {#each KINDS as kind (kind)}
    {#if offers.data?.[kind].length}
      <div>
        <p class="label">{t(`offers.${kind}`)}</p>
        <ul class="row wrap">
          {#each offers.data[kind] as provider (provider.id)}
            <li class="row"><ProviderLogo {provider} /><span class={{ accent: mine.includes(provider.id) }}>{provider.name}</span></li>
          {/each}
        </ul>
      </div>
    {/if}
  {/each}
  <p class="muted foot">
    {#if offers.data?.link}<a class="link" href={offers.data.link} target="_blank" rel="noopener">{t("offers.source")}</a>{:else}{t(
        "offers.source",
      )}{/if}
  </p>
</Dialog>
