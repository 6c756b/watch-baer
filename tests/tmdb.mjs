// Stand-in for TMDB. Tests decide what it knows and when it fails, see tmdb() in helpers.ts.
import { createServer } from "node:http";

let state = { shows: {}, movies: {}, fail: null, delay: 0 };
let requests = [];

function answer(path, query) {
  const [, type, id, sub, number] = path.split("/");
  if (path === "/search/tv") return { results: find(state.shows, query).map(asShow) };
  if (path === "/search/movie") return { results: find(state.movies, query).map(asMovie) };
  // The titles named by the test, or else every other one.
  if (sub === "recommendations" && type === "movie" && state.movies[id]?.leadsTo) {
    return { results: state.movies[id].leadsTo.map((other) => asMovie(state.movies[other])) };
  }
  if (sub === "recommendations") {
    return { results: Object.values(type === "tv" ? state.shows : state.movies).filter((title) => title.id !== Number(id)).map(type === "tv" ? asShow : asMovie) };
  }
  if (type === "tv") {
    const show = state.shows[id];
    if (!show) return null;
    if (sub === "season") return asSeason(show, Number(number));
    if (!sub) return asShow(show);
  }
  if (type === "movie" && state.movies[id] && !sub) return asMovie(state.movies[id]);
  // Several roles in the same title are several entries, here as on TMDB.
  if (type === "person" && sub === "combined_credits") {
    const twice = (titles, media_type) => Object.values(titles).flatMap((title) => [{ ...title, media_type }, { ...title, media_type }]);
    return { cast: [...twice(Object.values(state.shows).map(asShow), "tv"), ...twice(Object.values(state.movies).map(asMovie), "movie")] };
  }
  if (sub === "credits" || sub === "aggregate_credits") {
    return { cast: [{ id: 7, name: "Ada", character: "Twin A" }, { id: 8, name: "Bob", character: "" }, { id: 7, name: "Ada", character: "Twin B" }] };
  }
  // Everything else exists but is empty (cast, related titles, ...).
  return { id: Number(id), name: "Test", biography: "", results: [], cast: [], keywords: [], parts: [] };
}

const find = (titles, query) => Object.values(titles).filter((title) => title.name.toLowerCase().includes(query.get("query").toLowerCase()));

const asShow = (show) => ({
  id: show.id,
  name: show.name,
  overview: "",
  status: show.status ?? "Returning Series",
  first_air_date: "2020-01-01",
  genre_ids: [18],
  vote_average: 8.4,
  vote_count: 500,
  genres: [{ id: 18, name: "Drama" }],
  number_of_episodes: Object.values(show.seasons).flat().length,
  seasons: Object.entries(show.seasons).map(([number, episodes]) => ({ season_number: Number(number), episode_count: episodes.length })),
});

const asMovie = (movie) => ({ id: movie.id, title: movie.name, overview: "", status: "Released", release_date: "2020-01-01", genre_ids: [18], genres: [{ id: 18 }], vote_average: movie.vote ?? 0, vote_count: movie.votes ?? 500 });

const asSeason = (show, number) =>
  show.seasons[number] && {
    season_number: number,
    air_date: show.seasons[number][0]?.date ?? null,
    overview: `About season ${number}`,
    episodes: show.seasons[number].map(({ date, title }, index) => ({ episode_number: index + 1, name: title ?? `Episode ${index + 1}`, air_date: date })),
  };

createServer(async (request, response) => {
  const url = new URL(request.url, "http://localhost");
  const send = (status, data) => response.writeHead(status, { "Content-Type": "application/json" }).end(JSON.stringify(data));
  if (url.pathname === "/control") {
    if (request.method === "POST") {
      let body = "";
      for await (const chunk of request) body += chunk;
      state = { ...state, ...JSON.parse(body) };
      requests = [];
    }
    return send(200, requests);
  }
  requests.push(url.pathname);
  if (state.delay) await new Promise((done) => setTimeout(done, state.delay));
  if (state.fail && new RegExp(state.fail).test(url.pathname)) return send(500, {});
  const data = answer(url.pathname, url.searchParams);
  send(data ? 200 : 404, data ?? {});
}).listen(8092, "127.0.0.1");
