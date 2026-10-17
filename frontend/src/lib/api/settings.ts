import { api } from "./client";
import type { WatchProvider } from "./tmdbExtras";

export type LanguageOption = { code: string; label: string };
/** null means "follow the OS setting" -- the user hasn't flipped the switch yet. */
export type Theme = "light" | "dark" | null;

export type Settings = {
  language: string;
  availableLanguages: LanguageOption[];
  theme: Theme;
  /** TMDB provider ids of the user's own streaming subscriptions. */
  streamingProviders: number[];
};

export function fetchSettings(): Promise<Settings> {
  return api.get<Settings>("/settings");
}

export function updateLanguage(language: string): Promise<{ language: string }> {
  return api.post<{ language: string }>("/settings", { language });
}

export function updateTheme(theme: Theme): Promise<{ theme: Theme }> {
  return api.post<{ theme: Theme }>("/settings", { theme });
}

export function updateStreamingProviders(streamingProviders: number[]): Promise<{ streamingProviders: number[] }> {
  return api.post<{ streamingProviders: number[] }>("/settings", { streamingProviders });
}

/** Every provider available in the region, most popular first -- the Settings picker. */
export function fetchWatchProviderCatalog(): Promise<WatchProvider[]> {
  return api.get<WatchProvider[]>("/watch-providers");
}
