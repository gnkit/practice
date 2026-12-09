import { expect, test, type Page } from '@playwright/test'

const iin = process.env.E2E_MULTI_IIN
const password = process.env.E2E_MULTI_PASSWORD

async function login(page: Page) {
  await page.goto('/login')
  await page.getByLabel('ИИН').fill(iin!)
  await page.getByLabel('Пароль').fill(password!)
  await page.getByRole('button', { name: 'Войти' }).click()
  await expect(page.getByRole('heading', { name: /Здравствуйте/ })).toBeVisible()
}

test.describe('active role', () => {
  test.skip(!iin || !password, 'E2E_MULTI_IIN and E2E_MULTI_PASSWORD must be set')

  test('switches permissions with the active role', async ({ page }) => {
    await login(page)

    const select = page.getByLabel('Активная роль')

    await expect(select).toHaveValue('department_head')
    await expect(page.getByRole('navigation').getByRole('link', { name: 'Пользователи' })).toBeVisible()

    await select.selectOption('teacher')

    await expect(page.getByLabel('Активная роль')).toHaveValue('teacher')
    await expect(page.getByRole('navigation').getByRole('link', { name: 'Пользователи' })).toHaveCount(0)
    await expect(page.getByRole('navigation').getByRole('link', { name: 'Дневники' })).toBeVisible()

    await page.reload()

    await expect(page.getByLabel('Активная роль')).toHaveValue('teacher')
    await expect(page.getByRole('navigation').getByRole('link', { name: 'Пользователи' })).toHaveCount(0)

    await page.getByLabel('Активная роль').selectOption('department_head')

    await expect(page.getByLabel('Активная роль')).toHaveValue('department_head')
    await expect(page.getByRole('navigation').getByRole('link', { name: 'Пользователи' })).toBeVisible()
  })
})
