import { memo } from 'react';
import { View } from 'react-native';
import Svg, { Circle, G, Path, Rect } from 'react-native-svg';

import { artPalette } from '@/components/art/palette';
import { useTheme } from '@/theme/ThemeProvider';

export type Spot = 'trip' | 'diesel' | 'expense' | 'receipt' | 'vehicles' | 'route' | 'income' | 'result' | 'owner' | 'officeStaff' | 'driver';

/** Small colour drawings for tiles, summary cards and role choices, on a 48 x 48 grid. */
export const SpotArt = memo(function SpotArt({ name, size = 40 }: { name: Spot; size?: number }) {
  const { scheme } = useTheme();
  const c = artPalette[scheme];
  const white = { fill: 'none', stroke: c.white, strokeWidth: 3, strokeLinecap: 'round' as const, strokeLinejoin: 'round' as const };
  const lorry = (x: number, y: number) => (
    <G transform={`translate(${x} ${y})`}>
      <Rect width={22} height={16} rx={3} fill={c.blue} />
      <Path d="M24 4h7l6 8v6H24z" fill={c.amberDeep} />
      <Circle cx={7} cy={18} r={4} fill={c.tyre} />
      <Circle cx={30} cy={18} r={4} fill={c.tyre} />
    </G>
  );
  const person = (shirt: string, cap?: string) => (
    <G>
      <Path d="M8 44c0-22 32-22 32 0z" fill={shirt} />
      <Circle cx={24} cy={17} r={10} fill={c.skin} />
      <Path d={cap ? 'M13 15c0-14 22-14 22 0h2v3H13z' : 'M14 18C10 2 38 2 34 15c-7 1-12-2-14-5-1 4-3 6-6 8z'} fill={cap ?? c.hair} />
    </G>
  );
  const art = {
    trip: <G><Path d="M6 16c8-14 18 2 28-8" fill="none" stroke={c.cyan} strokeWidth={2.5} strokeDasharray="1 5" strokeLinecap="round" /><Circle cx={38} cy={8} r={4} fill={c.amber} />{lorry(5, 20)}</G>,
    diesel: <G><Rect x={9} y={7} width={22} height={35} rx={5} fill={c.blue} /><Rect x={13} y={12} width={14} height={9} rx={2} fill={c.paper} /><Path d="M20 25c5 6 5 11 0 11s-5-5 0-11z" fill={c.amber} /><Path d="M31 19h5v15a3 3 0 0 0 6 0V16l-6-6" fill="none" stroke={c.cyan} strokeWidth={3} strokeLinecap="round" /></G>,
    expense: <G><Path d="M10 5h26v38l-4-3-5 3-4-3-4 3-5-3-4 3z" fill={c.blue} /><Path d="M16 14h14M16 21h14M16 28h8" {...white} /><Circle cx={35} cy={34} r={9} fill={c.amberDeep} /><Path d="M31 34h8" {...white} /></G>,
    receipt: <G><Rect x={5} y={13} width={34} height={25} rx={6} fill={c.blue} /><Rect x={27} y={20} width={14} height={11} rx={4} fill={c.blueDeep} /><Circle cx={32} cy={25.5} r={2.4} fill={c.amber} /><Circle cx={18} cy={12} r={9} fill={c.greenDeep} /><Path d="M18 8v8M14 12l4 4 4-4" {...white} strokeWidth={2.4} /></G>,
    vehicles: <G><G opacity={0.55}>{lorry(10, 8)}</G>{lorry(3, 21)}</G>,
    route: <G><Path d="M10 38c22-2-6-18 26-24" fill="none" stroke={c.blue} strokeWidth={3.5} strokeDasharray="1 7" strokeLinecap="round" /><Circle cx={10} cy={38} r={5} fill={c.greenDeep} /><Path d="M37 24c-4-5-8-8-8-13a8 8 0 0 1 16 0c0 5-4 8-8 13z" fill={c.amberDeep} /><Circle cx={37} cy={11} r={3} fill={c.white} /></G>,
    income: <G><Rect x={6} y={30} width={22} height={7} rx={3.5} fill={c.amberDeep} /><Rect x={6} y={22} width={22} height={7} rx={3.5} fill={c.amber} /><Rect x={6} y={38} width={22} height={7} rx={3.5} fill={c.amber} /><Circle cx={33} cy={17} r={12} fill={c.greenDeep} /><Path d="M33 23V12M28 16l5-5 5 5" {...white} /></G>,
    result: <G><Rect x={7} y={26} width={8} height={16} rx={2} fill={c.cyan} /><Rect x={20} y={18} width={8} height={24} rx={2} fill={c.blueLight} /><Rect x={33} y={8} width={8} height={34} rx={2} fill={c.blue} /></G>,
    owner: <G>{person(c.blue)}<Rect x={30} y={28} width={14} height={14} rx={2} fill={c.amberDeep} /><Path d="M34 33h.1M40 33h.1M34 38h.1M40 38h.1" {...white} /></G>,
    officeStaff: <G>{person(c.greenDeep)}<Rect x={29} y={28} width={15} height={11} rx={2} fill={c.tyre} /><Rect x={31} y={30} width={11} height={7} fill={c.cyan} /></G>,
    driver: <G>{person(c.amberDeep, c.blueDeep)}<Circle cx={35} cy={36} r={8} fill={c.paper} stroke={c.tyre} strokeWidth={3} /><Path d="M28 36h14M35 36v8" stroke={c.tyre} strokeWidth={2.5} /></G>,
  } satisfies Record<Spot, React.ReactNode>;
  return (
    <View testID={`spot-${name}`} accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
      <Svg width={size} height={size} viewBox="0 0 48 48">{art[name]}</Svg>
    </View>
  );
});
