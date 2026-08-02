<script lang="ts">
  import type { WatchProviders } from "../api/tmdbExtras";
  import Modal from "./Modal.svelte";
  import { t } from "../i18n";

  let { open, providers, onClose }: { open: boolean; providers: WatchProviders | null; onClose: () => void } = $props();
</script>

<Modal open={open && !!providers} {onClose} labelledBy="watch-providers-modal-title" closeLabel={$t("common.close")}>
  {#if providers}
    <h2 id="watch-providers-modal-title" class="m-0 card-subtitle">{$t("detail.watchProvidersHeading")}</h2>
    {#if providers.flatrate.length}
      <div class="stack gap-xs">
        <span class="text-muted text-sm">{$t("detail.watchProvidersFlatrate")}</span>
        <div class="row gap-s wrap">
          {#each providers.flatrate as p (p.id)}
            {#if p.logoUrl}<img class="provider-logo" src={p.logoUrl} alt={p.name} title={p.name} />{/if}
          {/each}
        </div>
      </div>
    {/if}
    {#if providers.rent.length}
      <div class="stack gap-xs">
        <span class="text-muted text-sm">{$t("detail.watchProvidersRent")}</span>
        <div class="row gap-s wrap">
          {#each providers.rent as p (p.id)}
            {#if p.logoUrl}<img class="provider-logo" src={p.logoUrl} alt={p.name} title={p.name} />{/if}
          {/each}
        </div>
      </div>
    {/if}
    {#if providers.buy.length}
      <div class="stack gap-xs">
        <span class="text-muted text-sm">{$t("detail.watchProvidersBuy")}</span>
        <div class="row gap-s wrap">
          {#each providers.buy as p (p.id)}
            {#if p.logoUrl}<img class="provider-logo" src={p.logoUrl} alt={p.name} title={p.name} />{/if}
          {/each}
        </div>
      </div>
    {/if}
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

  .provider-logo {
    width: 48px;
    height: 48px;
    border-radius: var(--radius-s);
    object-fit: cover;
  }
</style>
