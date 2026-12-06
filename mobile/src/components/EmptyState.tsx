import { useContext } from 'react';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppText } from '@/components/AppText';
import { BannerContext } from '@/components/art/BannerContext';
import { Illustration, sceneFor, type Scene } from '@/components/Illustration';
import type { KitIconName } from '@/components/KitIcon';
import { space } from '@/theme/tokens';

export function EmptyState({
  title,
  body,
  icon = 'document',
  action,
  scene,
  plain = false,
}: {
  title: string;
  body: string;
  icon?: KitIconName;
  action?: { label: string; onPress: () => void };
  scene?: Scene;
  /** For a gap inside a screen full of figures: a smaller drawing. */
  plain?: boolean;
}) {
  const bannered = useContext(BannerContext);
  return (
    <AppCard style={{ alignItems: 'center', gap: space.sm, paddingVertical: space.xxl }}>
      {bannered ? null : <Illustration scene={scene ?? sceneFor(icon)} size={plain ? 'compact' : 'card'} />}
      <AppText variant="heading" style={{ alignSelf: 'stretch', textAlign: 'center' }}>{title}</AppText>
      <AppText muted style={{ alignSelf: 'stretch', textAlign: 'center' }}>{body}</AppText>
      {action ? <AppButton label={action.label} variant="secondary" onPress={action.onPress} style={{ alignSelf: 'stretch', marginTop: space.sm }} /> : null}
    </AppCard>
  );
}
