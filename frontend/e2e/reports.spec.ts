import { expect, test } from '@playwright/test'
import { storageStateFor } from './auth-state'

const iin = process.env.E2E_IIN
const password = process.env.E2E_PASSWORD

test.use({ storageState: storageStateFor('admin') })

test.describe('reports', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('admin opens every report and sees the export action', async ({ page }) => {
    await page.goto('/')

    await page.getByRole('link', { name: 'Успеваемость' }).click()
    await expect(page).toHaveURL(/\/reports\/performance$/)
    await expect(page.getByRole('heading', { name: 'Успеваемость и отстающие' })).toBeVisible()
    await expect(page.getByLabel('Мин. просрочено')).toHaveValue('1')
    await expect(page.getByRole('link', { name: 'Экспорт в Excel' })).toBeVisible()

    await page.getByLabel('Статус').selectOption('graded')
    await expect(page.getByLabel('Мин. просрочено')).toHaveValue('0')

    const downloadPromise = page.waitForEvent('download')
    await page.getByRole('link', { name: 'Экспорт в Excel' }).click()
    const download = await downloadPromise
    expect(download.suggestedFilename()).toMatch(/\.xlsx$/)

    await page.getByRole('link', { name: 'Ведомость' }).click()
    await expect(page).toHaveURL(/\/reports\/grade-sheet$/)
    await expect(page.getByRole('heading', { name: 'Ведомость оценок' })).toBeVisible()

    await page.getByRole('link', { name: 'Прогресс факультетов' }).click()
    await expect(page).toHaveURL(/\/reports\/faculty-progress$/)
    await expect(page.getByRole('heading', { name: 'Прогресс по факультетам' })).toBeVisible()
  })
})
