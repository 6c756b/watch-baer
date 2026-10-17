<script lang="ts">
  import { onMount } from "svelte";
  import { currentPath, link, matchPath, navigate } from "./lib/router";
  import { session } from "./lib/stores/session";
  import { fetchSession } from "./lib/api/auth";
  import { language, availableLanguages, theme, streamingProviders } from "./lib/stores/settings";
  import { fetchSettings } from "./lib/api/settings";
  import { startBackgroundRefresh } from "./lib/stores/backgroundRefresh";
  import { t } from "./lib/i18n";
  import ShowsPage, { type ShowsTab } from "./routes/ShowsPage.svelte";
  import MoviesPage from "./routes/MoviesPage.svelte";
  import type { ListView } from "./lib/api/library";
  import Search from "./routes/Search.svelte";
  import ShowDetail from "./routes/ShowDetail.svelte";
  import MovieDetail from "./routes/MovieDetail.svelte";
  import PersonDetail from "./routes/PersonDetail.svelte";
  import Settings from "./routes/Settings.svelte";
  import Login from "./routes/Login.svelte";
  import Toast from "./lib/components/Toast.svelte";
  import ScrollToTop from "./lib/components/ScrollToTop.svelte";

  const navItems = [
    { href: "/", key: "nav.shows", icon: "tv" },
    { href: "/movies", key: "nav.movies", icon: "film" },
    { href: "/search", key: "nav.search", icon: "search" },
    { href: "/settings", key: "nav.settings", icon: "sliders" },
  ];

  const showsTabs: Record<string, ShowsTab> = {
    "/": "continue",
    "/shows/watchlist": "watchlist",
    "/shows/waiting": "waiting",
    "/shows/done": "done",
    "/shows/all": "all",
  };
  const moviesTabs: Record<string, ListView> = {
    "/movies": "watchlist",
    "/movies/watched": "watched",
    "/movies/all": "all",
  };

  /** A section stays highlighted on its tabs and on the detail pages of its type. */
  function isActive(href: string, path: string): boolean {
    if (href === "/") return path in showsTabs || path.startsWith("/show/");
    if (href === "/movies") return path in moviesTabs || path.startsWith("/movie/");
    return path === href;
  }

  /** The old Watchlist/Library pages (pre type split) -- keeps bookmarks and the homescreen
   *  app's last URL working. Generic list filters carry over, the old type/collection/progress
   *  params are expressed by the target route instead. */
  function legacyRedirect(path: string): string | null {
    if (path !== "/watchlist" && path !== "/library") return null;
    const params = new URLSearchParams(window.location.search);
    const movies = params.get("type") === "movies";
    const progress = params.get("progress");
    let target: string;
    if (path === "/watchlist") {
      target = movies ? "/movies" : "/shows/watchlist";
    } else if (movies) {
      target = "/movies/watched";
    } else {
      target = progress === "waiting" || progress === "done" ? `/shows/${progress}` : progress === "watching" ? "/" : "/shows/all";
    }
    for (const key of ["type", "collection", "progress"]) params.delete(key);
    const query = params.toString();
    return query ? `${target}?${query}` : target;
  }

  let settingsLoaded = false;

  onMount(() => {
    fetchSession();
  });

  $effect(() => {
    const target = legacyRedirect($currentPath);
    if (target) navigate(target, true);
  });

  $effect(() => {
    if (!$session.checked) return;
    if (!$session.authenticated && $currentPath !== "/login") {
      navigate("/login", true);
    } else if ($session.authenticated && $currentPath === "/login") {
      navigate("/", true);
    }

    if ($session.authenticated && !settingsLoaded) {
      settingsLoaded = true;
      startBackgroundRefresh();
      fetchSettings().then((s) => {
        language.set(s.language);
        availableLanguages.set(s.availableLanguages);
        theme.set(s.theme);
        streamingProviders.set(s.streamingProviders);
      });
    }
  });

  $effect(() => {
    document.documentElement.lang = $language;
  });

  $effect(() => {
    if ($theme) {
      document.documentElement.dataset.theme = $theme;
    } else {
      delete document.documentElement.dataset.theme;
    }
  });

  let showId = $derived(matchPath("/show/:id", $currentPath));
  let movieId = $derived(matchPath("/movie/:id", $currentPath));
  let personId = $derived(matchPath("/person/:id", $currentPath));
  let showsTab = $derived<ShowsTab | undefined>(showsTabs[$currentPath]);
  let moviesTab = $derived<ListView | undefined>(moviesTabs[$currentPath]);
</script>

{#snippet navIcon(icon: string)}
  <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    {#if icon === "tv"}
      <rect x="3" y="6" width="18" height="12" rx="2" />
      <path d="M9 2.5l3 3.5 3-3.5" />
      <line x1="8" y1="21" x2="16" y2="21" />
    {:else if icon === "film"}
      <rect x="3.5" y="3.5" width="17" height="17" rx="2" />
      <line x1="7.5" y1="3.5" x2="7.5" y2="20.5" />
      <line x1="16.5" y1="3.5" x2="16.5" y2="20.5" />
      <line x1="3.5" y1="12" x2="20.5" y2="12" />
      <line x1="3.5" y1="7.75" x2="7.5" y2="7.75" />
      <line x1="3.5" y1="16.25" x2="7.5" y2="16.25" />
      <line x1="16.5" y1="7.75" x2="20.5" y2="7.75" />
      <line x1="16.5" y1="16.25" x2="20.5" y2="16.25" />
    {:else if icon === "search"}
      <circle cx="11" cy="11" r="7" />
      <line x1="16.5" y1="16.5" x2="21" y2="21" />
    {:else}
      <line x1="4" y1="7" x2="20" y2="7" />
      <circle cx="9" cy="7" r="2" fill="var(--bg)" />
      <line x1="4" y1="17" x2="20" y2="17" />
      <circle cx="15" cy="17" r="2" fill="var(--bg)" />
    {/if}
  </svg>
{/snippet}

{#if !$session.checked}
  <div class="container row center full-page">
    <p class="text-muted">{$t("common.pageLoading")}</p>
  </div>
{:else}
  {#if $currentPath !== "/login"}
    <nav class="row space-between container">
      <a href="/" use:link class="logo-link">
        <img class="logo" src="{import.meta.env.BASE_URL}logo-wordmark.png" alt="[watch]Bär" />
      </a>
      <div class="row gap-m nav-links">
        {#each navItems as item}
          <a href={item.href} use:link class:active={isActive(item.href, $currentPath)} aria-label={$t(item.key)}>
            {@render navIcon(item.icon)}
            <span class="nav-label">{$t(item.key)}</span>
          </a>
        {/each}
      </div>
    </nav>

    <!-- Mobile only (see media query) -- a fixed bottom tab bar instead of the top row, since
         icon-only top-nav buttons stop all fitting on narrow phones. Thumb-reachable and always
         visible, matching how this app gets used day-to-day: installed as a homescreen webapp. -->
    <nav class="bottom-nav">
      {#each navItems as item}
        <a href={item.href} use:link class:active={isActive(item.href, $currentPath)}>
          {@render navIcon(item.icon)}
          <span class="bottom-nav-label">{$t(item.key)}</span>
        </a>
      {/each}
    </nav>
  {/if}

  <main>
    {#if showsTab}
      <!-- One branch for all show tabs, so switching tabs doesn't remount the page. -->
      <ShowsPage tab={showsTab} />
    {:else if moviesTab}
      <MoviesPage tab={moviesTab} />
    {:else if $currentPath === "/search"}
      <Search />
    {:else if showId}
      <ShowDetail id={showId.id} />
    {:else if movieId}
      <MovieDetail id={movieId.id} />
    {:else if personId}
      <PersonDetail id={personId.id} />
    {:else if $currentPath === "/settings"}
      <Settings />
    {:else if $currentPath === "/login"}
      <Login />
    {:else if !legacyRedirect($currentPath)}
      <ShowsPage tab="continue" />
    {/if}
  </main>
{/if}

<Toast />
<ScrollToTop />

<style>
  .full-page {
    min-height: 100svh;
  }

  nav {
    padding-block: var(--space-m);
    border-bottom: 1px solid var(--border);
  }

  .logo-link {
    display: flex;
    border-radius: var(--radius-s);
  }

  .logo {
    height: 64px;
    width: auto;
    display: block;
  }

  /* Wordmark is drawn in dark teal/near-black, invisible on a dark surface -- keep the real
     brand colors and add a soft white glow behind the shape instead (drop-shadow follows the
     PNG's alpha channel, unlike box-shadow) so it reads against a dark background. */
  @media (prefers-color-scheme: dark) {
    .logo {
      filter: drop-shadow(0 0 1px #fff) drop-shadow(0 0 1px #fff) drop-shadow(0 0 3px #fff) drop-shadow(0 0 6px rgba(255, 255, 255, 0.8));
    }
  }

  :root[data-theme="dark"] .logo {
    filter: drop-shadow(0 0 1px #fff) drop-shadow(0 0 1px #fff) drop-shadow(0 0 3px #fff) drop-shadow(0 0 6px rgba(255, 255, 255, 0.8));
  }

  :root[data-theme="light"] .logo {
    filter: none;
  }

  nav a {
    display: inline-flex;
    align-items: center;
    gap: var(--space-xs);
    min-height: 44px;
    padding: var(--space-xs);
    border-radius: var(--radius-s);
    color: var(--text-muted);
    text-decoration: none;
    font-size: 0.95rem;
  }

  nav a.active {
    color: var(--text);
    font-weight: 500;
  }

  .nav-icon {
    width: 20px;
    height: 20px;
    flex-shrink: 0;
  }

  .bottom-nav {
    display: none;
  }

  .bottom-nav a {
    flex: 1;
    flex-direction: column;
    justify-content: center;
    gap: var(--space-xs);
    padding: var(--space-s) 2px;
    border-radius: 0;
  }

  .bottom-nav .nav-icon {
    width: 40px;
    height: 40px;
  }

  .bottom-nav-label {
    font-size: 0.8rem;
    text-align: center;
    line-height: 1.1;
  }

  @media (max-width: 640px) {
    nav {
      padding-block: var(--space-s);
      /* Only the logo is left in the top bar now (nav-links moved to .bottom-nav below) --
         center it instead of leaving it stuck at the start from .space-between's flex-start
         fallback with a single child. No effect on .bottom-nav itself: its links already fill
         the row via flex, leaving no free space to center within. */
      justify-content: center;
    }

    .logo {
      height: 48px;
    }

    .nav-links {
      display: none;
    }

    .bottom-nav {
      display: flex;
      position: fixed;
      bottom: 0;
      left: 0;
      right: 0;
      z-index: 10;
      min-height: var(--bottom-nav-height);
      background: var(--bg);
      border-top: 1px solid var(--border);
      border-bottom: none;
      padding-bottom: env(safe-area-inset-bottom);
    }

    main {
      padding-bottom: calc(var(--bottom-nav-height) + env(safe-area-inset-bottom));
    }
  }
</style>
