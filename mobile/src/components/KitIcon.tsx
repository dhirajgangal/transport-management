import Svg, { Path } from 'react-native-svg';

import { kitIcons, type KitIconName } from '@/components/kitIcons';

export function KitIcon({
  name,
  size = 22,
  color,
}: {
  name: KitIconName;
  size?: number;
  color: string;
}) {
  const icon = kitIcons[name];
  // The driver glyph is narrow and open, so at the same box it reads smaller than its neighbours.
  const drawn = name === 'driver' ? Math.round(size * 1.25) : size;
  return (
    <Svg width={drawn} height={drawn} viewBox={icon.view} accessible={false}>
      {/* Every icon is a filled shape. Those drawn for this app cut their openings with the even-odd rule. */}
      <Path fill={color} fillRule={'rule' in icon ? icon.rule : undefined} d={icon.d} />
    </Svg>
  );
}

export type { KitIconName };
