import type { Theme } from "./api/types.ts";

const prefersDark = matchMedia("(prefers-color-scheme: dark)");
let choice: Theme | null = null;

/** Mirrored to localStorage because app.html needs it before the first paint. */
export function applyTheme(theme: Theme | null): void {
  choice = theme;
  if (theme) localStorage.setItem("theme", theme);
  else localStorage.removeItem("theme");
  show();
}

function show(): void {
  document.documentElement.dataset.theme = choice ?? (prefersDark.matches ? "dark" : "light");
  // Colors the status bar of the installed app like the page.
  document.querySelector('meta[name="theme-color"]')?.setAttribute("content", getComputedStyle(document.documentElement).backgroundColor);
}

prefersDark.addEventListener("change", show);
