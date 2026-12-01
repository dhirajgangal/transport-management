import { useCallback, useRef } from 'react';

/** Blocks a second tap that lands before the button has re-rendered as busy. */
export function useSendOnce(): (send: (done: () => void) => void) => void {
  const sending = useRef(false);
  return useCallback((send) => {
    if (sending.current) {
      return;
    }
    sending.current = true;
    send(() => { sending.current = false; });
  }, []);
}
