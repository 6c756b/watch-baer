-- The user's own streaming subscriptions (TMDB provider ids, JSON array), picked in Settings.
-- Detail pages highlight these when a title streams on one of them (see MyProviders.svelte).
ALTER TABLE app_settings ADD COLUMN streaming_providers JSON NULL AFTER theme;
