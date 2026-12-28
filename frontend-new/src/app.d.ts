declare global {
  /** From the VERSION file at the repo root, see vite.config.ts. */
  const __APP_VERSION__: string;

  namespace App {
    interface PageState {
      /** How many history steps lead back to the list, see show() in selection.svelte.ts. */
      depth?: number;
    }
  }
}

export {};
