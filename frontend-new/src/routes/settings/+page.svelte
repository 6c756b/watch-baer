<script lang="ts">
  import { createQuery } from "@tanstack/svelte-query";
  import { asset } from "$app/paths";
  import { logout, saveSettings, settingsQuery } from "#lib/api/queries.ts";
  import { syncNow } from "#lib/api/sync.ts";
  import type { SyncResult } from "#lib/api/types.ts";
  import PageTitle from "#lib/components/PageTitle.svelte";
  import ProviderPicker from "#lib/components/ProviderPicker.svelte";
  import QueryState from "#lib/components/QueryState.svelte";
  import { errorText, t } from "#lib/i18n/index.svelte.ts";

  const settings = createQuery(() => settingsQuery);
  const themes = [
    { value: null, label: "settings.themeSystem" },
    { value: "light", label: "settings.themeLight" },
    { value: "dark", label: "settings.themeDark" },
  ] as const;

  type Section = "appearance" | "language" | "providers" | "sync" | "logout";
  /** What came of the last action, shown next to what started it. */
  let error = $state<{ section: Section; text: string } | null>(null);
  let saving = $state<Section | null>(null);

  const syncing = $derived(saving === "sync");
  let synced = $state<SyncResult | null>(null);

  async function sync() {
    synced = null;
    await run("sync", async () => {
      synced = await syncNow();
    });
  }

  async function run(section: Section, action: () => Promise<void>) {
    saving = section;
    error = null;
    try {
      await action();
    } catch (reason) {
      error = { section, text: errorText(reason) };
    } finally {
      saving = null;
    }
  }
</script>

<!-- In the line of the heading, so nothing below moves when it appears. -->
{#snippet heading(section: Exclude<Section, "logout">)}
  <div class="row wrap">
    <h2>{t(`settings.${section}`)}</h2>
    {@render outcome(section)}
  </div>
{/snippet}

{#snippet outcome(section: Section)}
  <p role="status">
    {#if error?.section === section}{error.text}{:else if saving === section && section !== "sync"}
      <span class="muted">{t("settings.saving")}</span>
    {/if}
  </p>
{/snippet}

<PageTitle parts={[t("nav.settings")]} />

<main class="page stack">
  <h1>{t("nav.settings")}</h1>
  <QueryState query={settings}>
    {#if settings.data}
      <section>
        {@render heading("appearance")}
        <div class="choices">
          {#each themes as { value, label } (label)}
            <button
              type="button"
              aria-pressed={settings.data.theme === value}
              onclick={() => run("appearance", () => saveSettings({ theme: value }))}
            >
              {t(label)}
            </button>
          {/each}
        </div>
      </section>
      <section>
        {@render heading("language")}
        <label class="field">
          <select
            value={settings.data.language}
            disabled={saving === "language"}
            aria-label={t("settings.language")}
            onchange={(event) => run("language", () => saveSettings({ language: event.currentTarget.value }))}
          >
            {#each settings.data.availableLanguages as { code, label } (code)}<option value={code}>{label}</option>{/each}
          </select>
        </label>
        <p class="muted">{t("settings.languageHint")}</p>
      </section>
      <section class="stack">
        <div>
          {@render heading("providers")}
          <p class="muted">{t("settings.providersHint")}</p>
        </div>
        <ProviderPicker
          picked={settings.data.streamingProviders}
          set={(streamingProviders) => run("providers", () => saveSettings({ streamingProviders }))}
        />
      </section>
      <section class="stack">
        <div>
          {@render heading("sync")}
          <p class="muted">{t("settings.syncHint")}</p>
        </div>
        <div class="row wrap">
          <button class="btn" type="button" disabled={syncing} onclick={sync}>
            {t(syncing ? "settings.syncing" : "settings.syncNow")}
          </button>
          {#if synced}<span class="muted">
              {t("settings.synced", { shows: synced.shows, movies: synced.movies })}{synced.skipped
                ? ` ${t("settings.skipped", { n: synced.skipped })}`
                : ""}
            </span>{/if}
        </div>
      </section>
    {/if}
  </QueryState>
  <div class="row wrap">
    <button class="btn" type="button" onclick={() => run("logout", logout)}>{t("settings.logout")}</button>
    {@render outcome("logout")}
  </div>
  <!-- TMDB asks for its logo and exactly this sentence. -->
  <footer class="stack">
    <a class="link" href="https://www.themoviedb.org/" target="_blank" rel="noopener">
      <img src={asset("tmdb.svg")} alt="TMDB" width="137" height="18" />
    </a>
    <p class="muted" lang="en">This product uses the TMDB API but is not endorsed or certified by TMDB.</p>
    <p class="muted">[watch]Bär v{__APP_VERSION__}</p>
  </footer>
</main>
