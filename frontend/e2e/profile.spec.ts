import { expect, test } from '@playwright/test'
import { storageStateFor } from './auth-state'

const iin = process.env.E2E_IIN
const password = process.env.E2E_PASSWORD

test.use({ storageState: storageStateFor('admin') })

test.describe('profile editing', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('admin opens the profile dialog from the users list', async ({ page }) => {
    await page.goto('/')
    await page.goto('/users')
    await page.getByLabel('Поиск', { exact: true }).fill(iin!)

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
    await page.goto('/')
    await page.goto('/profile')

    const field = page.getByLabel('Email')
    const original = await field.inputValue()

    const saved = page.waitForResponse(
      (response) =>
        response.url().endsWith('/api/v1/auth/me') && response.request().method() === 'PATCH',
    )
    await field.fill('e2e-admin@example.com')
    await page.getByRole('button', { name: 'Сохранить', exact: true }).click()
    expect((await saved).status()).toBe(200)

    // Reload instead of trusting the toast: two saves in a row would
    // otherwise match the same notification.
    await page.reload()
    await expect(page.getByLabel('Email')).toHaveValue('e2e-admin@example.com')

    const restored = page.waitForResponse(
      (response) =>
        response.url().endsWith('/api/v1/auth/me') && response.request().method() === 'PATCH',
    )
    await page.getByLabel('Email').fill(original)
    await page.getByRole('button', { name: 'Сохранить', exact: true }).click()
    expect((await restored).status()).toBe(200)

    await page.reload()
    await expect(page.getByLabel('Email')).toHaveValue(original)
  })

  test('profile page shows read-only identity', async ({ page }) => {
    await page.goto('/')
    await page.goto('/profile')

    await expect(page.getByRole('heading', { name: 'Профиль', level: 1 })).toBeVisible()
    await expect(page.getByText(iin!)).toBeVisible()
    await expect(page.getByText('Только для чтения')).toBeVisible()
  })
})
