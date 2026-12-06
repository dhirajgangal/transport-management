import { createContext } from 'react';

/** True inside a screen that already shows a banner drawing, so cards do not draw a second one. */
export const BannerContext = createContext(false);
