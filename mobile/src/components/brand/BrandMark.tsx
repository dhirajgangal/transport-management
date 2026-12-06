import Svg, { Defs, G, LinearGradient, Path, Rect, Stop } from 'react-native-svg';

/** The app icon, drawn from the same shapes as assets/brand/splash-logo.svg so the two match exactly. */
export function BrandMark({ size }: { size: number }) {
  return (
    <Svg width={size} height={size} viewBox="0 0 1024 1024" accessible={false}>
      <Defs>
        <LinearGradient id="brandTile" x1="0" y1="0" x2="1" y2="1">
          <Stop offset="0" stopColor="#1B7CF5" />
          <Stop offset="1" stopColor="#0A3E96" />
        </LinearGradient>
      </Defs>
      <Rect width={1024} height={1024} rx={230} fill="url(#brandTile)" />
      <G transform="translate(51.2 51.2) scale(0.9)">
        <Path d="M290 292h444a26 26 0 0 1 26 26v76a26 26 0 0 1-26 26H594l58 348H372l58-348H290a26 26 0 0 1-26-26v-76a26 26 0 0 1 26-26z" fill="#FFFFFF" />
        <Path d="M512 440V492 M512 552V618 M512 678V736" stroke="#1264E8" strokeWidth={24} strokeLinecap="round" />
        <Path d="M290 292h444a26 26 0 0 1 26 26v22H264v-22a26 26 0 0 1 26-26z" fill="#38BDF8" />
      </G>
    </Svg>
  );
}
