<script lang="ts">
  import { onMount } from "svelte";
  import { navigate } from "../lib/router";
  import { logout } from "../lib/api/auth";
  import { triggerFullSync, type SyncResult } from "../lib/api/sync";
  import { apiErrorMessage } from "../lib/api/errors";
  import { language, availableLanguages, effectiveTheme, streamingProviders } from "../lib/stores/settings";
  import { updateLanguage, updateStreamingProviders, fetchWatchProviderCatalog } from "../lib/api/settings";
  import type { WatchProvider } from "../lib/api/tmdbExtras";
  import { t } from "../lib/i18n";
  import ThemeSwitch from "../lib/components/ThemeSwitch.svelte";

  let syncing = $state(false);
  let syncResult = $state<SyncResult | null>(null);
  let syncError = $state("");

  let languageSaving = $state(false);
  let languageError = $state("");

  let providerCatalog = $state<WatchProvider[] | null>(null);
  let providerQuery = $state("");
  let providerError = $state("");

  onMount(async () => {
    try {
      providerCatalog = await fetchWatchProviderCatalog();
    } catch (e) {
      providerError = apiErrorMessage(e, "common.loadError", $t);
    }
  });

  // Selected services first, so they stay visible without scrolling through ~200 entries;
  // otherwise TMDB's popularity order for the region.
  const visibleProviders = $derived.by(() => {
    const query = providerQuery.trim().toLowerCase();
    const matching = (providerCatalog ?? []).filter((p) => p.name.toLowerCase().includes(query));
    return [
      ...matching.filter((p) => $streamingProviders.includes(p.id)),
      ...matching.filter((p) => !$streamingProviders.includes(p.id)),
    ];
  });

  /** Saved right away like the other settings, rolled back if the request fails. */
  async function toggleProvider(id: number) {
    const previous = $streamingProviders;
    const next = previous.includes(id) ? previous.filter((p) => p !== id) : [...previous, id];
    streamingProviders.set(next);
    providerError = "";
    try {
      await updateStreamingProviders(next);
    } catch (e) {
      streamingProviders.set(previous);
      providerError = apiErrorMessage(e, "settings.streamingError", $t);
    }
  }

  async function handleLogout() {
    try {
      await logout();
    } finally {
      // logout() always resets the local session even if the request itself failed, so
      // navigating here is safe either way -- this just avoids an unhandled rejection
      // console warning on a network failure.
      navigate("/login", true);
    }
  }

  async function handleLanguageChange(newLanguage: string) {
    const previous = $language;
    language.set(newLanguage);
    languageSaving = true;
    languageError = "";
    try {
      await updateLanguage(newLanguage);
      // Language is set, but translations for it may still be missing from the cache --
      // sync now runs decoupled in the background (no longer inline in the settings request,
      // see tasks/improvements.md item 4), visible via the sync section below.
      runSync();
    } catch (e) {
      language.set(previous);
      languageError = apiErrorMessage(e, "settings.languageError", $t);
    } finally {
      languageSaving = false;
    }
  }

  async function runSync() {
    syncing = true;
    syncError = "";
    syncResult = null;
    try {
      syncResult = await triggerFullSync();
    } catch (e) {
      syncError = apiErrorMessage(e, "settings.syncError", $t);
    } finally {
      syncing = false;
    }
  }
</script>

<div class="container stack gap-l page">
  <h1>{$t("nav.settings")}</h1>

  <div class="settings-grid">
    <section class="card stack gap-s">
      <h2>{$t("settings.language")}</h2>
      <p class="text-muted text-sm">
        {$t("settings.languageHint")}
      </p>
      <select
        class="input align-start"
        value={$language}
        disabled={languageSaving}
        onchange={(e) => handleLanguageChange(e.currentTarget.value)}
      >
        {#each $availableLanguages as option}
          <option value={option.code}>{option.label}</option>
        {/each}
      </select>
      {#if languageSaving}
        <p class="text-muted">{$t("settings.languageSaving")}</p>
      {/if}
      {#if languageError}
        <p class="text-danger">{languageError}</p>
      {/if}
    </section>

    <section class="card stack gap-s">
      <h2>{$t("settings.appearance")}</h2>
      <p class="text-muted text-sm">{$t("settings.appearanceHint")}</p>
      <div class="row gap-s">
        <ThemeSwitch />
        <span class="text-muted text-sm">
          {$effectiveTheme === "dark" ? $t("settings.themeDark") : $t("settings.themeLight")}
        </span>
      </div>
    </section>

    <section class="card stack gap-s">
      <h2>{$t("settings.streaming")}</h2>
      <p class="text-muted text-sm">{$t("settings.streamingHint")}</p>
      <input class="input" type="search" placeholder={$t("settings.streamingSearch")} bind:value={providerQuery} />
      {#if providerCatalog}
        <div class="stack gap-xs provider-list">
          {#each visibleProviders as provider (provider.id)}
            <label class="row gap-s">
              <input type="checkbox" checked={$streamingProviders.includes(provider.id)} onchange={() => toggleProvider(provider.id)} />
              {#if provider.logoUrl}<img class="provider-logo provider-logo-sm" src={provider.logoUrl} alt="" loading="lazy" />{/if}
              {provider.name}
            </label>
          {/each}
        </div>
      {/if}
      {#if providerError}
        <p class="text-danger">{providerError}</p>
      {/if}
    </section>

    <section class="card stack gap-s">
      <h2>{$t("settings.sync")}</h2>
      <p class="text-muted text-sm">{$t("settings.syncHint")}</p>
      <button class="btn btn-primary align-start" onclick={runSync} disabled={syncing}>
        {syncing ? $t("common.actionPending") : $t("settings.syncNow")}
      </button>
      {#if syncResult}
        <p class="text-muted">
          {$t("settings.syncResult", { shows: syncResult.shows, movies: syncResult.movies })}
        </p>
        {#if syncResult.skipped > 0}
          <p class="text-danger">
            {$t("settings.syncSkippedWarning", { n: syncResult.skipped })}
          </p>
        {/if}
      {/if}
      {#if syncError}
        <p class="text-danger">{syncError}</p>
      {/if}
    </section>

    <section class="card stack gap-s">
      <h2>{$t("settings.session")}</h2>
      <p class="text-muted text-sm">{$t("settings.sessionHint")}</p>
      <button class="btn btn-secondary align-start" onclick={handleLogout}>
        {$t("settings.logout")}
      </button>
    </section>
  </div>

  <p class="text-muted text-sm settings-version">[watch]Bär v{__APP_VERSION__}</p>
</div>

<style>
  .provider-list {
    max-height: 320px;
    overflow-y: auto;
  }

  .settings-version {
    text-align: center;
  }

  .settings-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: var(--space-l);
  }

  @media (max-width: 640px) {
    .settings-grid {
      grid-template-columns: 1fr;
    }
  }
</style>
