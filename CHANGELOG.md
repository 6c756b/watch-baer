# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.7.0] - 2026-08-02

### Added

- **In-page navigation on show/movie detail pages** — a subtle row between the top nav and the
  poster: a Back button that returns to whichever list (Library, Watchlist, Continue Watching,
  Search) you came from — including its filters/sort, not just one browser-history step back —
  plus Previous/Next links that step through that list in poster order. The browse-context (and
  the list's own URL) is left untouched when jumping via related-titles/cast, so both are still
  there when you land back inside it; Previous/Next simply don't show for an item outside that list.

### Fixed

- Mobile nav could clip icons at narrower phone widths, depending on exact screen size — the top
  row is now a fixed bottom tab bar below ~640px (thumb-reachable, matches how the app actually
  gets used day-to-day as a homescreen webapp), with the wordmark centered in the now-single-item
  top bar. Desktop/tablet keeps the original top nav.
- Fresh installs (or any install left on the default English language) never got a poster or
  backdrop image for any show/movie — the image URL was only ever set by the non-English
  translation step, which returns immediately for English before reaching that code.
- `fullSync()` fetched TMDB metadata for one show/movie at a time in sequence instead of
  concurrently, and a rate-limited or transiently-failed request was silently dropped with no
  retry — both fixed together (batched fetching + a single retry on 429/5xx), verified against a
  real full-library sync with zero items skipped.
- Marking a whole season watched wrote one `episode_watches` row at a time with no transaction —
  a connection drop or deadlock mid-write could leave it partially marked, with the progress
  summary then computed off that inconsistent state.
- Logins didn't survive a day, especially when the app was installed as a homescreen webapp —
  the session cookie had no lifetime (discarded whenever iOS/Android fully closed the standalone
  app instead of just backgrounding it), and PHP's server-side session lifetime defaulted to 24
  minutes regardless. Both now match at 30 days.
- Switching between Weiterschauen/Watchlist/Library or navigating between shows/movies/people
  briefly flashed the loading-raccoon illustration even when the underlying data was already
  loaded or resolved near-instantly — list and detail pages now keep their previous content
  visible while refetching, falling back to a shape-matching skeleton placeholder only on a
  genuine first load, instead of clearing to a blank loading state first.
- Show/movie detail pages waited for cast, related titles, watch providers and keywords to all
  finish loading before rendering anything, even though the title/poster data itself resolves
  far faster (it's local) than those TMDB-proxied extras — the header now renders as soon as
  its own fetch resolves, and the other sections pop in independently as they arrive.
- Keywords (tags) on show/movie detail pages loaded a beat after the rest of the page and,
  sitting above the rating/action row, visibly pushed the rating stars down once they arrived —
  moved below the rating/action row so late-arriving tags no longer shift it.
- Nightly sync cron job's summary log referenced fields (`ratings`, `lists`, `watchlist`) that
  no longer exist on `fullSync()`'s return value since the Trakt removal — every run logged
  "undefined array key" warnings and printed an incomplete summary instead of real counts.
- Header logo, login page logo, and the empty-state illustrations all carry dark-teal text or
  dark outlines that were hard to make out against a dark page background — dark mode now adds
  a soft white glow behind each instead (colors stay intact), with a light-theme override so the
  glow doesn't linger when the OS is dark but the app's own theme is explicitly set to Light.
- Episode titles and season overviews were fetched from TMDB in two separate requests per
  season whenever both were uncached (e.g. a show's first view in a new language), even though
  both live in the same TMDB response — now resolved from a single shared fetch.
- Show/movie detail pages loaded cast, related titles, watch providers and keywords one after
  another instead of concurrently, stacking up their round-trip latency for no reason.

### Changed

- The loading-raccoon illustration and `StateMessage`'s "loading" variant are gone, replaced by
  muted skeleton placeholders that match the real card/detail-page layout.
- The three modal dialogs (notes, confirmation, watch providers) now share one `Modal`
  component instead of each carrying its own copy of the same backdrop/dialog CSS.
- The rating badge and TMDB-style meta line on show/movie detail pages are now a shared
  component instead of duplicated markup and CSS on both pages.

## [0.6.0] - 2026-08-01

### Added

- **Where to watch** — streaming/rent/buy availability (TMDB's watch-provider data, region-locked
  to Germany) on every show/movie detail page, opened from the "⋮" menu; includes the required
  JustWatch attribution link
- **TMDB rating** — TMDB's own user rating (average + vote count) shown prominently next to the
  title, in gold
- **Keywords** — TMDB's keyword tags shown as badges on show/movie detail pages
- **Franchise collections** — movie detail pages show a "Part of X Collection" section linking the
  rest of the series, for movies that are part of one
- **IMDb link** — a second "⋮" menu entry next to "Open on TMDB", for titles TMDB has an IMDb ID for
- **Season overview** — each season's TMDB description is now shown in the episode list when
  expanded, cached per UI language the same way episode titles already were

### Changed

- **Breaking: Trakt.tv removed entirely, TMDB is now the sole data source.** Trakt now requires a
  paid VIP subscription just to register a new OAuth app, and both of this project's own Trakt app
  registrations (local + production) were lost during a Trakt site migration and couldn't be
  recovered without paying — so the dependency is gone instead. TMDB (flat API key, no OAuth, no
  per-account connection limit) now provides all metadata (search, trending, popular, similar,
  cast, person details). Watched status, ratings, watchlist and collection are now purely local
  state in the app's own database — no more external account sync.
- Every `trakt_id`-family database column (`shows`, `movies`, `show_progress`, `ratings`, `notes`,
  `watchlist_items`, `collection_items`) renamed to its `tmdb_id` equivalent; existing rows were
  remapped from Trakt IDs to TMDB IDs using the already-cached raw API payload, not re-fetched.
- "Recommended" now approximates personalization (which Trakt derived from account watch history)
  by seeding TMDB's item-similarity recommendations from your own highest-rated shows/movies,
  falling back to Trending/Popular when there aren't enough ratings yet.
- Settings' "Sync now" no longer requires a Trakt connection and no longer pulls account history —
  it refreshes cached TMDB metadata (posters, translations, episode info) for everything already in
  your library.
- **Rebrand: "[trakt]Or" is now "[watch]Bär".** With Trakt.tv gone, the tractor pun ("Trakt" +
  "Traktor") no longer made sense — the app is now named after its mascot instead: a raccoon
  ("Waschbär"), punning on English "watch". Renamed throughout: the logo/favicon (new raccoon
  mark, replacing the tractor-tire wordmark), the app title, the login/loading screens' copy and
  animated loading icon (previously a spinning tractor, now a rummaging raccoon), and every
  tractor/farm-themed UI string (loading states, empty states, session hints) in both English and
  German. The PHP backend's internal namespace was renamed from `TraktOr\` to `WatchBaer\` for
  consistency (no functional change, purely an internal identifier).
- The project moved to a new GitHub repository, [6c756b/watch-baer](https://github.com/6c756b/watch-baer),
  matching the rebrand; all in-app and README links were updated accordingly.
- The German genre translation table was rebuilt to match TMDB's actual genre list — it still had
  Trakt's genre taxonomy, which doesn't match TMDB's at all, so several genres (e.g. "Action &
  Adventure") had no translation and fell back to an ugly capitalized-slug rendering
- Loading and empty states across the app use static raccoon illustrations instead of an animated
  inline SVG; the header now shows a standalone wordmark
- Actor birthdays are now formatted per the selected UI language instead of showing TMDB's raw
  ISO date

### Removed

- Trakt OAuth connection flow and the "Trakt Connection" card in Settings.
- Lists feature (`GET /lists`, the Library/Watchlist list filter) — it only ever mirrored Trakt's
  own personal lists read-only, with no way to create or manage a list from within TraktOr itself.

### Fixed

- Movie detail pages had no "Open on TMDB" link at all in the "⋮" menu (show pages did) — added,
  alongside the new IMDb link
- Titles not yet synced to the local library (e.g. added straight from the Watchlist without a
  full sync) generated broken genre slugs whenever the UI language wasn't English — TMDB's
  localized genre name (e.g. German "Komödie") was being slugified directly, and any non-ASCII
  character got mangled into a stray hyphen, producing unmatchable slugs like "kom-die"
- A full sync (manual "Sync now" or the nightly cron job) could exceed PHP's default 30-second
  execution-time limit and die mid-batch on a larger library

### Known limitation

- Per-episode watch history was never stored locally before this release (the previous "Watched"
  view asked Trakt live on every page load). It's been reconstructed on upgrade from each show's
  last-known aggregate progress, assuming linear watching from season 1 episode 1 up to the last
  watched episode — this matches how TraktOr's own "mark watched" cascade has always worked, but
  shows watched out of order via another Trakt client may show minor gaps afterward.

## [0.5.0] - 2026-07-26

### Added

- Cast section on show and movie detail pages — photo, name and character for the main cast, sourced
  live from Trakt
- Clicking a cast member opens a new actor page with their photo, biography and a filmography grid of
  their other movies/shows, each linking through to that title's own detail page

### Changed

- Logo redesigned: the wordmark is now bracketed as "[trakt]or", and the "trakt" portion uses the
  actual trakt.tv wordmark typography instead of the previous custom lettering
- Remaining "TraktOr" brand text (page title, Settings footer, logo alt text, console banner) updated
  to match the new "[trakt]Or" logo
- Search/Discover result cards and the show detail page no longer offer "watch episode 1" for a show
  that isn't in your library yet — they now add the show to the library without marking anything
  watched, so you can start watching from its own episode list at your own pace; the same action is
  also available from the show detail page's "…" menu, consistent with the watchlist toggle there
- Search & filter panel on Library and Watchlist now starts collapsed on every screen size, not just
  mobile

## [0.4.1] - 2026-07-20

### Added

- Confirmation dialog before marking a Continue Watching episode as watched
- Short intro sentence on the login page explaining what TraktOr is, above the existing tagline

### Changed

- Continue Watching cards: the "+N new episodes" badge and "mark as watched" button are now combined
  into a single two-row chip overlaid on the poster (count on top, checkmark below), replacing the
  separate corner badge and full-width button underneath
- Login page's GitHub link now uses the official GitHub mark instead of a generic arrow icon

## [0.4.0] - 2026-07-19

### Added

- Discover tab on the Search page — Recommended Shows, Recommended Movies, Trending Shows and Popular Movies, shown when the search field is empty and cached per tab for the session
- "More like this" section on show and movie detail pages, backed by Trakt's related-items data
- Show/movie detail pages and Search/Discover results now work for titles never synced from your Trakt account before — details are fetched live on demand, and starting to watch a previewed title syncs it automatically instead of requiring a prior full sync
- Marking an episode or season as watched that skips over earlier unwatched episodes now asks whether those should be marked watched too, instead of silently leaving gaps in watch history
- Search and Discover result cards link through to the show/movie detail page and reflect actual watchlist status instead of always showing "not on watchlist"
- Watchlist toggle on the movie detail page (shows already had one)
- Connected Trakt account info (avatar, name, username, member since) shown in Settings under the connection status
- Trakt Collection tracking — mark movies and individual show seasons as owned, with toggles on the movie detail page and in the episode list, synced to Trakt's native Collection feature
- "In collection" badge on Library/Watchlist cards and a "Collection only" filter; the badge turns orange once you've caught up on watching a show but a newer season isn't in your collection yet
- Private per-title notes, visible only to you and never synced to Trakt (Trakt's own Notes feature requires VIP) — edited via a "…" menu on the movie and show detail pages, shown under the title when set

### Changed

- "More like this" section on detail pages now reads "Similar movies"/"Similar shows" and is visually separated from the rest of the page instead of running straight into it
- Season "mark watched"/"collection" controls in the episode list are compact, colored, icon-labeled buttons instead of full-width plain ones, and the "mark watched" button hides once a season is already fully watched

### Fixed

- Poster badges (e.g. "Already watched") on Library and Show cards were briefly covered by the poster's own hover effect due to a CSS stacking-context issue
- Library/Watchlist cards switched to a squeezed side-by-side poster+text layout before the grid had actually dropped to a single column, leaving titles unreadable in a narrow range of screen widths

## [0.3.0] - 2026-07-18

### Added

- Search — find any show or movie on trakt.tv from inside TraktOr and either add it to the watchlist or start watching immediately (marks episode 1 watched for shows, marks the movie watched for films), even for titles never synced from your Trakt account before
- "Mark as watched" action on the movie detail page — previously the only way a movie's watched status could change was through a full Trakt sync
- Search results already fully watched show an "Already watched" badge instead of action buttons, and use a localized title/description matching your selected UI language where a TMDB translation is available

### Fixed

- Adding an item to the watchlist that wasn't already synced from Trakt (e.g. a fresh search result) wrote a watchlist entry with no matching show/movie data behind it, leaving it undetailable — it's now synced first

## [0.2.0] - 2026-07-18

### Added

- Watchlist view — new nav tab tracking Trakt's watchlist independently from watch history, with the same search/filter/sort tools as Library, plus add/remove actions (with a confirmation dialog) from both the grid and the show detail page
- "Cancel show" — drop a show from Continue Watching without touching its watch history, with a one-click resume; lives in a new dropdown menu on the show detail page that also links out to trakt.tv/TMDB
- Full mobile UI pass: icon-based navigation, horizontal card layout for shows/movies, a collapsible filter bar, a scroll-to-top button, and numerous responsive fixes across Continue Watching, Library, Watchlist and the Show/Movie detail pages

### Changed

- Episode lists now load in two independent, non-blocking requests (a cacheable season/episode shape plus always-live watched progress) instead of one slow blocking call
- The manual/nightly sync summary now also reports watchlist and canceled-show counts

### Fixed

- Search filters no longer misinterpret literal `%`/`_` characters in a search term as SQL wildcards
- An expired session now redirects to login automatically instead of surfacing raw errors from every affected action
- Login/logout no longer misreport success as failure after a network hiccup
- Server timestamps were parsed in the browser's local timezone instead of UTC, drifting "last watched" times and air dates
- Star ratings roll back and show an error toast if saving to Trakt fails
- A failed Trakt OAuth connection attempt is now surfaced with a message instead of failing silently
- Headings that wrap to multiple lines no longer overlap the line below

## [0.1.0] - 2026-07-18

Initial release.

### Added

- Continue Watching view with next-episode tracking and sort options
- Library with search, genre/status/rating filters and detail pages for shows and movies
- Episode list per show with per-episode and per-season "mark as watched" (cascades to  earlier unwatched episodes in the same season)
- Star ratings for shows and movies, synced to Trakt
- Trakt OAuth connection and manual "sync now"
- Nightly sync via a self-gating cron dispatcher, safe to run on a single shared-hosting cron slot
- Multi-language UI (German, English), auto-discovered from `frontend/src/lib/i18n/locales/` so additional languages can be added without touching shared code
- Episode/season title translations fetched from TMDB and cached per language
- Light/dark mode, following the OS setting by default with a manual override in Settings
- Generic subpath hosting (deployable at a domain root or any subfolder without code changes)
- Password-protected single-user login with rate limiting
