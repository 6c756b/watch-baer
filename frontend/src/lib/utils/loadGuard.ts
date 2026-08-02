// Guards against out-of-order async responses: next() invalidates any token handed
// out before it, so a slower, earlier fetch can detect -- once it resolves -- that a
// newer one has since superseded it, and skip committing stale data over fresh data.
export function createLoadGuard() {
  let current = 0;
  return {
    next: () => ++current,
    isCurrent: (token: number) => token === current,
  };
}
