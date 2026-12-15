import { defineConfig, devices } from '@playwright/test'

// CI must not report a green E2E run when the credential-dependent specs were
// skipped. Local runs keep the per-spec skip so a public-page smoke test still
// works without the demo cast.
const requiredCiCredentials = [
  'E2E_IIN',
  'E2E_PASSWORD',
  'E2E_STUDENT_IIN',
  'E2E_STUDENT_PASSWORD',
  'E2E_MULTI_IIN',
  'E2E_MULTI_PASSWORD',
  'E2E_DEAN_IIN',
  'E2E_DEAN_PASSWORD',
]

if (process.env.CI && process.env.E2E_ALLOW_EMPTY !== '1') {
  const missing = requiredCiCredentials.filter((name) => !process.env[name])

  if (missing.length > 0) {
    throw new Error(
      `Missing E2E credentials in CI: ${missing.join(', ')}. ` +
        'Set them or use E2E_ALLOW_EMPTY=1 for a public-page-only run.',
    )
  }
}

export default defineConfig({
  testDir: './e2e',
  // One UI login per demo role instead of one per test: the auth endpoints are
  // capped at ten requests per minute per IP.
  globalSetup: './e2e/global-setup.ts',
  fullyParallel: false,
  // E2E tests share one dev database: running them in parallel makes
  // bulk-assignment overlap checks interfere with each other.
  workers: 1,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 2 : 0,
  reporter: 'list',
  use: {
    baseURL: process.env.E2E_BASE_URL || 'http://localhost:8000',
    trace: 'on-first-retry',
  },
  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
    },
    {
      // Responsive/axe guards only; the full suite stays desktop-only.
      name: 'mobile-chromium',
      use: { ...devices['Pixel 7'] },
      testMatch: '**/responsive.spec.ts',
    },
  ],
})
