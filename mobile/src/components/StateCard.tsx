import { useContext } from 'react';
import { AppCard } from '@/components/AppCard';
import { AppText } from '@/components/AppText';
import { BannerContext } from '@/components/art/BannerContext';
import { Illustration, sceneFor, type Scene } from '@/components/Illustration';
import type { KitIconName } from '@/components/KitIcon';
import { space } from '@/theme/tokens';

/** The kit's full-card message for an error, a refusal or a blocked account. */
export function StateCard({
  icon,
  title,
  body,
  tone = 'primary',
  scene,
}: {
  icon: KitIconName;
  title: string;
  body: string;
  tone?: 'primary' | 'error';
  scene?: Scene;
}) {
  const bannered = useContext(BannerContext);
  return (
    <AppCard style={{ alignItems: 'center', gap: space.sm, paddingVertical: space.xxl }}>
      {bannered ? null : <Illustration scene={scene ?? (tone === 'error' && icon !== 'lock' ? 'error' : sceneFor(icon))} />}
      <AppText variant="title" accessibilityRole="header" style={{ alignSelf: 'stretch', textAlign: 'center' }}>{title}</AppText>
      <AppText muted style={{ alignSelf: 'stretch', textAlign: 'center' }}>{body}</AppText>
    </AppCard>
  );
}
