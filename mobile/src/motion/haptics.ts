import { Platform } from 'react-native';
import * as Haptics from 'expo-haptics';

export type HapticEvent = 'selection' | 'success' | 'error' | 'warning';

/**
 * Feedback only. A device without a vibrator, or with haptics switched off, stays silent; a failure
 * here must never affect the action that triggered it.
 */
export function haptic(event: HapticEvent): void {
  void play(event).catch(() => undefined);
}

async function play(event: HapticEvent): Promise<void> {
  if (Platform.OS === 'android') {
    const type = event === 'success'
      ? Haptics.AndroidHaptics.Confirm
      : event === 'error'
        ? Haptics.AndroidHaptics.Reject
        : event === 'warning'
          ? Haptics.AndroidHaptics.Long_Press
          : Haptics.AndroidHaptics.Segment_Tick;
    await Haptics.performAndroidHapticsAsync(type);
    return;
  }
  if (Platform.OS === 'ios') {
    if (event === 'selection') {
      await Haptics.selectionAsync();
      return;
    }
    if (event === 'warning') {
      await Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Light);
      return;
    }
    await Haptics.notificationAsync(event === 'success' ? Haptics.NotificationFeedbackType.Success : Haptics.NotificationFeedbackType.Error);
  }
}
