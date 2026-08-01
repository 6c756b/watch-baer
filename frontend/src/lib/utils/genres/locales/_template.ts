/**
 * Template for a new language's genre translations. Here's how to add one:
 *
 * 1. Copy this file and name it after the ISO 639-1 language code (e.g. "fr.ts" for
 *    French) -- the filename without ".ts" automatically becomes the language code,
 *    matching frontend/src/lib/i18n/locales/.
 * 2. Translate whichever values you want (the text to the right of the ":"). Do NOT
 *    change the keys (left side) -- they're slugified versions of TMDB's own genre names
 *    (backend/src/Tmdb/TmdbClient.php's TV_GENRES/MOVIE_GENRES), not Trakt's.
 * 3. Incomplete is fine, and so is skipping this file entirely: any slug missing from
 *    the table automatically falls back to a title-cased, dash-to-space version of the
 *    slug itself (see translateGenre() in ../../index.ts) -- often readable enough on
 *    its own for languages close to English.
 * 4. This file itself (_template.ts) is ignored -- the filename doesn't match the
 *    language-code pattern.
 */
export default {
  action: "Action",
  "action-adventure": "Action & Adventure",
  adventure: "Adventure",
  animation: "Animation",
  comedy: "Comedy",
  crime: "Crime",
  documentary: "Documentary",
  drama: "Drama",
  family: "Family",
  fantasy: "Fantasy",
  history: "History",
  horror: "Horror",
  kids: "Kids",
  music: "Music",
  mystery: "Mystery",
  news: "News",
  reality: "Reality",
  romance: "Romance",
  "sci-fi-fantasy": "Sci-Fi & Fantasy",
  "science-fiction": "Science Fiction",
  soap: "Soap",
  talk: "Talk",
  thriller: "Thriller",
  "tv-movie": "TV Movie",
  war: "War",
  "war-politics": "War & Politics",
  western: "Western",
};
