import { expect, test } from '@playwright/test'
import { storageStateFor } from './auth-state'

const iin = process.env.E2E_IIN
const password = process.env.E2E_PASSWORD

test.use({ storageState: storageStateFor('admin') })

test.describe('in-app notifications', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('bell opens the notification list and can mark everything read', async ({ page }) => {
    await page.goto('/')

    const bell = page.getByRole('button', { name: 'Уведомления' })
    await expect(bell).toBeVisible()
    await bell.click()

    const panel = page.getByRole('dialog', { name: 'Уведомления' })
    await expect(panel).toBeVisible()
    await expect(panel.getByRole('button', { name: 'Прочитать все' })).toBeVisible()

    const badge = page.locator('span[aria-label^="Непрочитанные"]')
    if ((await badge.count()) > 0) {
      await panel.getByRole('button', { name: 'Прочитать все' }).click()
      await expect(badge).toHaveCount(0)
    }
  })
})
