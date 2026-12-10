import { expect, test } from '@playwright/test'
import { storageStateFor } from './auth-state'

const iin = process.env.E2E_IIN
const password = process.env.E2E_PASSWORD

const csv = ['ИИН;Фамилия;Имя', '990101309999;Тестов;Импорт', '123;Плохой;Иин'].join('\n')

test.use({ storageState: storageStateFor('admin') })

test.describe('imports', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('admin previews a student file without applying it', async ({ page }) => {
    await page.goto('/')
    await page.getByRole('link', { name: 'Импорт' }).click()

    await expect(page.getByRole('heading', { name: 'Импорт', level: 1 })).toBeVisible()

    await page.getByLabel('Файл').setInputFiles({
      name: 'students.csv',
      mimeType: 'text/csv',
      buffer: Buffer.from(csv, 'utf-8'),
    })

    await page.getByRole('button', { name: 'Проверить файл' }).click()

    await expect(page.getByText(/Создать: 1/)).toBeVisible()
    await expect(page.getByText(/Ошибки: 1/)).toBeVisible()
    await expect(page.getByRole('cell', { name: 'Тестов Импорт' })).toBeVisible()
    await expect(page.getByRole('cell', { name: 'Ошибка' })).toBeVisible()

    // Preview only: nothing is committed in the E2E run.
    await expect(page.getByRole('button', { name: 'Применить импорт' })).toBeVisible()
  })

  test('temporary import table shows the error reason', async ({ page }) => {
    await page.goto('/')
    await page.goto('/imports')

    await page.getByLabel('Файл').setInputFiles({
      name: 'students.csv',
      mimeType: 'text/csv',
      buffer: Buffer.from(csv, 'utf-8'),
    })
    await page.getByRole('button', { name: 'Проверить файл' }).click()

    await expect(page.getByText('ИИН должен содержать 12 цифр.')).toBeVisible()
  })
})
