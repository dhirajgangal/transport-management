let listener: (() => void) | null = null;

/** The signed-in stack registers here, so the API layer needs no navigation import. */
export function onPeriodLocked(next: () => void): () => void {
  listener = next;
  return () => {
    if (listener === next) listener = null;
  };
}

export function reportPeriodLocked(): void {
  listener?.();
}
