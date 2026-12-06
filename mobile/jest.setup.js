/* global jest */
// Animation and haptics have no native side under Jest. The stand-in covers only what the app uses.
jest.mock('react-native-reanimated', () => {
  const { View } = require('react-native');
  // Every builder call returns the builder, as the real entering and exiting animations do.
  const transition = {};
  for (const step of ['delay', 'duration', 'reduceMotion', 'springify', 'damping', 'stiffness']) transition[step] = () => transition;
  return {
    __esModule: true,
    default: { View, createAnimatedComponent: (component) => component },
    createAnimatedComponent: (component) => component,
    useSharedValue: (value) => require('react').useState(() => ({
      value,
      get() { return this.value; },
      set(next) { this.value = next; },
    }))[0],
    useAnimatedStyle: () => ({}),
    useReducedMotion: () => false,
    withSpring: (value) => value,
    withTiming: (value) => value,
    withRepeat: (value) => value,
    cancelAnimation: () => undefined,
    FadeInDown: transition,
    FadeOut: transition,
    ZoomIn: transition,
    ReduceMotion: { System: 'system' },
  };
});
jest.mock('expo-haptics', () => ({
  performAndroidHapticsAsync: jest.fn(async () => undefined),
  selectionAsync: jest.fn(async () => undefined),
  impactAsync: jest.fn(async () => undefined),
  notificationAsync: jest.fn(async () => undefined),
  AndroidHaptics: { Confirm: 'confirm', Reject: 'reject', Long_Press: 'long-press', Segment_Tick: 'segment-tick' },
  ImpactFeedbackStyle: { Light: 'light' },
  NotificationFeedbackType: { Success: 'success', Error: 'error' },
}));
