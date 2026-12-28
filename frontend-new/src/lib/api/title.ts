import { t } from "../i18n/index.svelte.ts";
import { isUnwatched, stateAfter } from "../progress.ts";
import { showToast } from "../toast.svelte.ts";
import { changeFields, now } from "./change.ts";
import { api } from "./client.ts";
import type { LibraryItem, TitleDetail } from "./types.ts";

export function rate(item: LibraryItem, rating: number | null): void {
  changeFields(item, { item: { rating } }, () =>
    rating === null ? api.del(`/rate/${item.type}/${item.id}`) : api.post("/rate", { itemType: item.type, id: item.id, rating }),
  );
}

export function saveNote(item: LibraryItem, text: string): void {
  const note = text.trim();
  changeFields(item, { detail: { note: note || null } }, () => api.post("/note", { itemType: item.type, id: item.id, note }));
}

export function setListed(item: LibraryItem, listed: boolean): void {
  if (!listed) showToast(t("watchlist.removed", { title: item.title }), () => setListed({ ...item, ...withListed(item, null) }, true));
  changeFields(item, { item: withListed(item, listed ? now() : null) }, () =>
    listed ? api.post("/watchlist", { itemType: item.type, id: item.id }) : api.del(`/watchlist/${item.type}/${item.id}`),
  );
}

function withListed(item: LibraryItem, listedAt: string | null): Partial<LibraryItem> {
  return { listedAt, state: stateAfter({ ...item, listedAt }) };
}

type Availability = Pick<TitleDetail, "streaming" | "inCollection" | "collectedSeasons">;

/** Same as the backend: whatever can be watched but was not started belongs on the watchlist. */
function withAvailability(item: LibraryItem, detail: Availability, added: boolean): Partial<LibraryItem> {
  const available = detail.streaming || !!detail.inCollection || detail.collectedSeasons.length > 0;
  return { available, ...(added && isUnwatched(item) && !item.listedAt ? withListed(item, now()) : {}) };
}

function setAvailability(
  item: LibraryItem,
  detail: TitleDetail,
  values: Partial<Availability>,
  added: boolean,
  send: () => Promise<unknown>,
): void {
  changeFields(item, { item: withAvailability(item, { ...detail, ...values }, added), detail: values }, send);
}

export function setStreaming(item: LibraryItem, detail: TitleDetail, streaming: boolean): void {
  setAvailability(item, detail, { streaming }, streaming, () =>
    streaming ? api.post("/streaming", { itemType: item.type, id: item.id }) : api.del(`/streaming/${item.type}/${item.id}`),
  );
}

/** Movies only, shows are collected by season. */
export function setCollected(item: LibraryItem, detail: TitleDetail, inCollection: boolean): void {
  setAvailability(item, detail, { inCollection }, inCollection, () =>
    inCollection ? api.post("/collection", { id: item.id }) : api.del(`/collection/${item.id}`),
  );
}

export function setSeasonCollected(item: LibraryItem, detail: TitleDetail, season: number, collected: boolean): void {
  const others = detail.collectedSeasons.filter((number) => number !== season);
  setAvailability(item, detail, { collectedSeasons: collected ? [...others, season] : others }, collected, () =>
    collected ? api.post("/collection/season", { showId: item.id, season }) : api.del(`/collection/season/${item.id}/${season}`),
  );
}

/** A canceled show leaves "continue watching", everything watched stays. */
export function setCanceled(item: LibraryItem, canceled: boolean): void {
  if (!item.progress) return;
  const progress = { ...item.progress, hidden: canceled };
  const state = stateAfter({ ...item, progress });
  const undo = () => setCanceled({ ...item, progress, state }, !canceled);
  showToast(t(canceled ? "show.canceled" : "show.resumed", { title: item.title }), undo);
  changeFields(item, { item: { progress, state } }, () => api.post(`/shows/${item.id}/${canceled ? "hide" : "unhide"}`));
}
