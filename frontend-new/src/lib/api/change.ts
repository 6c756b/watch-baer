import { errorText, t } from "../i18n/index.svelte.ts";
import { showToast } from "../toast.svelte.ts";
import { isLoggedOut, libraryQuery, queryClient, showLogin, titleQuery } from "./queries.ts";
import { enqueue } from "./queue.ts";
import type { LibraryItem, TitleDetail } from "./types.ts";

let running = 0;

/** Shows a change at once, sends it, and takes it back if the server refuses. */
export async function change(item: LibraryItem, apply: () => void, revert: () => void, send: () => Promise<unknown>): Promise<boolean> {
  const title = titleQuery(item.type, item.id);
  running++;
  // A refetch that started earlier would bring the old state back.
  await Promise.all([queryClient.cancelQueries(libraryQuery), queryClient.cancelQueries(title)]);
  apply();
  try {
    await enqueue(send);
    return true;
  } catch (error) {
    revert();
    if (isLoggedOut(error)) showLogin(true);
    else showToast(t("watched.failed", { title: item.title, reason: errorText(error) }));
    return false;
  } finally {
    // Only after the last one, otherwise the answer would miss the changes still on their way.
    if (--running === 0) {
      queryClient.invalidateQueries(libraryQuery);
      queryClient.invalidateQueries({ queryKey: ["title"] });
    }
  }
}

/** The common case: some fields get new values, and their old ones back if it fails. */
export function changeFields(
  item: LibraryItem,
  fields: { item?: Partial<LibraryItem>; detail?: Partial<TitleDetail> },
  send: () => Promise<unknown>,
): Promise<boolean> {
  const known = isKnown(item);
  const { queryKey } = titleQuery(item.type, item.id);
  const patchDetail = (values: Partial<TitleDetail>) => queryClient.setQueryData(queryKey, (detail) => detail && { ...detail, ...values });
  const detail = queryClient.getQueryData(queryKey);
  return change(
    item,
    () => {
      patchItem(item, (current) => ({ ...current, ...fields.item }));
      if (fields.detail) patchDetail(fields.detail);
    },
    () => {
      if (known) patchItem(item, (current) => ({ ...current, ...pick(item, fields.item) }));
      else restoreItem(item, known);
      if (detail && fields.detail) patchDetail(pick(detail, fields.detail));
    },
    send,
  );
}

function pick<T extends object>(source: T, fields: Partial<T> = {}): Partial<T> {
  return Object.fromEntries(Object.keys(fields).map((name) => [name, source[name as keyof T]])) as Partial<T>;
}

const isSame = (a: LibraryItem, b: LibraryItem) => a.type === b.type && a.id === b.id;

export const isKnown = (item: LibraryItem) => !!queryClient.getQueryData(libraryQuery.queryKey)?.some((entry) => isSame(entry, item));

/** Titles found on TMDB join the library with their first change, same as in the backend. */
export function patchItem(item: LibraryItem, update: (current: LibraryItem) => LibraryItem): void {
  const known = isKnown(item);
  queryClient.setQueryData(libraryQuery.queryKey, (library) =>
    known ? library?.map((entry) => (isSame(entry, item) ? update(entry) : entry)) : library && [...library, update(item)],
  );
}

/** Back to `item`, or out of the library again if it was not `known` before. */
export function restoreItem(item: LibraryItem, known: boolean): void {
  if (known) return patchItem(item, () => item);
  queryClient.setQueryData(libraryQuery.queryKey, (library) => library?.filter((entry) => !isSame(entry, item)));
}

/** Same format as the backend's timestamps. */
export const now = () => new Date().toISOString().slice(0, 19).replace("T", " ");
