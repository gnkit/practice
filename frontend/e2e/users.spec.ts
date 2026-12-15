import { expect, test } from '@playwright/test'
import { storageStateFor } from './auth-state'

const iin = process.env.E2E_IIN
const password = process.env.E2E_PASSWORD

test.use({ storageState: storageStateFor('admin') })

test.describe('users', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('admin sees the users list and filters by role', async ({ page }) => {
    await page.goto('/')
    await page.getByRole('navigation').getByRole('link', { name: 'Пользователи' }).click()

    const adminRow = page.getByRole('row').filter({ hasText: iin! })

    await expect(page.getByRole('heading', { name: 'Пользователи', level: 1 })).toBeVisible()
    await page.getByLabel('Поиск', { exact: true }).fill(iin!)
    await expect(adminRow.first()).toBeVisible()

    await page.getByLabel('Роль', { exact: true }).selectOption({ label: 'Декан' })
    await expect(adminRow).toHaveCount(0)

    await page.getByLabel('Роль', { exact: true }).selectOption({ label: 'Администратор' })
    await expect(adminRow.first()).toBeVisible()
  })

  test('role dialog requires a reason', async ({ page }) => {
    await page.goto('/')
    await page.goto('/users')
    await page.getByLabel('Поиск', { exact: true }).fill(iin!)

    const row = page.getByRole('row').filter({ hasText: iin! })
    await row.getByRole('button', { name: 'Роль', exact: true }).click()

    const dialog = page.getByRole('dialog')
    await expect(dialog).toBeVisible()
    await dialog.getByRole('button', { name: 'Сменить роль' }).click()

    await expect(dialog.getByText('Опишите причину, минимум 5 символов')).toBeVisible()
    await dialog.getByRole('button', { name: 'Отмена' }).click()
  })
})
