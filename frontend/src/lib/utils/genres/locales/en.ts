/**
 * Guaranteed base language -- without this file, English fell back to a capitalized,
 * dehyphenated version of the slug (e.g. "action-adventure" -> "Action adventure"), which
 * loses TMDB's actual capitalization/punctuation (e.g. "Action & Adventure").
 *
 * Slugs match TMDB's own fixed genre list (backend/src/Tmdb/TmdbClient.php's
 * TV_GENRES/MOVIE_GENRES), not Trakt's -- Trakt is gone since v0.6.0.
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
