const VISIBLE_MS = 7000;

type Toast = { message: string; undo?: () => void };

export const toast = $state<{ current: Toast | null }>({ current: null });
let timer: ReturnType<typeof setTimeout>;

export function showToast(message: string, undo?: () => void): void {
  toast.current = { message, undo };
  resumeToast();
}

export function hideToast(): void {
  clearTimeout(timer);
  toast.current = null;
}

/** Nobody should have to hurry: the message stays while the pointer or the focus is on it. */
export const holdToast = (): void => clearTimeout(timer);

export function resumeToast(): void {
  clearTimeout(timer);
  timer = setTimeout(hideToast, VISIBLE_MS);
}
