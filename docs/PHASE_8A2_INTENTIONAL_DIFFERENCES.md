# Phase 8A.2 intentional differences

These differences are deliberate. They are not visual approval.

- Sample SaaS numbers from the V2.1 kit are not shown. The dashboard company total is the API paginator total. Revenue, subscriptions, renewals, and chart series stay unavailable.
- The growth chart does not draw empty axes or month labels. No time-series endpoint exists.
- Company legal name, default locale, plan, and renewal are disabled on create. They are not company-create API fields. Password stays because the API requires it. The submit button is Save.
- Company members, vehicles, renewal, plan, and support access are labeled unavailable.
- Planned features and `fastag.sync.synthetic` are not shown as a live customer benefit.
- Access denied stays outside the application shell. The heading is "You do not have platform access." The recovery link goes to sign-in.
- Password change and session management are unavailable on the profile. MFA setup is linked.
- English pages keep the V2.1 Gujarati line under the title. Hindi pages do not show that Gujarati line.
- Theme and language remain real selects. Log out remains a visible button. Global search and the notification feed are not wired.
- Sidebar entries include implemented routes and blocked or later-phase status lines that the kit does not draw.
- `TransportPro_Super_Admin_UI_V2_1/styles.css`, `render.js`, and `screens.js` stay read-only. The React app ports their layout and tokens. It does not execute those files.
- Playwright light-theme baselines for the 14 approved 1440×900 screens are in `docs/ui-baseline-manifest.json`. `updateSnapshots` is `none`. Dark and responsive PNGs are evidence only and are not baselines.
