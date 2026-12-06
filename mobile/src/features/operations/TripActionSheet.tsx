import { RequiredCheck } from '@/components/FieldParts';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { BottomSheet } from '@/components/BottomSheet';
import { FactRows, type Fact } from '@/components/FactRows';
import { SelectInput, type SelectOption } from '@/components/SelectInput';
import { useTheme } from '@/theme/ThemeProvider';

export type TripAction = 'assign' | 'start' | 'complete' | 'verify' | 'cancel';

export const actionLabelKey = {
  assign: 'ops.assign',
  start: 'ops.start',
  complete: 'ops.complete',
  verify: 'ops.verify',
  cancel: 'ops.cancelTrip',
} as const;

const bodyKey = {
  assign: 'ops.assignBody',
  start: 'ops.startBody',
  complete: 'ops.completeBody',
  verify: 'ops.verifyBody',
  cancel: 'ops.cancelBody',
} as const;

/**
 * The confirmation step for a trip lifecycle action: nothing is sent until the named button here is
 * pressed. It stays open, with the server's message, until the server accepts the change.
 */
export function TripActionSheet({
  action,
  tripNumber,
  odometer,
  onOdometer,
  reason,
  onReason,
  showReason,
  vehicleId,
  onVehicle,
  driverId,
  onDriver,
  vehicles,
  drivers,
  facts,
  pending,
  error,
  onConfirm,
  onClose,
}: {
  action: TripAction | null;
  tripNumber: string;
  odometer: string;
  onOdometer: (value: string) => void;
  reason: string;
  onReason: (value: string) => void;
  showReason: boolean;
  vehicleId: string;
  onVehicle: (value: string) => void;
  driverId: string;
  onDriver: (value: string) => void;
  vehicles: SelectOption[];
  drivers: SelectOption[];
  /** Which trip is about to start or finish. */
  facts?: Fact[];
  pending: boolean;
  error: string | null;
  onConfirm: () => void;
  onClose: () => void;
}) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  if (!action) {
    return null;
  }
  const needsOdometer = action === 'start' || action === 'complete';
  const needsReason = action === 'verify' || action === 'cancel' || (needsOdometer && showReason);
  return (
    <RequiredCheck notice={error}>
    <BottomSheet
      visible
      title={`${t(actionLabelKey[action])} · ${tripNumber}`}
      onClose={onClose}
      footer={
        <>
          {error ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{error}</AppText> : null}
          <AppButton label={t(actionLabelKey[action])} variant={action === 'cancel' ? 'danger' : 'primary'} loading={pending} onPress={onConfirm} />
          <AppButton label={t('ops.keepTrip')} variant="secondary" onPress={onClose} />
        </>
      }
    >
      <AppText muted>{t(bodyKey[action])}</AppText>
      {needsOdometer && facts ? <FactRows facts={facts} /> : null}
      {action === 'assign' ? (
        <>
          <SelectInput required searchable label={t('ops.vehicle')} value={vehicleId} onChange={onVehicle} options={vehicles} />
          <SelectInput required searchable label={t('ops.driver')} value={driverId} onChange={onDriver} options={drivers} />
        </>
      ) : null}
      {needsOdometer ? (
        <AppInput required={action !== 'start'} label={action === 'start' ? t('ops.odometerStart') : t('ops.odometerEnd')} value={odometer} onChangeText={onOdometer} keyboardType="decimal-pad" />
      ) : null}
      {needsReason ? <AppInput required label={t('ops.reason')} value={reason} onChangeText={onReason} /> : null}
    </BottomSheet>
    </RequiredCheck>
  );
}
