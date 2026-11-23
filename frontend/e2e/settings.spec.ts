import { expect, test, type Page } from '@playwright/test'

const iin = process.env.E2E_IIN
const password = process.env.E2E_PASSWORD

async function login(page: Page) {
  await page.goto('/login')
  await page.getByLabel('ИИН').fill(iin!)
  await page.getByLabel('Пароль').fill(password!)
  await page.getByRole('button', { name: 'Войти' }).click()
  await expect(page.getByRole('heading', { name: /Здравствуйте/ })).toBeVisible()
}

test.describe('settings', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('admin changes a setting and restores it', async ({ page }) => {
    await login(page)
    await page.getByRole('link', { name: 'Настройки' }).click()

    await expect(page.getByRole('heading', { name: 'Настройки', level: 1 })).toBeVisible()

    const perPage = page.getByLabel('Элементов на странице')
    const original = await perPage.inputValue()
    const next = original === '25' ? '30' : '25'

    await perPage.fill(next)
    await page.getByRole('button', { name: 'Сохранить' }).click()

    // The dirty banner disappears only after a successful save. Waiting for
    // the toast would be ambiguous: the previous one may still be on screen.
    await expect(page.getByText(/Несохранённых изменений/)).toHaveCount(0)

    await page.reload()
    await expect(page.getByLabel('Элементов на странице')).toHaveValue(next)

    await page.getByLabel('Элементов на странице').fill(original)
    await page.getByRole('button', { name: 'Сохранить' }).click()
    await expect(page.getByText(/Несохранённых изменений/)).toHaveCount(0)

    await page.reload()
    await expect(page.getByLabel('Элементов на странице')).toHaveValue(original)
  })
})
