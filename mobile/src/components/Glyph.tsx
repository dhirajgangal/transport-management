import Svg, { Path } from 'react-native-svg';

const paths = {
  back: 'M15 5l-7 7 7 7',
  forward: 'M9 5l7 7-7 7',
  down: 'M5 9l7 7 7-7',
  check: 'M5 12.5l4.5 4.5L19 7.5',
  close: 'M6 6l12 12M18 6L6 18',
  plus: 'M12 5v14M5 12h14',
  info: 'M12 11v6M12 7.2v.1M12 3a9 9 0 100 18 9 9 0 000-18z',
  warning: 'M12 4l9 16H3zM12 10v4.5M12 17.4v.1',
  offline: 'M3 9a14 14 0 0118 0M6 12.5a9.5 9.5 0 0112 0M9.2 16a5 5 0 015.6 0M12 19.5v.1M4 4l16 16',
  sync: 'M20 11a8 8 0 00-14-4M4 4v4h4M4 13a8 8 0 0014 4M20 20v-4h-4',
  calendar: 'M5 7a2 2 0 012-2h10a2 2 0 012 2v11a2 2 0 01-2 2H7a2 2 0 01-2-2zM5 10h14M9 3v4M15 3v4',
} as const;

export type GlyphName = keyof typeof paths;

/** Line glyphs for navigation and selection. They are decoration: the control carries the label. */
export function Glyph({ name, color, size = 20 }: { name: GlyphName; color: string; size?: number }) {
  return (
    <Svg width={size} height={size} viewBox="0 0 24 24" accessible={false}>
      <Path d={paths[name]} stroke={color} strokeWidth={2.4} strokeLinecap="round" strokeLinejoin="round" fill="none" />
    </Svg>
  );
}
