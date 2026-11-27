# TransportPro UI kit

Design boards and individual reference screen crops are raster concept mockups, not editable Figma files or working screens. Only dark screens actually shown in the boards are included. Some crop boundaries and generated Gujarati text may need cleanup. Driver financial information in concepts is illustrative: hide freight, profit and other restricted values in production.

PNG icons and illustrations are crops of the approved visual asset sheet, not original layered exports; they may have background/glow. SVG icons are separate scalable Font Awesome Free alternatives, not exact vectorizations; license included.

Loading: light/dark page, data and login spinners (GIF, animated SVG and Lottie JSON). These are newly created assets; same ring motion for each context. React Native: install lottie-react-native and use `<LottieView source={require("./loading/light/login-loading.json")} autoPlay loop style={{width:64,height:64}} />`. Set accessible loading text via i18n. Web: use GIF or SVG image. Respect reduced motion.

Suggested colors: primary #1264E8, cyan #38BDF8, success #059669, light #F1F7FD, dark #101E34. Fonts: Noto Sans Gujarati, Noto Sans Devanagari, Inter (not bundled).
