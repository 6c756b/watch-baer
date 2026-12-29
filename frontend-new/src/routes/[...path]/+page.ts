import { redirect } from "@sveltejs/kit";
import { resolve } from "$app/paths";

/** Addresses of the old frontend, so bookmarks and the homescreen app's last page keep working. */
const LISTS: Record<string, string> = {
  "shows/watchlist": "?type=show&state=watchlist",
  "shows/waiting": "?type=show&state=waiting",
  "shows/done": "?type=show&state=done",
  "shows/all": "?type=show&state=all",
  movies: "?type=movie&state=watchlist",
  "movies/watched": "?type=movie&state=done",
  "movies/all": "?type=movie&state=all",
  watchlist: "?state=watchlist",
  search: "",
};

export function load({ params }: { params: { path: string } }): never {
  const path = params.path.replace(/\/$/, "");
  const [, type, id] = path.match(/^(show|movie|person)\/(\d+)$/) ?? [];
  if (type) redirect(307, `${resolve("/library")}?open=${type}-${id}`);
  redirect(307, path in LISTS ? resolve("/library") + LISTS[path] : resolve("/"));
}
