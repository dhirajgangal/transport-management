let listener: (() => void) | null = null;

/** The signed-in stack registers here to re-read the plan when the server refuses a feature. */
export function onFeatureRefused(next: () => void): () => void {
  listener = next;
  return () => {
    if (listener === next) listener = null;
  };
}

export function reportFeatureRefused(): void {
  listener?.();
}
