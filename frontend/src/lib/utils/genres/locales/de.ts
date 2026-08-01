/**
 * Doesn't need to be complete -- missing keys automatically fall back to a capitalized,
 * dehyphenated version of the slug (see translateGenre() in ../index.ts).
 *
 * Slugs match TMDB's own fixed genre list (backend/src/Tmdb/TmdbClient.php's
 * TV_GENRES/MOVIE_GENRES), not Trakt's -- Trakt is gone since v0.6.0.
 */
export default {
  action: "Action",
  "action-adventure": "Action & Abenteuer",
  adventure: "Abenteuer",
  animation: "Animation",
  comedy: "Komödie",
  crime: "Krimi",
  documentary: "Dokumentation",
  drama: "Drama",
  family: "Familie",
  fantasy: "Fantasy",
  history: "Geschichte",
  horror: "Horror",
  kids: "Kinder",
  music: "Musik",
  mystery: "Mystery",
  news: "Nachrichten",
  reality: "Reality-TV",
  romance: "Romantik",
  "sci-fi-fantasy": "Sci-Fi & Fantasy",
  "science-fiction": "Science-Fiction",
  soap: "Soap",
  talk: "Talkshow",
  thriller: "Thriller",
  "tv-movie": "TV-Film",
  war: "Krieg",
  "war-politics": "Krieg & Politik",
  western: "Western",
};
