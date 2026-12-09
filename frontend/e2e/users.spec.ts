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

test.describe('users', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('admin sees the users list and filters by role', async ({ page }) => {
    await login(page)
    await page.getByRole('navigation').getByRole('link', { name: 'Пользователи' }).click()

    const adminRow = page.getByRole('row').filter({ hasText: iin! })

    await expect(page.getByRole('heading', { name: 'Пользователи', level: 1 })).toBeVisible()
    await expect(adminRow.first()).toBeVisible()

    await page.getByLabel('Роль').selectOption({ label: 'Декан' })
    await expect(adminRow).toHaveCount(0)

    await page.getByLabel('Роль').selectOption({ label: 'Администратор' })
    await expect(adminRow.first()).toBeVisible()
  })

  test('role dialog requires a reason', async ({ page }) => {
    await login(page)
    await page.goto('/users')

    const row = page.getByRole('row').filter({ hasText: iin! })
    await row.getByRole('button', { name: 'Роль' }).click()

    const dialog = page.getByRole('dialog')
    await expect(dialog).toBeVisible()
    await dialog.getByRole('button', { name: 'Сменить роль' }).click()

    await expect(dialog.getByText('Опишите причину, минимум 5 символов')).toBeVisible()
    await dialog.getByRole('button', { name: 'Отмена' }).click()
  })
})
