import { expect, test } from '@playwright/test'
import { storageStateFor } from './auth-state'

const iin = process.env.E2E_IIN
const password = process.env.E2E_PASSWORD

test.use({ storageState: storageStateFor('admin') })

test.describe('sidebar navigation', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('desktop sidebar leads to reference data', async ({ page }) => {
    await page.goto('/')

    await expect(page.getByRole('link', { name: 'Факультеты' })).toBeVisible()
    await page.getByRole('link', { name: 'Факультеты' }).click()

    await expect(page).toHaveURL(/\/reference\/faculties$/)
    await expect(page.getByRole('heading', { name: 'Факультеты' })).toBeVisible()

    await page.getByRole('link', { name: 'Группы', exact: true }).click()
    await expect(page).toHaveURL(/\/reference\/groups$/)
  })

  test('active section is highlighted', async ({ page }) => {
    await page.goto('/')
    await page.getByRole('link', { name: 'Кафедры' }).click()

    await expect(page.getByRole('link', { name: 'Кафедры' })).toHaveClass(/bg-muted/)
  })

  test('mobile header opens the navigation drawer', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 })
    await page.goto('/')

    await expect(page.getByRole('button', { name: 'Открыть меню' })).toBeVisible()
    await page.getByRole('button', { name: 'Открыть меню' }).click()

    const drawer = page.getByRole('dialog')
    await expect(drawer.getByRole('link', { name: 'Кафедры' })).toBeVisible()

    await drawer.getByRole('link', { name: 'Кафедры' }).click()
    await expect(page).toHaveURL(/\/reference\/departments$/)
  })
})
