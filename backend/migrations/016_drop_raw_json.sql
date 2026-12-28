-- The complete TMDB payload of every title was stored here but never read. Run this
-- after updating the backend: versions up to 0.8.0 still write these columns and fail without them.
ALTER TABLE shows DROP COLUMN raw_json;
ALTER TABLE movies DROP COLUMN raw_json;
