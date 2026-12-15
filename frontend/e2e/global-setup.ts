import { expect, chromium } from '@playwright/test'
import { mkdir, stat } from 'node:fs/promises'
import { AUTH_DIR, authStatePath, type E2ERole } from './auth-state'
import { DEMO_EXTERNAL_IIN, DEMO_TUTOR_IIN } from './demo-cast'

/**
 * Signs in once per demo role and stores the session for the specs.
 *
 * The auth endpoints are capped at ten requests per minute per IP
 * (config/auth.php), so a UI login in every test made the suite fail with
 * "Too Many Attempts" halfway through. States are refreshed only when they
 * are older than 25 minutes, which also keeps repeated single-spec runs cheap.
 */
const STATE_MAX_AGE_MS = 25 * 60 * 1000

// The active-role spec switches this account and restores it on success; a
// failed run must not poison the next one, so this state is always refreshed.
const ALWAYS_FRESH: E2ERole[] = ['multi']

interface Account {
  role: E2ERole
  iin: string | undefined
  password: string | undefined
}

function accounts(): Account[] {
  return [
    { role: 'admin', iin: process.env.E2E_IIN, password: process.env.E2E_PASSWORD },
    {
      role: 'student',
      iin: process.env.E2E_STUDENT_IIN,
      password: process.env.E2E_STUDENT_PASSWORD,
    },
    { role: 'multi', iin: process.env.E2E_MULTI_IIN, password: process.env.E2E_MULTI_PASSWORD },
    { role: 'dean', iin: process.env.E2E_DEAN_IIN, password: process.env.E2E_DEAN_PASSWORD },
    // The demo tutor/external share DEMO_PASSWORD, passed as E2E_PASSWORD.
    { role: 'tutor', iin: DEMO_TUTOR_IIN, password: process.env.E2E_PASSWORD },
    { role: 'external', iin: DEMO_EXTERNAL_IIN, password: process.env.E2E_PASSWORD },
  ]
}

async function isFresh(file: string): Promise<boolean> {
  try {
    const info = await stat(file)

    return Date.now() - info.mtimeMs < STATE_MAX_AGE_MS
  } catch {
    return false
  }
}

export default async function globalSetup(): Promise<void> {
  const configured = accounts().filter(
    (account): account is Account & { iin: string; password: string } =>
      Boolean(account.iin && account.password),
  )

  if (configured.length === 0) {
    return
  }

  await mkdir(AUTH_DIR, { recursive: true })

  const baseURL = process.env.E2E_BASE_URL || 'http://localhost:8000'
  const browser = await chromium.launch()

  try {
    for (const account of configured) {
      const statePath = authStatePath(account.role)

      if (!ALWAYS_FRESH.includes(account.role) && (await isFresh(statePath))) {
        continue
      }

      const context = await browser.newContext({ baseURL })
      const page = await context.newPage()

      await page.goto('/login')
      await page.getByLabel('ИИН').fill(account.iin)
      await page.getByLabel('Пароль', { exact: true }).fill(account.password)
      await page.getByRole('button', { name: 'Войти' }).click()
      await expect(page.getByRole('heading', { name: /Здравствуйте/ })).toBeVisible()

      await context.storageState({ path: statePath })
      await context.close()
    }
  } finally {
    await browser.close()
  }
}
