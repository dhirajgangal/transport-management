import { Platform } from 'react-native';

/**
 * Whether the system picker should hand back a copy in the cache. Not on Android: in Expo Go the
 * copy lands outside the folder the app may read, so every upload of it fails. The original
 * `content://` link can be read there and in an installed build, and no copy of a private document
 * is left behind.
 */
export const copyPickedFile = Platform.OS !== 'android';
