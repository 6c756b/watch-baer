<script lang="ts">
  import type { WatchProviders } from "../api/tmdbExtras";
  import Modal from "./Modal.svelte";
  import { t } from "../i18n";

  let { open, providers, onClose }: { open: boolean; providers: WatchProviders | null; onClose: () => void } = $props();

  const sections: { key: "flatrate" | "free" | "rent" | "buy"; label: string }[] = [
    { key: "flatrate", label: "detail.watchProvidersFlatrate" },
    { key: "free", label: "detail.watchProvidersFree" },
    { key: "rent", label: "detail.watchProvidersRent" },
    { key: "buy", label: "detail.watchProvidersBuy" },
  ];
</script>

<Modal open={open && !!providers} {onClose} labelledBy="watch-providers-modal-title" closeLabel={$t("common.close")}>
  {#if providers}
    <h2 id="watch-providers-modal-title" class="m-0 card-subtitle">{$t("detail.watchProvidersHeading")}</h2>
    {#each sections as section (section.key)}
      {#if providers[section.key].length}
        <div class="stack gap-xs">
          <span class="text-muted text-sm">{$t(section.label)}</span>
          <div class="row gap-s wrap">
            {#each providers[section.key] as p (p.id)}
              {#if p.logoUrl}<img class="provider-logo" src={p.logoUrl} alt={p.name} title={p.name} />{/if}
            {/each}
          </div>
        </div>
      {/if}
    {/each}
    <p class="text-muted text-sm m-0">
      {#if providers.link}<a href={providers.link} target="_blank" rel="noopener">{$t("detail.watchProvidersAttribution")}</a>{:else}{$t("detail.watchProvidersAttribution")}{/if}
    </p>
    <div class="row gap-s dialog-actions">
      <button type="button" class="btn btn-secondary" onclick={onClose}>{$t("common.close")}</button>
    </div>
  {/if}
</Modal>

<style>
  .dialog-actions {
    justify-content: flex-end;
  }
</style>
