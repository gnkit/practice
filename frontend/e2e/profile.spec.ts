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

test.describe('profile editing', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('admin opens the profile dialog from the users list', async ({ page }) => {
    await login(page)
    await page.goto('/users')

    const row = page.getByRole('row').filter({ hasText: iin! })
    await row.getByRole('button', { name: 'Изменить' }).click()

    const dialog = page.getByRole('dialog')
    await expect(dialog).toBeVisible()
    await expect(dialog.getByLabel('Фамилия')).toBeVisible()
    await expect(dialog.getByLabel('Группа', { exact: true })).toBeVisible()

    await dialog.getByRole('button', { name: 'Отмена' }).click()
    await expect(dialog).toHaveCount(0)
  })

  test('user updates own email and restores it', async ({ page }) => {
    await login(page)
    await page.goto('/profile')

    const field = page.getByLabel('Email')
    const original = await field.inputValue()

    await field.fill('e2e-admin@example.com')
    await page.getByRole('button', { name: 'Сохранить', exact: true }).click()

    // Reload instead of trusting the toast: two saves in a row would
    // otherwise match the same notification.
    await page.waitForTimeout(300)
    await page.reload()
    await expect(page.getByLabel('Email')).toHaveValue('e2e-admin@example.com')

    await page.getByLabel('Email').fill(original)
    await page.getByRole('button', { name: 'Сохранить', exact: true }).click()

    await page.waitForTimeout(300)
    await page.reload()
    await expect(page.getByLabel('Email')).toHaveValue(original)
  })

  test('profile page shows read-only identity', async ({ page }) => {
    await login(page)
    await page.goto('/profile')

    await expect(page.getByRole('heading', { name: 'Профиль', level: 1 })).toBeVisible()
    await expect(page.getByText(iin!)).toBeVisible()
    await expect(page.getByText('Только для чтения')).toBeVisible()
  })
})
