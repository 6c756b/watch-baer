<script lang="ts">
  import type { WatchProviders } from "../api/tmdbExtras";
  import { t } from "../i18n";

  let { open, providers, onClose }: { open: boolean; providers: WatchProviders | null; onClose: () => void } = $props();

  function handleWindowKeydown(e: KeyboardEvent) {
    if (open && e.key === "Escape") {
      onClose();
    }
  }
</script>

<svelte:window onkeydown={handleWindowKeydown} />

{#if open && providers}
  <div class="dialog-backdrop">
    <button
      type="button"
      class="dialog-backdrop-close"
      onclick={onClose}
      aria-label={$t("common.close")}
    ></button>
    <div
      class="card stack gap-m dialog"
      role="dialog"
      aria-modal="true"
      aria-labelledby="watch-providers-modal-title"
      tabindex="-1"
    >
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
    </div>
  </div>
{/if}

<style>
  .dialog-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.5);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 100;
    padding: var(--space-l);
  }

  .dialog-backdrop-close {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    border: none;
    background: none;
    padding: 0;
    cursor: default;
  }

  .dialog {
    position: relative;
    max-width: 420px;
    width: 100%;
  }

  .dialog-actions {
    justify-content: flex-end;
  }

  .provider-logo {
    width: 86px;
    height: 86px;
    border-radius: var(--radius-s);
    object-fit: cover;
  }
</style>
