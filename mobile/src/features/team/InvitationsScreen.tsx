import { useState } from 'react';
import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { ErrorState } from '@/components/ErrorState';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { showSuccess } from '@/components/Toast';
import { readClassified } from '@/features/operations/operationsApi';
import { useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';

type Invitation = { id: number; role: 'owner' | 'office_staff' | 'driver'; company_name: string | null };

/** Invitations belong to the person, not to a company, so this works before any company is open. */
export function InvitationsScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const userId = useSessionStore((state) => state.user?.id ?? null);
  const restore = useSessionStore((state) => state.restore);
  const [declining, setDeclining] = useState<Invitation | null>(null);
  const invitations = useQuery({
    queryKey: ['person', userId, 'invitations'],
    enabled: userId !== null,
    queryFn: async ({ signal }) => (await api.request<{ invitations: Invitation[] }>({ method: 'GET', path: '/memberships/invitations', signal })).data.invitations,
    retry: false,
    gcTime: 0,
  });
  const answer = useMutation({
    mutationFn: ({ id, accept }: { id: number; accept: boolean }) =>
      api.request({ method: 'POST', path: `/memberships/invitations/${id}/${accept ? 'accept' : 'decline'}` }),
    onSuccess: async (_data, input) => {
      showSuccess(t(input.accept ? 'team.accepted' : 'team.declined'));
      if (!input.accept) {
        await invitations.refetch();
        return;
      }
      // Reload the session so the new company appears; the start screen then routes by what it finds.
      await restore();
      router.replace('/');
    },
  });
  const failure = readClassified(answer.error)?.message;
  return (
    <AppScreen art="team" scroll header={{ title: t('team.invitations'), subtitle: t('team.invitationsSubtitle'), fallback: '/' as const, icon: 'team' as const }}>
      {invitations.isLoading ? <SkeletonLoader rows={2} /> : null}
      {invitations.isError ? <ErrorState onRetry={() => { void invitations.refetch(); }} /> : null}
      {invitations.isSuccess && invitations.data.length === 0 ? <AppText muted>{t('team.noInvitations')}</AppText> : null}
      {failure ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{failure}</AppText> : null}
      {(invitations.data ?? []).map((item) => (
        <AppCard key={item.id} style={{ gap: space.md }}>
          <View style={{ gap: space.xs }}>
            <AppText variant="heading">{item.company_name}</AppText>
            <AppText muted>{t(`team.role_${item.role}`)}</AppText>
          </View>
          <AppButton label={t('team.accept')} loading={answer.isPending && answer.variables?.id === item.id && answer.variables.accept} disabled={answer.isPending} onPress={() => answer.mutate({ id: item.id, accept: true })} />
          <AppButton label={t('team.decline')} variant="secondary" disabled={answer.isPending} onPress={() => setDeclining(item)} />
        </AppCard>
      ))}
      <ConfirmationDialog
        visible={declining !== null}
        title={t('team.decline')}
        body={t('team.confirmDecline')}
        rows={[{ label: t('team.invitations'), value: declining?.company_name ?? '' }]}
        confirmLabel={t('team.decline')}
        tone="danger"
        onCancel={() => setDeclining(null)}
        onConfirm={() => {
          const item = declining;
          setDeclining(null);
          if (item && !answer.isPending) answer.mutate({ id: item.id, accept: false });
        }}
      />
    </AppScreen>
  );
}
