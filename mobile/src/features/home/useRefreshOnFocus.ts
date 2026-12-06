import { useCallback, useEffect, useRef } from 'react';
import { useFocusEffect } from 'expo-router';

/** Tabs stay mounted, so coming back after saving an entry reads the figures again. */
export function useRefreshOnFocus(refresh: () => void) {
  const latest = useRef(refresh);
  useEffect(() => {
    latest.current = refresh;
  });
  const seen = useRef(false);
  useFocusEffect(
    useCallback(() => {
      // The first focus is the mount, which the queries already cover.
      if (seen.current) {
        latest.current();
      }
      seen.current = true;
    }, []),
  );
}
