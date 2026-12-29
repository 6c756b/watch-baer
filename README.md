<div align="center">
  <img src="frontend/public/logo.png" alt="[watch]Bär" width="260" />

  <p><strong>A lightweight, self-hosted tracker for your shows and movies.</strong></p>

  <p>
    <img src="https://img.shields.io/badge/version-1.0.0-166534" alt="Version 1.0.0" />
    <img src="https://img.shields.io/badge/license-MIT-166534" alt="MIT License" />
    <img src="https://img.shields.io/badge/i18n-EN%20%7C%20DE-166534" alt="Available in English and German" />
  </p>
  <p>
    <img src="https://img.shields.io/badge/Svelte-5-FF3E00?logo=svelte&logoColor=white" alt="Svelte 5" />
    <img src="https://img.shields.io/badge/TypeScript-6-3178C6?logo=typescript&logoColor=white" alt="TypeScript" />
    <img src="https://img.shields.io/badge/Vite-8-646CFF?logo=vite&logoColor=white" alt="Vite" />
    <img src="https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white" alt="PHP 8.1+" />
    <img src="https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white" alt="MySQL 8" />
  </p>
</div>

## Why

[watch]Bär started as a self-hosted companion to Trakt.tv, built around one question: *what should I watch next?* When Trakt moved API access behind a paid VIP tier, [TMDB](https://www.themoviedb.org/) took over as the sole data source instead — watched status, ratings, watchlist and collection already lived purely in the app's own database by then, so nothing else had to change. A Continue Watching queue, a searchable library, and nothing else you didn't ask for.

## Features

- **Shows and movies, each with their own structure** — Shows: Continue Watching / Watchlist /
  Waiting / Finished / All; Movies: Watchlist / Watched / All. Every list can be searched and filtered
  by genre, status, year, rating and availability
- **Continue Watching** — every started show with aired episodes you haven't seen yet, sorted by newest
  or longest waiting, with a progress bar per show; episodes are ticked off on the show's page
- **Self-managing watchlist** — "want to see, not started yet": watching a title takes it off,
  owning or being able to stream an unwatched title puts it on
- **Search & Discover** — find any show or movie on TMDB, even ones brand new to your library, and
  either add it to the watchlist or start watching right away; an empty search shows Recommended
  (seeded from your own top-rated titles), Trending and Popular tabs, and every show/movie detail
  page has a "similar titles" section
- **Cast & filmography** — every show/movie detail page shows its main cast with photos; click through
  to an actor's page for their bio and a filmography grid linking back into the app
- **Where to watch** — streaming/free/rent/buy offers for your region, via a "⋮" menu entry on every
  show/movie detail page
- **TMDB rating, keywords and franchise collections** — TMDB's own user rating, its keyword tags, and
  (for movies) a "part of X Collection" section linking the rest of the franchise
- **IMDb & TMDB links** — one click from the "⋮" menu to open the title on IMDb or TMDB
- **Availability** — mark movies and individual show seasons as owned, or a title as "I can stream
  this"; available titles get a badge on their cards and can be filtered for ("what can I watch
  tonight" / "what do I still need to get"). The badge turns orange once you've caught up on watching
  but a newer season isn't in your collection yet
- **My streaming services** — pick your subscriptions in Settings, show/movie pages name the ones a
  title is included with
- **Private notes** — a short note per movie/show, visible only to you
- **Cancel a show** — drop it from Continue Watching without touching watch history, one click to
  resume tracking later
- **Ratings** — rate shows and movies, stored locally and used to seed the Recommended tab
- **Automatic sync, no cron needed** — cached TMDB metadata (posters, translations, episode info)
  refreshes per item in the background: when you open a title whose data is over a day old, and in
  small silent batches while the app is open (running shows daily, ended shows and released movies
  monthly). An optional nightly cron job and a manual "sync now" do a full refresh on top
- **Multi-language UI** — English and German out of the box; new languages are just a new file under
  `frontend/src/lib/i18n/locales/`, auto-discovered, no code changes needed
- **Light/dark mode** — follows your OS by default, with a manual override that's saved to your account
- **Responsive** — usable one-handed on a phone, not just at a desk
- **Deploy anywhere** — works at a domain root or any subfolder without touching code, single-user
  password login, no framework/Composer dependency on the backend

## Screenshots

<p align="center">
  <img src="docs/screenshots/continue-watching.png" alt="Continue Watching view" width="100%" />
  <br /><br />
  <img src="docs/screenshots/library-dark.png" alt="Library view in dark mode" width="100%" />
</p>

## Tech Stack

| Layer     | Stack                                                              |
| --------- | ------------------------------------------------------------------- |
| Frontend  | `frontend-new/`: [SvelteKit](https://svelte.dev/docs/kit) as a static SPA, TypeScript, [TanStack Query](https://tanstack.com/query) with a persistent cache |
| Old frontend | `frontend/`: [Svelte 5](https://svelte.dev) + TypeScript, [Vite](https://vite.dev), no SvelteKit. Still works, will be removed eventually |
| Backend   | Plain PHP 8.1+, no framework, no Composer — a tiny router + PSR-4-style autoloader |
| Database  | MySQL 8.0.4+ or MariaDB 10.6+ (migrations use `JSON_TABLE`)         |
| Data      | [TMDB API](https://developer.themoviedb.org/) (sole metadata source); watched status, ratings, watchlist and collection are stored purely locally |

## Getting Started

### Prerequisites

- PHP 8.1+ with the `pdo_mysql` and `curl` extensions
- MySQL 8.0.4+ or MariaDB 10.6+ (`JSON_TABLE` support is required by the migrations)
- Node.js 22.17+
- A [TMDB API key](https://www.themoviedb.org/settings/api) (v3 auth) — free, no OAuth, no approval wait

### Local setup

```bash
git clone https://github.com/6c756b/watch-baer.git
cd watch-baer

# Backend config
cp backend/config/config.example.php backend/config/config.php
# fill in db credentials, tmdb api_key, app.password_hash
# (generate a password hash with: php -r "echo password_hash('yourpassword', PASSWORD_BCRYPT), PHP_EOL;")

# Database schema -- fresh/empty database: import ONE file, backend/migrations/install_all.sql
# (it's a straight concatenation of every 00N_*.sql migration below, in order). On shared hosting
# without shell access, upload this same file via phpMyAdmin's "Import" tab -- no CLI needed.
mysql -u root -p your_database < backend/migrations/install_all.sql

# Already have an older install? Do NOT run install_all.sql (it re-creates every table from
# scratch) -- apply only the individual migrations you're missing, in order:
mysql -u root -p your_database < backend/migrations/001_init.sql
mysql -u root -p your_database < backend/migrations/002_hardening.sql
mysql -u root -p your_database < backend/migrations/003_theme.sql
mysql -u root -p your_database < backend/migrations/004_watchlist.sql
mysql -u root -p your_database < backend/migrations/005_season_structure.sql
mysql -u root -p your_database < backend/migrations/006_collection.sql
mysql -u root -p your_database < backend/migrations/007_notes.sql
mysql -u root -p your_database < backend/migrations/008_tmdb_backfill.sql
mysql -u root -p your_database < backend/migrations/009_drop_trakt.sql
# Only if upgrading from a pre-0.6 install that had real Trakt-synced watch history:
php backend/migrations/009b_backfill_episode_watches.php
mysql -u root -p your_database < backend/migrations/010_season_overviews.sql
mysql -u root -p your_database < backend/migrations/011_tmdb_extras.sql
mysql -u root -p your_database < backend/migrations/012_synced_at.sql
mysql -u root -p your_database < backend/migrations/013_streaming_providers.sql
# 014 reports a few "Duplicate entry" warnings (#1062) for titles already on the watchlist --
# expected, those rows are skipped on purpose.
mysql -u root -p your_database < backend/migrations/014_streaming_and_watchlist_cleanup.sql
mysql -u root -p your_database < backend/migrations/015_prune_watched_availability.sql
mysql -u root -p your_database < backend/migrations/016_drop_raw_json.sql

# Frontend dependencies
cd frontend-new && npm install && cd ..

# Start both dev servers (PHP on :8000, Vite on :5174)
./dev/start.sh
```

Open `http://localhost:5174` and log in with the password you hashed above.

`./dev/start.sh --old` starts the old frontend on `http://localhost:5173` instead (run `npm install` in
`frontend/` first). Both can run at the same time and share one backend.

### Tests

`./dev/test.sh` runs the automated tests in `tests/` (API and browser). It starts its own MySQL
(`mysqld` has to be installed) and a stand-in for TMDB, so neither your data nor your API key is
used. `./dev/test.sh --project api` skips the browser. `npm run check` and `npm run lint` in
`frontend-new/` check types and code style.

### Deploying

`deploy/deploy.sh` builds the new frontend (`--old` for the old one) and stages a ready-to-upload folder (`dist-ftp/`) with both the frontend build and the backend — optionally uploading it straight via FTP if `deploy/.env` (copy from `deploy/.env.example`) is configured with host credentials and `lftp` is installed. Without either, it still does the build + staging so you can upload the result with any FTP client. The upload mirrors the folder: files on the server that don't belong to the app are deleted (except `config.php`), after showing them and asking. `--dry-run` only shows what would change. See `deploy/.env.example` for the `BASE_PATH` setting if you're hosting in a subfolder rather than at the domain root.

`backend/config/config.php` is deliberately never part of the automated upload — it holds your secrets and is uploaded once, by hand.

## Changelog

See [CHANGELOG.md](CHANGELOG.md) for release notes and what's planned next.

## Getting Help

This is a personal project built for a single-user setup — there's no support channel beyond [GitHub Issues](https://github.com/6c756b/watch-baer/issues). Bug reports and feature suggestions are welcome there.

## Contributing

Issues and pull requests are welcome. This is a small, opinionated codebase without a framework on either side — please keep additions consistent with the existing style (plain PHP, no new dependencies without good reason, English code/comments).

## License

[MIT](LICENSE)

The new frontend uses the font Schibsted Grotesk under the [SIL Open Font License](frontend-new/src/fonts/LICENSE).
