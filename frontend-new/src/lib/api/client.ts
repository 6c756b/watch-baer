import { resolve } from "$app/paths";

/** The backend lives next to the app, in the api/ folder. The dev server proxies it. */
const BASE = `${resolve("/")}api`;

export class ApiError extends Error {
  /** `code` is the backend's stable, language-neutral error code, "" if there was none. */
  constructor(
    readonly status: number,
    readonly code: string,
  ) {
    super(code || `HTTP ${status}`);
  }
}

async function request<T>(method: string, path: string, data?: unknown): Promise<T> {
  const response = await fetch(BASE + path, {
    method,
    credentials: "same-origin",
    headers: data === undefined ? undefined : { "Content-Type": "application/json" },
    body: data === undefined ? undefined : JSON.stringify(data),
  });
  if (!response.ok) {
    const body = await response.json().catch(() => null);
    throw new ApiError(response.status, body?.error ?? "");
  }
  return response.status === 204 ? (undefined as T) : response.json();
}

export const api = {
  get: <T>(path: string) => request<T>("GET", path),
  post: <T>(path: string, data?: unknown) => request<T>("POST", path, data),
  del: <T>(path: string) => request<T>("DELETE", path),
};
