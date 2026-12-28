<script lang="ts">
  import type { Snippet } from "svelte";
  import { createQuery } from "@tanstack/svelte-query";
  import { asset, resolve } from "$app/paths";
  import { page } from "$app/state";
  import { sessionQuery, settingsQuery } from "#lib/api/queries.ts";
  import { errorText, locale, t } from "#lib/i18n/index.svelte.ts";
  import { startBackgroundRefresh } from "#lib/api/sync.ts";
  import { applyTheme } from "#lib/theme.ts";
  import Icon from "./Icon.svelte";
  import Login from "./Login.svelte";
  import SearchDialog from "./SearchDialog.svelte";
  import Toast from "./Toast.svelte";

  let { children }: { children: Snippet } = $props();

  // Comes from the cache on a warm start, so the app does not wait for the server to answer.
  const session = createQuery(() => sessionQuery);
  const settings = createQuery(() => ({ ...settingsQuery, enabled: session.data?.authenticated === true }));

  let searching = $state(false);

  const links = [
    { route: "/", icon: "watching", label: "nav.watching" },
    { route: "/library", icon: "library", label: "nav.library" },
    { route: "/discover", icon: "discover", label: "nav.discover" },
  ] as const;

  $effect(() => {
    if (!settings.data) return;
    locale.current = settings.data.language;
    applyTheme(settings.data.theme);
  });

  $effect(() => {
    document.documentElement.lang = locale.current;
  });

  const authenticated = $derived(session.data?.authenticated === true);
  $effect(() => {
    if (authenticated) return startBackgroundRefresh();
  });

  function onkeydown(event: KeyboardEvent) {
    if (!session.data?.authenticated || document.querySelector("dialog[open]")) return;
    const typing = (event.target as HTMLElement).matches("input, select, textarea");
    if ((event.key === "/" && !typing) || (event.key === "k" && (event.metaKey || event.ctrlKey))) {
      event.preventDefault();
      searching = true;
    }
  }
</script>

<svelte:window {onkeydown} />

{#if session.data?.authenticated}
  <div class="shell">
    <header class="rail">
      <a class="logo" href={resolve("/")}>
        <img class="mascot" src={asset("logo.webp")} alt="" /><img
          class="wordmark"
          src={asset("logo-wordmark.webp")}
          alt="[watch]Bär"
          width="600"
          height="120"
        />
      </a>
      <nav class="nav" aria-label={t("nav.main")}>
        {#each links as { route, icon, label } (route)}
          <a href={resolve(route)} aria-current={page.route.id === route ? "page" : undefined}><Icon name={icon} />{t(label)}</a>
        {/each}
        <button type="button" onclick={() => (searching = true)}><Icon name="search" />{t("nav.search")}<kbd>/</kbd></button>
      </nav>
      <div class="config">
        <a
          class="icon-btn"
          href={resolve("/settings")}
          aria-label={t("nav.settings")}
          aria-current={page.route.id === "/settings" ? "page" : undefined}
        >
          <Icon name="settings" /><span>{t("nav.settings")}</span>
        </a>
      </div>
    </header>
    {@render children()}
  </div>
  <SearchDialog bind:open={searching} />
  <Toast />
{:else if session.data}
  <Login />
{:else if session.isError}
  <main class="notice">
    <p>{errorText(session.error)}</p>
    <button class="btn" type="button" onclick={() => session.refetch()}>{t("common.retry")}</button>
  </main>
{/if}
