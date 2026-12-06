import type { ReactNode } from 'react';
import { Circle, Ellipse, G, Path, Rect } from 'react-native-svg';

import type { ArtPalette } from '@/components/art/palette';

/** Building blocks drawn on a 320 x 200 stage. `url(#brand)`, `url(#warm)` and `url(#paper)` are its gradients. */
type P = { c: ArtPalette; x?: number; y?: number; s?: number };

export function At({ x = 0, y = 0, s = 1, children }: { x?: number; y?: number; s?: number; children: ReactNode }) {
  return <G transform={`translate(${x} ${y}) scale(${s})`}>{children}</G>;
}

const Shadow = ({ c, cx, cy, rx }: { c: ArtPalette; cx: number; cy: number; rx: number }) => (
  <Ellipse cx={cx} cy={cy} rx={rx} ry={rx / 12} fill={c.tyre} opacity={0.16} />
);

const Wheel = ({ c, cx, cy }: { c: ArtPalette; cx: number; cy: number }) => (
  <G>
    <Circle cx={cx} cy={cy} r={11.5} fill={c.tyre} />
    <Circle cx={cx} cy={cy} r={6.4} fill={c.paperShade} />
    <Path d={`M${cx - 5} ${cy}h10M${cx} ${cy - 5}v10`} stroke={c.line} strokeWidth={1.6} />
    <Circle cx={cx} cy={cy} r={2.4} fill={c.ink} />
  </G>
);

/** 150 x 78, wheels on y = 66. */
export function Truck({ c, x, y, s, cargo = 'url(#brand)' }: P & { cargo?: string }) {
  return (
    <At x={x} y={y} s={s}>
      <Shadow c={c} cx={76} cy={77} rx={80} />
      <Rect x={0} y={0} width={97} height={59} rx={5} fill={cargo} />
      <Path d="M5 2.5h87" stroke={c.white} strokeOpacity={0.45} strokeWidth={2.5} strokeLinecap="round" />
      <Path d="M16 8v33M32 8v33M48 8v33M64 8v33M80 8v33" stroke={c.ink} strokeOpacity={0.14} strokeWidth={2} />
      <Rect x={0} y={46} width={97} height={13} fill={c.ink} opacity={0.18} />
      <Path d="M0 45h97" stroke={c.cyan} strokeWidth={3.5} />
      <Rect x={1} y={49} width={4} height={8} rx={1.5} fill={c.red} />
      <Path d="M101 13h22c6 0 10 2 13 7l10 17c2 3 3 6 3 9v13c0 3-2 5-5 5h-43c-3 0-5-2-5-5V18c0-3 2-5 5-5z" fill="url(#warm)" />
      <Path d="M101 8h18c4 0 7 2 8 5h-28c0-3 0-5 2-5z" fill={c.amberDeep} />
      <Path d="M106 19h17c4 0 6 1 8 4l9 15c1 2 0 3-2 3h-32z" fill="url(#glass)" />
      <Path d="M112 21h7l-10 18h-1V28z" fill={c.white} opacity={0.28} />
      <Path d="M121 19v45" stroke={c.ink} strokeOpacity={0.22} strokeWidth={1.4} />
      <Path d="M108 46h8" stroke={c.white} strokeOpacity={0.85} strokeWidth={2.4} strokeLinecap="round" />
      <Path d="M142 32h5v11" fill="none" stroke={c.tyre} strokeWidth={2.4} strokeLinecap="round" />
      <Path d="M143 49h6v7h-6z" fill={c.white} />
      <Rect x={134} y={59} width={17} height={7} rx={2.5} fill={c.tyre} />
      <Rect x={3} y={59} width={134} height={5} rx={2} fill={c.tyre} />
      <Path d="M6 66a15 15 0 0 1 28 0M32 66a15 15 0 0 1 28 0M112 66a15 15 0 0 1 28 0" fill="none" stroke={c.tyre} strokeWidth={3} />
      <Wheel c={c} cx={20} cy={66} />
      <Wheel c={c} cx={46} cy={66} />
      <Wheel c={c} cx={126} cy={66} />
    </At>
  );
}

/** Head, shoulders and arms to the waist, 70 x 96, in adult proportions. */
export function Person({ c, x, y, s, shirt, cap, beard }: P & { shirt?: string; cap?: string; beard?: boolean }) {
  const top = shirt ?? 'url(#brand)';
  return (
    <At x={x} y={y} s={s}>
      <Path d="M29 34h12v16c-3 4-9 4-12 0z" fill={c.skinDeep} />
      <Path d="M28 45c-13 3-21 7-23 17L0 96h70l-5-34c-2-10-10-14-23-17l-7 9z" fill={top} />
      <Path d="M14 66l-3 30M56 66l3 30" stroke={c.ink} strokeOpacity={0.24} strokeWidth={2} strokeLinecap="round" />
      <Path d="M35 54l17-8c9 3 13 8 13 16l5 34H48z" fill={c.ink} opacity={0.12} />
      <Path d="M28 45l7 9-7 5-4-11zM42 45l-7 9 7 5 4-11z" fill={c.white} />
      <Path d="M35 56v38" stroke={c.white} strokeOpacity={0.5} strokeWidth={1.4} />
      <Rect x={44} y={66} width={11} height={7} rx={1.5} fill={c.white} opacity={0.55} />
      <Circle cx={21.5} cy={25} r={3} fill={c.skinDeep} />
      <Circle cx={48.5} cy={25} r={3} fill={c.skinDeep} />
      <Path d="M22 20c0-10 6-15 13-15s13 5 13 15v6c0 9-7 16-13 16s-13-7-13-16z" fill={c.skin} />
      <Path d="M35 5c7 0 13 5 13 15v6c0 9-7 16-13 16 5-5 7-12 7-18z" fill={c.skinDeep} opacity={0.35} />
      {beard ? <Path d="M22 26c1 12 7 17 13 17s12-5 13-17c-3 6-5 6-8 5-3 3-7 3-10 0-3 1-5 1-8-5z" fill={c.hair} /> : null}
      <Path d="M27 22h5M38 22h5" stroke={c.hair} strokeWidth={1.4} strokeLinecap="round" />
      <Circle cx={29.5} cy={25.5} r={1.4} fill={c.hair} />
      <Circle cx={40.5} cy={25.5} r={1.4} fill={c.hair} />
      <Path d="M31 34c2.5 2 5.5 2 8 0" fill="none" stroke={beard ? c.white : c.skinDeep} strokeWidth={1.4} strokeLinecap="round" />
      {cap ? (
        <G>
          <Path d="M21 17c0-19 28-19 28 0z" fill={cap} />
          <Rect x={20} y={14.5} width={30} height={5} rx={2} fill={c.ink} opacity={0.35} />
          <Path d="M34 15h19c2 1 2 4-1 4H34z" fill={cap} />
          <Circle cx={35} cy={9} r={2.6} fill={c.amber} />
        </G>
      ) : (
        <Path d="M21 25C17 6 27 1 37 2c10 0 15 8 11 23-1-7-3-10-6-12-5 4-12 5-18 4-2 2-3 4-3 8z" fill={c.hair} />
      )}
    </At>
  );
}

/** A sheet with lines, 70 x 90. */
export function Doc({ c, x, y, s, accent }: P & { accent?: string }) {
  return (
    <At x={x} y={y} s={s}>
      <Rect x={4} y={5} width={70} height={90} rx={9} fill={c.tyre} opacity={0.14} />
      <Rect width={70} height={90} rx={9} fill="url(#paper)" />
      <Rect x={11} y={13} width={30} height={8} rx={4} fill={accent ?? c.blue} />
      <Path d="M12 34h46M12 47h46M12 60h32" stroke={c.line} strokeWidth={5} strokeLinecap="round" />
      <Rect x={40} y={71} width={20} height={8} rx={4} fill={c.green} />
    </At>
  );
}

/** A coin with the rupee sign drawn as a path, radius 18. */
export function Coin({ c, x, y, s }: P) {
  return (
    <At x={x} y={y} s={s}>
      <Circle r={18} fill="url(#warm)" />
      <Circle r={13} fill="none" stroke={c.white} strokeOpacity={0.45} strokeWidth={2} />
      <Path d="M-6-8H6M-6-3H6M-3-8c8 0 8 10 0 10h-3l9 8" fill="none" stroke={c.white} strokeWidth={2.6} strokeLinecap="round" strokeLinejoin="round" />
    </At>
  );
}

export function Coins({ c, x, y, s }: P) {
  return (
    <At x={x} y={y} s={s}>
      {[0, 1, 2, 3].map((i) => (
        <G key={i}>
          <Rect x={0} y={-i * 11} width={40} height={10} rx={5} fill={c.amberDeep} />
          <Rect x={0} y={-i * 11 - 2} width={40} height={8} rx={4} fill={c.amber} />
        </G>
      ))}
    </At>
  );
}

/** Map pin, tip at (0, 0). */
export function Pin({ c, x, y, s, color }: P & { color?: string }) {
  return (
    <At x={x} y={y} s={s}>
      <Path d="M0 0C-9-11-18-20-18-31a18 18 0 0 1 36 0C18-20 9-11 0 0z" fill={color ?? 'url(#warm)'} />
      <Circle cy={-31} r={7} fill={c.white} />
    </At>
  );
}

/** A round badge, radius 20, with a tick, plus, cross or exclamation. */
export function Badge({ c, x, y, s, mark = 'tick', color }: P & { mark?: 'tick' | 'plus' | 'cross' | 'bang'; color?: string }) {
  const d = { tick: 'M-9 0l6 7 12-13', plus: 'M-9 0H9M0-9V9', cross: 'M-7-7L7 7M7-7L-7 7', bang: 'M0-9V2M0 9v.1' }[mark];
  return (
    <At x={x} y={y} s={s}>
      <Circle r={22} fill={c.paper} />
      <Circle r={17} fill={color ?? c.greenDeep} />
      <Path d={d} fill="none" stroke={c.white} strokeWidth={4.5} strokeLinecap="round" strokeLinejoin="round" />
    </At>
  );
}

/** A screen card with rising bars, 96 x 74. */
export function Chart({ c, x, y, s }: P) {
  return (
    <At x={x} y={y} s={s}>
      <Rect x={4} y={5} width={96} height={74} rx={10} fill={c.tyre} opacity={0.14} />
      <Rect width={96} height={74} rx={10} fill="url(#paper)" />
      <Rect x={14} y={44} width={13} height={18} rx={3} fill={c.line} />
      <Rect x={34} y={34} width={13} height={28} rx={3} fill={c.cyan} />
      <Rect x={54} y={39} width={13} height={23} rx={3} fill={c.line} />
      <Rect x={74} y={20} width={13} height={42} rx={3} fill="url(#brand)" />
      <Path d="M14 30l22-12 20 6 28-16" fill="none" stroke={c.greenDeep} strokeWidth={3.5} strokeLinecap="round" strokeLinejoin="round" />
    </At>
  );
}

/** Fuel pump, 62 x 96. */
export function Pump({ c, x, y, s }: P) {
  return (
    <At x={x} y={y} s={s}>
      <Shadow c={c} cx={27} cy={96} rx={36} />
      <Rect width={46} height={90} rx={9} fill="url(#brand)" />
      <Rect x={8} y={10} width={30} height={24} rx={5} fill="url(#paper)" />
      <Path d="M14 18h18M14 26h11" stroke={c.blue} strokeWidth={3.5} strokeLinecap="round" />
      <Path d="M23 46c7 9 10 14 10 19a10 10 0 0 1-20 0c0-5 3-10 10-19z" fill={c.amber} />
      <Rect x={-5} y={88} width={56} height={8} rx={4} fill={c.tyre} />
      <Path d="M46 40h7c4 0 6 3 6 7v24a7 7 0 0 0 13 0V32L60 18" fill="none" stroke={c.tyre} strokeWidth={5} strokeLinecap="round" />
    </At>
  );
}

/** Office or depot, 110 x 96. */
export function Building({ c, x, y, s }: P) {
  return (
    <At x={x} y={y} s={s}>
      <Shadow c={c} cx={55} cy={96} rx={66} />
      <Rect x={10} y={24} width={90} height={72} rx={4} fill="url(#paper)" />
      <Rect x={78} y={28} width={22} height={68} fill={c.ink} opacity={0.07} />
      <Rect x={10} y={28} width={90} height={5} fill={c.ink} opacity={0.14} />
      <Path d="M4 96h102" stroke={c.line} strokeWidth={3} strokeLinecap="round" />
      <Path d="M2 28L55 0l53 28z" fill="url(#brand)" />
      {[22, 47, 72].map((wx) => <Rect key={wx} x={wx} y={38} width={17} height={14} rx={3} fill="url(#glass)" />)}
      <Rect x={22} y={62} width={17} height={14} rx={3} fill={c.line} />
      <Rect x={72} y={62} width={17} height={14} rx={3} fill={c.line} />
      <Rect x={45} y={62} width={21} height={34} rx={4} fill="url(#warm)" />
    </At>
  );
}

/** Payment or tag card, 100 x 64. */
export function Card({ c, x, y, s, fill }: P & { fill?: string }) {
  return (
    <At x={x} y={y} s={s}>
      <Rect x={4} y={6} width={100} height={64} rx={10} fill={c.tyre} opacity={0.16} />
      <Rect width={100} height={64} rx={10} fill={fill ?? 'url(#brand)'} />
      <Rect x={11} y={14} width={18} height={14} rx={4} fill={c.amber} />
      <Path d="M12 44h46M12 53h28" stroke={c.white} strokeOpacity={0.85} strokeWidth={4} strokeLinecap="round" />
      <Path d="M76 15c7 6 7 14 0 20M84 10c11 9 11 21 0 30" fill="none" stroke={c.white} strokeOpacity={0.6} strokeWidth={3} strokeLinecap="round" />
    </At>
  );
}

/** Phone showing a route, 56 x 100. */
export function Phone({ c, x, y, s }: P) {
  return (
    <At x={x} y={y} s={s}>
      <Rect width={56} height={100} rx={11} fill={c.tyre} />
      <Rect x={4} y={7} width={48} height={86} rx={7} fill="url(#paper)" />
      <Path d="M14 76c24-6-6-26 26-46" fill="none" stroke={c.blue} strokeWidth={3.5} strokeDasharray="1 8" strokeLinecap="round" />
      <Circle cx={14} cy={76} r={5} fill={c.greenDeep} />
      <Pin c={c} x={40} y={30} s={0.5} />
    </At>
  );
}

export function Shield({ c, x, y, s }: P) {
  return (
    <At x={x} y={y} s={s}>
      <Path d="M0-34l30 11v19C30 15 17 28 0 36-17 28-30 15-30-4v-19z" fill="url(#brand)" />
      <Path d="M-12 0l8 9 16-18" fill="none" stroke={c.white} strokeWidth={6} strokeLinecap="round" strokeLinejoin="round" />
    </At>
  );
}

/** Speech bubble, 56 x 40, with a few abstract strokes: never words. */
export function Bubble({ c, x, y, s, fill, glyph }: P & { fill?: string; glyph: string }) {
  return (
    <At x={x} y={y} s={s}>
      <Path d="M10 0h36c6 0 10 4 10 10v16c0 6-4 10-10 10H24l-12 10 2-10h-4C4 36 0 32 0 26V10C0 4 4 0 10 0z" fill={fill ?? 'url(#paper)'} />
      <Path d={glyph} fill="none" stroke={fill ? c.white : c.blue} strokeWidth={3.5} strokeLinecap="round" strokeLinejoin="round" />
    </At>
  );
}

export function Lock({ c, x, y, s }: P) {
  return (
    <At x={x} y={y} s={s}>
      <Path d="M14 34V22c0-27 40-27 40 0v12" fill="none" stroke={c.tyre} strokeWidth={9} />
      <Rect width={68} height={54} y={30} rx={12} fill="url(#brand)" />
      <Circle cx={34} cy={52} r={8} fill={c.white} />
      <Path d="M34 56v14" stroke={c.white} strokeWidth={6} strokeLinecap="round" />
    </At>
  );
}

export function Gauge({ c, x, y, s }: P) {
  return (
    <At x={x} y={y} s={s}>
      <Circle r={40} fill="url(#paper)" />
      <Path d="M-27 15a31 31 0 1 1 54 0" fill="none" stroke={c.line} strokeWidth={8} strokeLinecap="round" />
      <Path d="M-27 15a31 31 0 0 1 11-42" fill="none" stroke={c.green} strokeWidth={8} strokeLinecap="round" />
      <Path d="M0 0l17-17" stroke={c.red} strokeWidth={5} strokeLinecap="round" />
      <Circle r={6} fill={c.ink} />
      <Rect x={-15} y={18} width={30} height={9} rx={3} fill={c.ink} />
    </At>
  );
}
