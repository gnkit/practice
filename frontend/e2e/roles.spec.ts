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

function randomSuffix(): string {
  return Math.random()
    .toString(36)
    .replace(/[^a-z]/g, '')
    .slice(0, 6)
}

test.describe('roles matrix', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('admin creates a role, grants a permission and deletes it', async ({ page }) => {
    const suffix = randomSuffix()
    const roleName = `role_${suffix}`
    const roleLabel = `E2E ${suffix}`

    await login(page)
    await page.getByRole('link', { name: 'Роли и права' }).click()
    await expect(page.getByRole('heading', { name: 'Роли и права', level: 1 })).toBeVisible()

    await page.getByRole('button', { name: 'Добавить роль' }).click()
    let dialog = page.getByRole('dialog')
    await dialog.getByLabel('Имя (латиницей)').fill(roleName)
    await dialog.getByLabel('Название').fill(roleLabel)
    await dialog.getByRole('button', { name: 'Сохранить' }).click()

    const header = page.getByRole('columnheader').filter({ hasText: roleLabel })
    await expect(header).toBeVisible()

    const checkbox = page.getByLabel(`${roleLabel}: Просмотр справочников`)
    await expect(checkbox).not.toBeChecked()
    await checkbox.check()

    await page.getByRole('button', { name: 'Сохранить' }).click()
    await expect(page.getByText('Матрица прав сохранена.')).toBeVisible()

    await page.reload()
    await expect(page.getByLabel(`${roleLabel}: Просмотр справочников`)).toBeChecked()

    const freshHeader = page.getByRole('columnheader').filter({ hasText: roleLabel })
    await freshHeader.getByRole('button', { name: 'Удалить' }).click()

    dialog = page.getByRole('dialog')
    await expect(dialog.getByRole('heading', { name: 'Удалить роль?' })).toBeVisible()
    await dialog.getByRole('button', { name: 'Удалить' }).click()

    await expect(page.getByRole('columnheader').filter({ hasText: roleLabel })).toHaveCount(0)
  })
})
