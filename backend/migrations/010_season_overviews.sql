-- Season overview (description) cache, analogous to episode_translations but one level
-- shallower (no per-episode dimension) -- TMDB's /tv/{id}/season/{n} endpoint returns a
-- localized `overview` per season alongside the episode list SyncService::buildSeasonStructure()
-- already fetches; that call previously discarded it. Fetched/cached per UI language the same
-- way episode titles are (see SyncService::resolveSeasonOverviews()) -- overviews set at/near a
-- season's premiere practically never change afterward, so there's no invalidation here either.
-- Structure: {"de": {"1": "overview text", "2": "..."}, "en": {...}} (language -> season -> overview).
ALTER TABLE shows ADD COLUMN season_overviews JSON NULL AFTER season_structure;
