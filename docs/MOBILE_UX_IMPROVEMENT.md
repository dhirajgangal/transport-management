# Mobile UX improvement checklist

8 December 2026. "Done" means implemented and covered by tests or the Android emulator. It does not mean a human approved the screens.

## Checkpoints

- [x] 1. Diesel, expense and completed-trip correction bugs
- [x] 2. Office staff and driver sign-in with mobile number and 4-digit PIN
- [x] 3. Shorter role dashboards (driver: Diesel, Expense, Delivery update, My pay; tabs Home, My trips, Profile)
- [x] 4. Short diesel and expense screens, online and offline
- [x] 5. Step-by-step registration, trip, vehicle, driver, party, pump and partner forms; loan and FASTag extras folded
- [x] 6. Grouped More and Accounts menus, trip detail tabs, Gujarati and Hindi labels
- [x] 7. Verification on the emulator and review zip

## Verified on the Android emulator (development build)

- [x] Owner, office staff and driver; English and Gujarati light, Hindi dark
- [x] 360dp, 390dp, tablet-sized window (800dp) and font scale 1.3 (entry forms, home, accounts)
- [x] Step validation, keyboard, discard confirmation, receipt upload
- [x] Offline expense: saved on phone, pending, synced, one server record
- [x] Offline diesel (driver) and offline new trip (staff): kept while offline, synced once. A diesel entry the server refused (odometer too low) stayed on the phone for review
- [x] Posted diesel correction by the owner; staff see the accounting figures read-only
- [x] UAT-013: pump form on one screen without a diesel rate; diesel suggests the last rate paid; offline bill rate (English, Gujarati, Hindi)
- [x] Physical phone: Later on 8 December the physical vivo V2521 (Expo Go, about 384dp) was connected: driver created with app login (mismatched PIN refused first), Change PIN, Disable and Enable; that driver then signed in on the phone with the PIN; QA office staff signed in with PIN and saw the posted diesel read-only; owner saved a bill at ₹94.25 against a pump rate of ₹92.50 with no reason asked (pump rate unchanged) and saw the ₹5,001 note; Gujarati and Hindi, and both in dark mode at 1.3× text. Offline correction is not possible in Expo Go (emulator only).
- [x] Consolidated final round: "Enable app login" on the driver form (mismatched PIN refused, one login created); details card Change PIN (bottom-sheet keypad, old PIN refused, new accepted), Disable login (sessions ended), Enable again; unrelated edit kept the PIN. Pump form "New diesel pump / Village / City". Diesel: litres and rate side by side, stacked at 1.3× text; ₹5,001 at ₹92.50 explained on screen; staff "Edit Note / Photo" with figures read-only. Offline diesel refused for a low odometer → "Correct and send again" with the odometer marked → synced once; corrected while offline shows "Corrected, waiting to send". English, Gujarati, Hindi; Gujarati dark at 1.3× text
- [x] Final round: diesel by bill amount, expense category tiles, pump in 2 steps, Profile logout row, Gujarati માલ ઉતાર્યો; Hindi dark at 1.3× text

## Still open

- [ ] Physical Android tablet and phone (no device was connected at verification)
- [ ] Upgrade over the client's installed APK, and a new APK (needs approval)
- [ ] Reduced motion, TalkBack, 48dp touch targets on every control, iOS
- [ ] Vehicle document files are still added from the vehicle screen after saving; the form takes numbers and expiry dates only
- [ ] Human visual approval
