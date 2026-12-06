/**
 * Artwork colours, built from the brand blue, cyan and green. Objects keep their colours in both
 * themes so a truck is always the same truck; only the scenery around them darkens.
 */
const objects = {
  blue: '#1264E8', blueLight: '#4C90F5', blueDeep: '#0C439C', cyan: '#38BDF8',
  amber: '#FFC15C', amberDeep: '#F0912B', green: '#27B684', greenDeep: '#059669', red: '#E5545A',
  skin: '#F1B48F', skinDeep: '#DB9570', hair: '#243452', ink: '#17365E', line: '#B4CBE9', white: '#FFFFFF',
};

export const artPalette = {
  light: { ...objects, sky: '#DCEBFF', skyFade: '#EFF6FF', hill: '#CBE0FB', ground: '#B9D2F2', paper: '#FFFFFF', paperShade: '#E3EDFB', tyre: '#20395C', road: '#2B4568' },
  dark: { ...objects, sky: '#24446F', skyFade: '#1B3357', hill: '#2C5182', ground: '#3A6196', paper: '#E4EDF9', paperShade: '#C3D5EE', tyre: '#0A1526', road: '#486C9E' },
} as const;

export type ArtPalette = (typeof artPalette)['light'] | (typeof artPalette)['dark'];
