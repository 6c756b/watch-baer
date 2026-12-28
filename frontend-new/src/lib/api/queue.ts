let queue: Promise<unknown> = Promise.resolve();

/** Sends one change after the other. The backend recalculates a show from scratch each time, and
 *  a later change must never overtake an earlier one. */
export function enqueue<T>(send: () => Promise<T>): Promise<T> {
  const sent = queue.then(send);
  queue = sent.catch(() => undefined);
  return sent;
}
