# Super Admin setup

Requirements: Node.js 22.12 (this machine). Some packages warn that they prefer Node 22.13 or newer. ESLint, Vitest, the production build, and Playwright ran successfully on 22.12.

```powershell
cd c:\wamp64\www\TransportPro\super-admin
npm install
npm run generate:api
npm run dev
```

Copy `super-admin/.env.example` to `super-admin/.env` only if the API is not proxied. An empty `VITE_API_BASE_URL` uses the Vite proxy.

The Laravel API must be running at `http://127.0.0.1:8000` with `SANCTUM_STATEFUL_DOMAINS` including `localhost:5173` and `127.0.0.1:5173` (already in `backend/.env.example`).

Sign in with a platform administrator. Company users are rejected by `POST /api/v1/auth/platform/login`.

```powershell
npm run typecheck
npm run lint
npm test
npm run build
npm run test:e2e
```

`npm run test:e2e` serves the production build and does not call a live API. The live contract check is `php artisan test --filter=SuperAdminFoundationContractTest` on `transportpro_testing`.
