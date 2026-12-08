import { createContext, useCallback, useContext, useEffect, useRef, type ComponentRef } from 'react';
import type { NativeScrollEvent, NativeSyntheticEvent, ScrollView, View } from 'react-native';

type Field = ComponentRef<typeof View>;

/** A scrolling form lets a refused field ask to be brought into view. */
export const RevealContext = createContext<((node: Field) => void) | null>(null);

export function useRevealError(error: string | undefined) {
  const reveal = useContext(RevealContext);
  const node = useRef<Field>(null);
  const refused = Boolean(error);
  useEffect(() => {
    if (refused && reveal && node.current) reveal(node.current);
  }, [refused, reveal]);
  return node;
}

type Measurable = { measureInWindow?: (done: (x: number, y: number, width: number, height: number) => void) => void };

const measure = (node: Measurable) => new Promise<{ y: number; height: number } | null>((done) => {
  if (!node.measureInWindow) done(null);
  else node.measureInWindow((_x, y, _width, height) => done({ y, height }));
});

/** For the scroll view that holds a form: of the fields refused together, the highest is shown. */
export function useRevealScroll() {
  const scroll = useRef<ComponentRef<typeof ScrollView>>(null);
  const offset = useRef(0);
  const waiting = useRef<Field[]>([]);
  const reveal = useCallback((node: Field) => {
    waiting.current.push(node);
    if (waiting.current.length > 1) return;
    // After layout, so a step or section that has just opened is measured where it is.
    setTimeout(async () => {
      const nodes = waiting.current.splice(0);
      const frame = scroll.current?.getNativeScrollRef?.() as Measurable | null | undefined;
      if (!frame) return;
      const [area, ...fields] = await Promise.all([measure(frame), ...nodes.map((item) => measure(item as unknown as Measurable))]);
      const first = fields.filter((field) => field !== null).sort((a, b) => a.y - b.y)[0];
      if (!area || !first) return;
      if (first.y >= area.y && first.y + first.height <= area.y + area.height) return;
      scroll.current?.scrollTo({ y: Math.max(0, offset.current + first.y - area.y - 12), animated: true });
    }, 120);
  }, []);
  const onScroll = useCallback((event: NativeSyntheticEvent<NativeScrollEvent>) => {
    offset.current = event.nativeEvent.contentOffset.y;
  }, []);
  return { scroll, reveal, onScroll };
}
