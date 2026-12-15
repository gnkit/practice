import { expect, test, type Page } from '@playwright/test'
import { storageStateFor } from './auth-state'

const iin = process.env.E2E_IIN
const password = process.env.E2E_PASSWORD

test.use({ storageState: storageStateFor('admin') })

async function deleteRow(page: Page, name: string) {
  const row = page.getByRole('row').filter({ hasText: name })
  await row.getByRole('button', { name: 'Удалить' }).click()

  const dialog = page.getByRole('dialog')
  await expect(dialog).toBeVisible()
  await dialog.getByRole('button', { name: 'Удалить' }).click()

  // The dialog closes only after a successful delete; on 409 it stays open.
  await expect(dialog).toHaveCount(0)
  await expect(page.getByRole('cell', { name })).toHaveCount(0)
}

test.describe('reference data', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('admin creates, edits and deletes a faculty', async ({ page }) => {
    const stamp = Date.now().toString().slice(-6)
    const name = `E2E Факультет ${stamp}`
    const renamed = `${name} (изм.)`

    await page.goto('/')
    await page.goto('/reference/faculties')

    await page.getByRole('button', { name: 'Добавить факультет' }).click()
    let dialog = page.getByRole('dialog')
    await dialog.getByLabel('Название (ru)').fill(name)
    await dialog.getByRole('button', { name: 'Сохранить' }).click()

    await expect(page.getByRole('cell', { name })).toBeVisible()

    const row = page.getByRole('row').filter({ hasText: name })
    await row.getByRole('button', { name: 'Изменить' }).click()

    dialog = page.getByRole('dialog')
    await dialog.getByLabel('Название (ru)').fill(renamed)
    await dialog.getByRole('button', { name: 'Сохранить' }).click()

    await expect(page.getByRole('cell', { name: renamed })).toBeVisible()

    await deleteRow(page, renamed)
  })

  test('faculty with a department cannot be deleted', async ({ page }) => {
    const stamp = Date.now().toString().slice(-6)
    const faculty = `E2E Фак. ${stamp}`
    const department = `E2E Каф. ${stamp}`

    await page.goto('/')

    await page.goto('/reference/faculties')
    await page.getByRole('button', { name: 'Добавить факультет' }).click()
    let dialog = page.getByRole('dialog')
    await dialog.getByLabel('Название (ru)').fill(faculty)
    await dialog.getByRole('button', { name: 'Сохранить' }).click()
    await expect(page.getByRole('cell', { name: faculty })).toBeVisible()

    await page.goto('/reference/departments')
    await page.getByRole('button', { name: 'Добавить кафедру' }).click()
    dialog = page.getByRole('dialog')
    await dialog.getByLabel('Факультет', { exact: true }).selectOption({ label: faculty })
    await dialog.getByLabel('Название (ru)').fill(department)
    await dialog.getByRole('button', { name: 'Сохранить' }).click()
    await expect(page.getByRole('cell', { name: department })).toBeVisible()

    await page.goto('/reference/faculties')
    const row = page.getByRole('row').filter({ hasText: faculty })
    await row.getByRole('button', { name: 'Удалить' }).click()

    dialog = page.getByRole('dialog')
    await dialog.getByRole('button', { name: 'Удалить' }).click()
    await expect(dialog.getByText('Нельзя удалить факультет')).toBeVisible()
    await dialog.getByRole('button', { name: 'Отмена' }).click()

    // Cleanup: department first, then the faculty.
    await page.goto('/reference/departments')
    await deleteRow(page, department)

    await page.goto('/reference/faculties')
    await deleteRow(page, faculty)
  })
})

test.describe('reference data (read-only role)', () => {
  test.use({ storageState: storageStateFor('dean') })

  test('non-writer role does not see write actions', async ({ page }) => {
    test.skip(
      !process.env.E2E_DEAN_IIN || !process.env.E2E_DEAN_PASSWORD,
      'E2E_DEAN_IIN and E2E_DEAN_PASSWORD must be set',
    )

    await page.goto('/reference/faculties')

    await expect(page.getByRole('button', { name: 'Добавить факультет' })).toHaveCount(0)
  })
})
