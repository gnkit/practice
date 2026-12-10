import { expect, test } from '@playwright/test'
import { storageStateFor } from './auth-state'

const iin = process.env.E2E_MULTI_IIN
const password = process.env.E2E_MULTI_PASSWORD

test.use({ storageState: storageStateFor('multi') })

test.describe('active role', () => {
  test.skip(!iin || !password, 'E2E_MULTI_IIN and E2E_MULTI_PASSWORD must be set')

  test('switches permissions with the active role', async ({ page }) => {
    await page.goto('/')

    const select = page.getByLabel('Активная роль')

    await expect(select).toHaveValue('department_head')
    await expect(
      page.getByRole('navigation').getByRole('link', { name: 'Пользователи' }),
    ).toBeVisible()

    await select.selectOption('teacher')

    await expect(page.getByLabel('Активная роль')).toHaveValue('teacher')
    await expect(
      page.getByRole('navigation').getByRole('link', { name: 'Пользователи' }),
    ).toHaveCount(0)
    await expect(page.getByRole('navigation').getByRole('link', { name: 'Дневники' })).toBeVisible()

    await page.reload()

    await expect(page.getByLabel('Активная роль')).toHaveValue('teacher')
    await expect(
      page.getByRole('navigation').getByRole('link', { name: 'Пользователи' }),
    ).toHaveCount(0)

    await page.getByLabel('Активная роль').selectOption('department_head')

    await expect(page.getByLabel('Активная роль')).toHaveValue('department_head')
    await expect(
      page.getByRole('navigation').getByRole('link', { name: 'Пользователи' }),
    ).toBeVisible()
  })
})
