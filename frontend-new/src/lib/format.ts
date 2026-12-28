import type { LibraryItem } from "./api/types.ts";
import { hasMessage, locale, t } from "./i18n/index.svelte.ts";

/** TMDB serves every picture in several widths, the backend stores the url of only one. */
export const imageUrl = (url: string, size: string) => url.replace(/\/t\/p\/\w+\//, `/t/p/${size}/`);

export function ago(timestamp: string): string {
  const days = Math.round((Date.now() - Date.parse(`${timestamp.replace(" ", "T")}Z`)) / 864e5);
  const format = new Intl.RelativeTimeFormat(locale.current, { numeric: "auto" });
  if (days < 14) return format.format(-days, "day");
  if (days < 60) return format.format(-Math.round(days / 7), "week");
  if (days < 730) return format.format(-Math.round(days / 30.4), "month");
  return format.format(-Math.round(days / 365), "year");
}

export function shortDate(date: string): string {
  const options = { day: "2-digit", month: "2-digit", year: "numeric", timeZone: "UTC" } as const;
  return new Date(date.slice(0, 10)).toLocaleDateString(locale.current, options);
}

export const genreName = (genre: string) => translated(`genre.${genre}`, genre);
export const statusName = (status: string) => translated(`status.${status}`, status);

function translated(key: string, fallback: string): string {
  return hasMessage(key) ? t(key) : fallback;
}

export function stateName(item: LibraryItem): string {
  if (item.progress?.hidden) return t("state.canceled");
  // A movie can be on the watchlist again after it was watched.
  if (item.type === "movie" && item.state === "done") return t("state.watched") + (item.listedAt ? `, ${t("state.watchlist")}` : "");
  return t(item.state ? `state.${item.state}` : "state.none");
}

/** TMDB calls the untitled first episode "Episode 1", which only repeats the number. */
export function episodeTitle(title: string | null, number: number): string {
  return title && !new RegExp(`^\\p{L}+ ${number}$`, "u").test(title) ? title : "";
}
