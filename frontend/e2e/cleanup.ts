import type { Page } from '@playwright/test'

/**
 * E2E creates real organisations, orders and assignments. The specs assert
 * their behaviour, then this queue deletes them through the same API in
 * reverse creation order (assignments → orders → institutions), so repeated
 * runs do not grow the demo database without bound.
 *
 * Cleanup failures are swallowed on purpose: a test that already timed out may
 * have a closed page, and the original assertion must stay the visible error.
 */
const created: string[] = []

export function trackCleanup(url: string): void {
  created.push(url)
}

async function deleteViaApi(page: Page, url: string): Promise<void> {
  try {
    await page.evaluate(async (target) => {
      const cookie = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))
      const token = cookie ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) : ''

      await fetch(target, {
        method: 'DELETE',
        credentials: 'include',
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-XSRF-TOKEN': token,
        },
      })
    }, url)
  } catch {
    // The context is gone after a timeout; nothing to clean up from here.
  }
}

export async function flushCleanup(page: Page): Promise<void> {
  while (created.length > 0) {
    const url = created.pop()

    if (url !== undefined) {
      await deleteViaApi(page, url)
    }
  }
}
