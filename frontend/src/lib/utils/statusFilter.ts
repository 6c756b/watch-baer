/** Show status groups behind FilterBar's All / Ongoing / Ended toggle (TMDB status, used on the Watchlist). */
export type StatusMode = "all" | "ongoing" | "ended";

const statusesByMode: Record<Exclude<StatusMode, "all">, string[]> = {
  ongoing: ["returning series", "in production"],
  ended: ["ended", "canceled"],
};

export const statusModes: { mode: StatusMode; key: string }[] = [
  { mode: "all", key: "filter.all" },
  { mode: "ongoing", key: "filter.ongoing" },
  { mode: "ended", key: "filter.ended" },
];

/** Which toggle button matches the current filter -- null for a custom status selection
 *  (e.g. from an old URL), so no button lights up instead of a misleading one. */
export function statusModeOf(statuses: string[] | undefined): StatusMode | null {
  if (!statuses?.length) return "all";
  for (const [mode, group] of Object.entries(statusesByMode)) {
    if (statuses.length === group.length && group.every((s) => statuses.includes(s))) {
      return mode as StatusMode;
    }
  }
  return null;
}

export function statusesFor(mode: StatusMode): string[] | undefined {
  return mode === "all" ? undefined : statusesByMode[mode];
}
