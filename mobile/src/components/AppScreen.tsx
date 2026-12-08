import { useCallback, useEffect, useRef, useState, type ElementRef, type ReactElement, type ReactNode } from 'react';
import { Keyboard, KeyboardAvoidingView, Platform, ScrollView, useWindowDimensions, View, type RefreshControlProps, type ViewProps } from 'react-native';
import { useSafeAreaInsets, type Edge } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';

import { Illustration, type Scene } from '@/components/Illustration';
import { BannerContext } from '@/components/art/BannerContext';
import { AppHeader, type AppHeaderProps } from '@/components/AppHeader';
import { OfflineBanner } from '@/components/OfflineBanner';
import { RevealContext, useRevealScroll } from '@/components/revealError';
import { useTheme } from '@/theme/ThemeProvider';
import { layout, space } from '@/theme/tokens';

/** The most of the window a pinned footer may take. */
const FOOTER_SHARE = 0.45;

/**
 * How much of an Android screen the keyboard still covers. Measured again on every layout, because the
 * system may resize the window after the keyboard is reported; only what is left over is padded.
 */
function useKeyboardOverlap() {
  const area = useRef<ElementRef<typeof View>>(null);
  const keyboardTop = useRef<number | null>(null);
  const [overlap, setOverlap] = useState(0);
  const measure = useCallback(() => {
    // `measure` gives the position from the root view, which starts at the top of the screen.
    // `measureInWindow` would leave out the status bar, and the keyboard's position includes it.
    area.current?.measure((_x, _y, _width, height, _pageX, pageY) => {
      const top = keyboardTop.current;
      setOverlap(top === null ? 0 : Math.max(0, Math.round(pageY + height - top)));
    });
  }, []);
  useEffect(() => {
    if (Platform.OS !== 'android') return undefined;
    const shown = Keyboard.addListener('keyboardDidShow', (event) => {
      keyboardTop.current = event.endCoordinates.screenY;
      measure();
    });
    const hidden = Keyboard.addListener('keyboardDidHide', () => {
      keyboardTop.current = null;
      setOverlap(0);
    });
    return () => {
      shown.remove();
      hidden.remove();
    };
  }, [measure]);
  return { area, overlap, measure };
}

/**
 * The screen container. It owns the status bar, the safe areas, the fixed header, the connection
 * banner, the keyboard and the footer, so content never runs under the status bar.
 */
export function AppScreen({
  children,
  header,
  headerContent,
  art,
  center = false,
  scroll = false,
  padded = true,
  footer,
  refreshControl,
  edges = ['top', 'bottom'],
}: ViewProps & {
  header?: AppHeaderProps;
  /** A compact drawing above the content of a section's landing or form screen. */
  art?: Scene;
  /** Balances a short form in the middle of the screen; it still scrolls when the keyboard is up. */
  center?: boolean;
  /** Replaces the standard header, for a screen whose header is a greeting. */
  headerContent?: ReactNode;
  scroll?: boolean;
  /** `false` when the body is a list that sets its own padding. */
  padded?: boolean;
  footer?: ReactNode;
  refreshControl?: ReactElement<RefreshControlProps>;
  /** Tab screens leave out `bottom`: the tab bar already covers that inset. */
  edges?: Edge[];
}) {
  const { colors, scheme } = useTheme();
  const insets = useSafeAreaInsets();
  const top = edges.includes('top') ? insets.top : 0;
  const bottom = edges.includes('bottom') ? insets.bottom : 0;
  const hasHeader = header !== undefined || headerContent !== undefined;
  const padding = padded ? layout.screenPadding : 0;
  const { height } = useWindowDimensions();
  const { area, overlap, measure } = useKeyboardOverlap();
  const { scroll: scroller, reveal, onScroll } = useRevealScroll();
  const banner = art ? <Illustration scene={art} size="banner" /> : null;
  const body = scroll ? (
    <ScrollView
      ref={scroller}
      onScroll={onScroll}
      scrollEventThrottle={32}
      style={{ flex: 1 }}
      refreshControl={refreshControl}
      keyboardShouldPersistTaps="handled"
      contentContainerStyle={{ flexGrow: 1, justifyContent: center ? 'center' : undefined, padding, paddingBottom: padding + (footer ? 0 : bottom), gap: layout.stackGap }}
    >
      {banner}
      {children}
    </ScrollView>
  ) : (
    <View style={{ flex: 1, padding, paddingBottom: padding + (footer ? 0 : bottom), gap: layout.stackGap }}>{banner}{children}</View>
  );
  return (
    <View style={{ flex: 1, backgroundColor: colors.background }}>
      <StatusBar style={scheme === 'dark' ? 'light' : 'dark'} />
      <View
        style={{
          paddingTop: top,
          backgroundColor: hasHeader ? colors.card : colors.background,
          borderBottomWidth: hasHeader ? 1 : 0,
          borderBottomColor: colors.line,
        }}
      >
        {headerContent ?? (header ? <AppHeader {...header} /> : null)}
      </View>
      <OfflineBanner />
      <View ref={area} onLayout={measure} collapsable={false} style={{ flex: 1, paddingBottom: overlap }}>
      <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <BannerContext.Provider value={art !== undefined}><RevealContext.Provider value={reveal}>{body}</RevealContext.Provider></BannerContext.Provider>
        {footer ? (
          // On a short screen or with large text, tall footers scroll instead of covering the screen.
          <View style={{ maxHeight: height * FOOTER_SHARE, backgroundColor: colors.card, borderTopWidth: 1, borderTopColor: colors.line }}>
            <ScrollView
              bounces={false}
              keyboardShouldPersistTaps="handled"
              contentContainerStyle={{
                paddingHorizontal: layout.screenPadding,
                paddingTop: space.sm,
                paddingBottom: space.md + (overlap > 0 ? 0 : bottom),
                gap: space.sm,
              }}
            >
              {footer}
            </ScrollView>
          </View>
        ) : null}
      </KeyboardAvoidingView>
      </View>
    </View>
  );
}
