import type { ReactNode } from 'react';
import { Circle, G, Path, Rect } from 'react-native-svg';

import type { ArtPalette } from '@/components/art/palette';
import { At, Badge, Bubble, Building, Card, Chart, Coin, Coins, Doc, Gauge, Lock, Person, Phone, Pin, Pump, Shield, Truck } from '@/components/art/parts';

const stroke = { fill: 'none', strokeLinecap: 'round' as const, strokeLinejoin: 'round' as const };

const road = (c: ArtPalette) => (
  <G>
    <Rect x={20} y={183} width={280} height={12} rx={7} fill={c.road} />
    <Path d="M42 189h236" stroke={c.white} strokeWidth={2.5} strokeDasharray="16 14" strokeLinecap="round" />
  </G>
);
const route = (c: ArtPalette, d: string) => <Path d={d} {...stroke} stroke={c.blue} strokeWidth={3.5} strokeDasharray="1 10" />;
const wallet = (c: ArtPalette, x: number, y: number) => (
  <At x={x} y={y}>
    <Rect width={108} height={76} rx={14} fill="url(#brand)" />
    <Rect x={62} y={24} width={52} height={30} rx={9} fill={c.blueDeep} />
    <Circle cx={76} cy={39} r={6} fill={c.amber} />
  </At>
);
const bank = (c: ArtPalette, x: number, y: number) => (
  <At x={x} y={y}>
    <Path d="M0 30L52 0l52 30z" fill="url(#brand)" />
    {[10, 34, 58, 82].map((i) => <Rect key={i} x={i} y={36} width={12} height={48} rx={4} fill="url(#paper)" />)}
    <Rect x={0} y={86} width={104} height={10} rx={4} fill={c.tyre} />
    <Rect x={2} y={29} width={100} height={7} rx={3} fill={c.paperShade} />
  </At>
);

/** Every drawing in the app, one per subject. No words, so all three languages share them. */
export const scenes = {
  splash: (c) => (<G>{route(c, 'M40 82C90 30 150 100 210 52s60-18 70-28')}<Pin c={c} x={282} y={52} /><Truck c={c} x={188} y={118} s={0.62} cargo="url(#warm)" /><Truck c={c} x={48} y={82} s={1.2} />{road(c)}</G>),
  welcome: (c) => (<G><Building c={c} x={30} y={62} s={1.12} /><Building c={c} x={200} y={92} s={0.82} /><Truck c={c} x={100} y={108} />{road(c)}<Badge c={c} x={254} y={52} mark="plus" color={c.blue} /></G>),
  language: (c) => (<G><Circle cx={160} cy={106} r={62} fill="url(#brand)" /><Path d="M98 106h124M160 44c-40 34-40 90 0 124M160 44c40 34 40 90 0 124M110 70c26 16 74 16 100 0M110 142c26-16 74-16 100 0" {...stroke} stroke={c.white} strokeOpacity={0.5} strokeWidth={2.5} /><Bubble c={c} x={40} y={44} s={1.15} glyph="M14 13h28M14 23h18" /><Bubble c={c} x={218} y={36} s={1.15} fill="url(#warm)" glyph="M15 18h.1M28 18h.1M41 18h.1" /><Bubble c={c} x={222} y={130} s={1.05} glyph="M14 13h18M14 23h28" /></G>),
  role: (c) => (<G><Person c={c} x={44} y={78} s={1.02} shirt="url(#warm)" cap={c.amberDeep} beard /><Person c={c} x={206} y={78} s={1.02} shirt="url(#green)" /><Person c={c} x={114} y={52} s={1.32} /><Rect x={30} y={174} width={260} height={10} rx={5} fill={c.ground} /></G>),
  loginOwner: (c) => (<G><Building c={c} x={172} y={50} s={1.05} /><Truck c={c} x={186} y={132} s={0.62} /><Person c={c} x={62} y={62} s={1.28} beard /><Chart c={c} x={24} y={118} s={0.72} /></G>),
  loginDriver: (c) => (<G><Truck c={c} x={118} y={68} s={1.22} /><Person c={c} x={40} y={60} s={1.34} shirt="url(#warm)" cap={c.blueDeep} /><At x={78} y={160}><Circle r={24} {...stroke} stroke={c.tyre} strokeWidth={8} /><Path d="M-22 0h44M0 2v22" stroke={c.tyre} strokeWidth={6} /><Circle r={7} fill={c.cyan} /></At>{road(c)}</G>),
  loginStaff: (c) => (<G><Person c={c} x={74} y={52} s={1.25} shirt="url(#green)" /><Rect x={158} y={66} width={108} height={74} rx={9} fill={c.tyre} /><Rect x={164} y={72} width={96} height={62} rx={5} fill="url(#paper)" /><Path d="M174 86h40M174 100h74M174 114h58" stroke={c.line} strokeWidth={5} strokeLinecap="round" /><Rect x={200} y={140} width={24} height={26} fill={c.tyre} /><Rect x={40} y={164} width={240} height={12} rx={6} fill="url(#brand)" /><Doc c={c} x={38} y={110} s={0.6} /></G>),
  register: (c) => (<G><Building c={c} x={96} y={52} s={1.3} /><Doc c={c} x={36} y={92} accent={c.amberDeep} /><Badge c={c} x={246} y={70} s={1.2} mark="plus" color={c.blue} /><Truck c={c} x={214} y={136} s={0.54} /></G>),
  forgot: (c) => (<G><Lock c={c} x={96} y={62} s={1.25} /><At x={206} y={96}><Circle r={22} {...stroke} stroke="url(#warm)" strokeWidth={11} /><Path d="M16 16l40 40M38 38l11-11M50 50l10-10" {...stroke} stroke={c.amberDeep} strokeWidth={10} /></At></G>),
  reset: (c) => (<G><Lock c={c} x={110} y={62} s={1.25} /><Path d="M82 66a84 84 0 0 1 130-20M214 24v26h-26" {...stroke} stroke={c.cyan} strokeWidth={7} /><Badge c={c} x={216} y={142} s={1.15} /></G>),
  homeOwner: (c) => (<G><Chart c={c} x={30} y={50} s={1.15} /><Truck c={c} x={140} y={106} />{road(c)}<Coin c={c} x={236} y={64} s={1.3} /></G>),
  homeStaff: (c) => (<G><Doc c={c} x={46} y={62} s={1.2} /><Badge c={c} x={130} y={72} /><Truck c={c} x={140} y={106} />{road(c)}</G>),
  homeDriver: (c) => (<G>{route(c, 'M46 128c20-70 90 6 130-36s70-30 92-40')}<Pin c={c} x={46} y={132} s={0.8} color={c.greenDeep} /><Pin c={c} x={268} y={56} /><Truck c={c} x={92} y={106} />{road(c)}</G>),
  vehicles: (c) => (<G><Truck c={c} x={138} y={58} s={0.9} cargo={c.blueDeep} /><Truck c={c} x={22} y={92} s={0.9} cargo="url(#warm)" /><Truck c={c} x={140} y={108} />{road(c)}</G>),
  drivers: (c) => (<G><Person c={c} x={100} y={40} s={1.6} cap={c.blueDeep} beard /><Card c={c} x={196} y={102} s={0.9} fill={c.greenDeep} /><Badge c={c} x={80} y={150} /></G>),
  team: (c) => (<G><Person c={c} x={48} y={86} shirt="url(#green)" /><Person c={c} x={202} y={86} shirt="url(#warm)" cap={c.amberDeep} /><Person c={c} x={110} y={56} s={1.45} /><Badge c={c} x={236} y={60} mark="plus" color={c.blue} /></G>),
  trips: (c) => (<G>{route(c, 'M44 126C60 30 150 124 186 62s70-30 88-16')}<Pin c={c} x={44} y={134} color={c.greenDeep} /><Pin c={c} x={274} y={56} /><Truck c={c} x={96} y={108} />{road(c)}</G>),
  freight: (c) => (<G><Truck c={c} x={118} y={90} s={1.1} />{[[36, 130], [74, 130], [55, 92]].map(([x, y]) => (<At key={`${x}${y}`} x={x} y={y}><Rect width={36} height={36} rx={5} fill="url(#warm)" /><Path d="M18 0v36M0 12h36" stroke={c.white} strokeOpacity={0.55} strokeWidth={3} /></At>))}{road(c)}<Coin c={c} x={250} y={54} s={1.2} /></G>),
  diesel: (c) => (<G><Pump c={c} x={58} y={72} s={1.08} /><Truck c={c} x={146} y={106} />{road(c)}</G>),
  mileage: (c) => (<G><Gauge c={c} x={100} y={92} s={1.45} /><Truck c={c} x={158} y={108} s={0.9} />{road(c)}</G>),
  expenses: (c) => (<G><Doc c={c} x={72} y={44} s={1.35} accent={c.amberDeep} />{wallet(c, 150, 92)}<Coin c={c} x={232} y={66} s={1.15} /><Coin c={c} x={64} y={152} s={0.85} /></G>),
  settlement: (c) => (<G><Person c={c} x={34} y={70} s={1.1} shirt="url(#warm)" cap={c.amberDeep} /><Person c={c} x={208} y={70} s={1.1} /><Doc c={c} x={125} y={52} /><Badge c={c} x={160} y={150} s={1.1} /></G>),
  partyLedger: (c) => (<G><Building c={c} x={34} y={74} /><Doc c={c} x={168} y={46} s={1.35} /><Coin c={c} x={266} y={146} /></G>),
  pumpLedger: (c) => (<G><Pump c={c} x={62} y={70} s={1.1} /><Doc c={c} x={168} y={46} s={1.35} accent={c.amberDeep} /><Coin c={c} x={266} y={146} /></G>),
  driverLedger: (c) => (<G><Person c={c} x={44} y={70} s={1.3} shirt="url(#warm)" cap={c.blueDeep} /><Doc c={c} x={176} y={46} s={1.35} accent={c.greenDeep} /><Coin c={c} x={162} y={150} /></G>),
  accounting: (c) => (<G><Chart c={c} x={40} y={52} s={1.35} /><Doc c={c} x={196} y={72} s={1.1} /><Coins c={c} x={34} y={166} /><Coin c={c} x={188} y={58} s={1.15} /></G>),
  payments: (c) => (<G><Card c={c} x={50} y={56} s={1.45} />{wallet(c, 170, 104)}<Coin c={c} x={238} y={66} s={1.2} /><Badge c={c} x={86} y={162} /></G>),
  loans: (c) => (<G>{bank(c, 52, 66)}<Coins c={c} x={196} y={160} s={1.15} /><Coins c={c} x={246} y={160} /><Coin c={c} x={218} y={70} s={1.3} /></G>),
  cashCredit: (c) => (<G>{bank(c, 34, 66)}<Card c={c} x={168} y={88} s={1.15} fill="url(#warm)" /><Path d="M168 54c20-22 54-22 74 0M244 38v18h-18" {...stroke} stroke={c.greenDeep} strokeWidth={6} /></G>),
  fastag: (c) => (<G><Truck c={c} x={30} y={106} />{road(c)}<Rect x={232} y={66} width={14} height={108} rx={4} fill={c.tyre} /><Path d="M236 76L150 52" stroke="url(#warm)" strokeWidth={11} strokeLinecap="round" /><Path d="M222 72l-12-3M194 64l-12-3" stroke={c.white} strokeWidth={11} /><Card c={c} x={206} y={26} s={0.68} /></G>),
  partners: (c) => (<G><Person c={c} x={48} y={66} s={1.25} beard /><Person c={c} x={184} y={66} s={1.25} shirt="url(#green)" /><Coin c={c} x={160} y={70} s={1.5} /><Rect x={40} y={174} width={240} height={10} rx={5} fill={c.ground} /></G>),
  investments: (c) => (<G><Coins c={c} x={60} y={170} /><Coins c={c} x={112} y={170} s={1.3} /><Coins c={c} x={176} y={170} s={1.65} /><Path d="M54 110C110 104 150 90 232 48M204 44l30 2-8 28" {...stroke} stroke={c.greenDeep} strokeWidth={8} /><Coin c={c} x={78} y={66} s={1.3} /></G>),
  tracking: (c) => (<G><Path d="M30 150l80-24 90 26 90-30M62 70l64 20 58-34 96 30M110 126l16-36M200 152l-16-96" {...stroke} stroke={c.ground} strokeWidth={6} /><Phone c={c} x={190} y={62} s={1.15} /><Pin c={c} x={112} y={104} s={1.35} /><Truck c={c} x={36} y={120} s={0.72} /></G>),
  reports: (c) => (<G><Doc c={c} x={36} y={56} s={1.2} /><Chart c={c} x={130} y={44} s={1.4} /><At x={246} y={142}><Circle r={26} fill="url(#brand)" /><Path d="M0 0V-26A26 26 0 0 1 25 8z" fill={c.amber} /></At></G>),
  subscription: (c) => (<G><Card c={c} x={62} y={74} s={1.75} /><Path d="M196 70l-4-38 20 16 14-28 14 28 20-16-4 38z" fill="url(#warm)" /><Badge c={c} x={80} y={72} s={1.1} /></G>),
  notifications: (c) => (<G><Path d="M108 140c14-16 8-34 10-50 4-56 80-56 84 0 2 16-4 34 10 50z" fill="url(#brand)" /><Circle cx={160} cy={42} r={9} fill={c.blueDeep} /><Path d="M142 152a18 18 0 0 0 36 0z" fill={c.amberDeep} /><Path d="M86 74c-8 12-10 24-8 38M234 74c8 12 10 24 8 38" {...stroke} stroke={c.cyan} strokeWidth={7} /><Circle cx={204} cy={68} r={15} fill={c.red} /></G>),
  support: (c) => (<G><Person c={c} x={102} y={48} s={1.55} shirt="url(#green)" /><Path d="M122 90V78c0-52 70-52 70 0v12" {...stroke} stroke={c.tyre} strokeWidth={7} /><Rect x={114} y={82} width={16} height={28} rx={7} fill="url(#warm)" /><Rect x={184} y={82} width={16} height={28} rx={7} fill="url(#warm)" /><Path d="M192 110c0 12-12 16-28 14" {...stroke} stroke={c.tyre} strokeWidth={4} /><Bubble c={c} x={222} y={44} s={1.2} fill="url(#brand)" glyph="M16 18h.1M28 18h.1M40 18h.1" /><Bubble c={c} x={40} y={74} glyph="M14 13h28M14 23h18" /></G>),
  offline: (c) => (<G><Path d="M92 128a36 36 0 0 1 8-71c12-48 92-52 108 2a35 35 0 0 1 6 69z" fill="url(#paper)" /><Path d="M96 40l128 110" stroke={c.amberDeep} strokeWidth={11} strokeLinecap="round" /><Truck c={c} x={30} y={128} s={0.62} /></G>),
  sync: (c) => (<G><Path d="M92 112a30 30 0 0 1 8-60c10-40 80-44 94 2a29 29 0 0 1 4 58z" fill="url(#paper)" /><Path d="M132 82a28 28 0 0 1 50-8M184 56v20h-20M188 92a28 28 0 0 1-50 8M136 118V98h20" {...stroke} stroke={c.blue} strokeWidth={7} /><Phone c={c} x={226} y={94} s={0.86} /><Truck c={c} x={36} y={130} s={0.6} /></G>),
  success: (c) => (<G><Badge c={c} x={160} y={102} s={3} />{[[70, 60], [248, 54], [86, 156], [238, 150]].map(([x, y]) => <Path key={x} d={`M${x} ${y - 9}v18M${x - 9} ${y}h18`} stroke={c.amber} strokeWidth={5} strokeLinecap="round" />)}</G>),
  error: (c) => (<G><Path d="M152 46c4-7 12-7 16 0l58 102c4 7-1 15-8 15H102c-7 0-12-8-8-15z" fill="url(#warm)" /><Path d="M160 82v36M160 142v.1" stroke={c.white} strokeWidth={13} strokeLinecap="round" /><Truck c={c} x={22} y={130} s={0.58} /></G>),
  documents: (c) => (<G><At x={96} y={56}><G transform="rotate(-9 35 45)"><Doc c={c} accent={c.cyan} s={1.2} /></G></At><Doc c={c} x={144} y={52} s={1.3} /><Badge c={c} x={236} y={148} mark="plus" color={c.blue} /></G>),
  search: (c) => (<G><Doc c={c} x={66} y={52} s={1.3} /><Circle cx={186} cy={96} r={42} fill="url(#paper)" stroke={c.blue} strokeWidth={10} /><Path d="M218 128l36 36" stroke={c.blueDeep} strokeWidth={15} strokeLinecap="round" /><Path d="M172 82l28 28M200 82l-28 28" stroke={c.amberDeep} strokeWidth={7} strokeLinecap="round" /></G>),
  locked: (c) => (<G><Shield c={c} x={106} y={106} s={1.65} /><Lock c={c} x={166} y={78} s={1.05} /></G>),
  loading: (c) => (<G><Path d="M22 96h40M14 120h34M30 144h30" stroke={c.cyan} strokeWidth={6} strokeLinecap="round" /><Truck c={c} x={78} y={88} s={1.22} />{road(c)}</G>),
} satisfies Record<string, (c: ArtPalette) => ReactNode>;

export type Scene = keyof typeof scenes;
