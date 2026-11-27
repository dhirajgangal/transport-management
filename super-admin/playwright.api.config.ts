import { defineConfig } from '@playwright/test'

export default defineConfig({
  testDir: './e2e/api',
  timeout: 60_000,
  workers: 1,
  use: {
    baseURL: process.env.E2E_BASE_URL ?? 'http://127.0.0.1:5173',
    trace: 'off',
  },
  expect: { timeout: 20_000 },
  webServer: {
    command: 'node scripts/e2e-api.mjs',
    url: `${process.env.E2E_BASE_URL ?? 'http://127.0.0.1:5173'}/login`,
    reuseExistingServer: false,
    timeout: 300_000,
  },
})
