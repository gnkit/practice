import { expect, test, type Page } from '@playwright/test'

const iin = process.env.E2E_IIN
const password = process.env.E2E_PASSWORD

async function login(page: Page): Promise<void> {
  await page.goto('/login')
  await page.getByLabel('ИИН').fill(iin!)
  await page.getByLabel('Пароль').fill(password!)
  await page.getByRole('button', { name: 'Войти' }).click()
  await expect(page.getByRole('heading', { name: /Здравствуйте/ })).toBeVisible()
}

test.describe('in-app notifications', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('bell opens the notification list and can mark everything read', async ({ page }) => {
    await login(page)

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
