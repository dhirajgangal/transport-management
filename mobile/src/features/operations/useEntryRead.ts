import { useCallback, useId, useRef, useState } from 'react';
import { AppState } from 'react-native';
import { useFocusEffect } from 'expo-router';
import { useQueryClient } from '@tanstack/react-query';

/** Keep entry payloads only for one focused, foreground authorization check. */
export function useEntryRead(allowed: boolean, userId: number | null, companyId: number | null, role: string, resource: string, id?: number) {
  const client = useQueryClient();
  const screen = useId();
  const generation = useRef(0);
  const [visit, setVisit] = useState<number | null>(null);

  useFocusEffect(useCallback(() => {
    function leave() {
      setVisit(null);
      client.removeQueries({ predicate: query => query.meta?.entryScreen === screen });
    }
    function enter() {
      if (allowed) setVisit(++generation.current);
    }
    if (AppState.currentState === 'active') enter();
    const listener = AppState.addEventListener('change', state => {
      if (state === 'active') enter();
      else leave();
    });
    return () => {
      listener.remove();
      leave();
    };
  }, [allowed, client, screen]));

  return {
    queryKey: ['tenant', userId, companyId, resource, role, id, screen, visit],
    enabled: allowed && visit !== null,
    gcTime: 0,
    meta: { entryScreen: screen },
  };
}
