import { ApiError } from "../api/client.ts";
import de from "./de.ts";
import en from "./en.ts";

export type MessageKey = keyof typeof en;
/** Every language has to be complete, a missing key fails the type check. */
export type Messages = Record<MessageKey, string>;

const languages: Record<string, Messages> = { de, en };

/** The interface language. Titles can come in more languages than the interface is translated to. */
export const locale = $state({ current: navigator.language.slice(0, 2) });

export function t(key: MessageKey, values: Record<string, string | number> = {}): string {
  const text = (languages[locale.current] ?? en)[key];
  return text.replace(/\{(\w+)\}/g, (match, name) => String(values[name] ?? match));
}

export const hasMessage = (key: string): key is MessageKey => key in en;

export function errorText(error: unknown): string {
  if (!(error instanceof ApiError)) return t("error.offline");
  const key = `error.${error.code}`;
  return t(hasMessage(key) ? key : "error.generic");
}
