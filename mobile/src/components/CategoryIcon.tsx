import Svg, { Path } from 'react-native-svg';

/** 24×24 line drawings, one per cost a driver meets on the road. */
const paths: Record<string, string> = {
  loading_labour: 'M4 13h16v8H4zM12 13V3M8 7l4-4 4 4',
  unloading_labour: 'M4 13h16v8H4zM12 3v10M8 9l4 4 4-4',
  entry_fee: 'M14 4h5v16h-5M3 12h11M10 8l4 4-4 4',
  gate_pass_fee: 'M5 21V9M5 11h16M9 11l3-4M14 11l3-4M3 21h6',
  pan_mava: 'M5 19C5 9 11 5 20 4c0 10-5 15-15 15zM5 19l9-9',
  greasing: 'M12 3s6 7 6 11a6 6 0 01-12 0c0-4 6-11 6-11z',
  ticket_fare: 'M3 7h18v3a2 2 0 000 4v3H3v-3a2 2 0 000-4zM14 7v10',
  roadside_garage: 'M14.5 4a5 5 0 00-4.8 6.4L4 16.1l3.9 3.9 5.7-5.7A5 5 0 0020 9.5l-3.2 3.2-3.5-.9-.9-3.5L15.6 5z',
  toll: 'M4 21V6h5v15M9 10h12M13 10l2-3M18 10l2-3',
  parking: 'M8 20V4h5a5 5 0 010 10H8',
  food: 'M7 3v7a2 2 0 002 2v9M11 3v7a2 2 0 01-2 2M17 21V3c-2 1-3 4-3 8h3',
  weighbridge: 'M12 4v16M5 20h14M4 7h16M4 7l-2 6h6zM20 7l-3 6h6z',
  loading: 'M4 13h16v8H4zM12 13V3M8 7l4-4 4 4',
  unloading: 'M4 13h16v8H4zM12 3v10M8 9l4 4 4-4',
  hamali: 'M12 8a2.5 2.5 0 100-5 2.5 2.5 0 000 5zM8 21l2-7-2-4 4-1 4 1-2 4 2 7M6 9h12',
};
const OTHER = 'M5 12h.01M12 12h.01M19 12h.01M4 5h16v14H4z';

export function CategoryIcon({ code, color, size = 30 }: { code?: string; color: string; size?: number }) {
  return (
    <Svg width={size} height={size} viewBox="0 0 24 24" accessible={false}>
      <Path d={paths[code ?? ''] ?? OTHER} stroke={color} strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" fill="none" />
    </Svg>
  );
}
