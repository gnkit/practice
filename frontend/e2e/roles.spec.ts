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
  return Math.random().toString(36).replace(/[^a-z0-9]/g, '').slice(0, 6)
}

test.describe('roles matrix', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('admin creates a role, grants a permission and deletes it', async ({ page }) => {
    const suffix = randomSuffix()
    const roleName = `E2E ${suffix}`

    await login(page)
    await page.getByRole('link', { name: 'Роли и права' }).click()
    await expect(page.getByRole('heading', { name: 'Роли и права', level: 1 })).toBeVisible()

    await page.getByRole('button', { name: 'Добавить роль' }).click()
    let dialog = page.getByRole('dialog')
    await dialog.getByLabel('Название').fill(roleName)
    await dialog.getByRole('button', { name: 'Сохранить' }).click()

    const header = page.getByRole('columnheader').filter({ hasText: roleName })
    await expect(header).toBeVisible()

    const checkbox = page.getByLabel(`${roleName}: Просмотр справочников`)
    await expect(checkbox).not.toBeChecked()
    await checkbox.check()

    await page.getByRole('button', { name: 'Сохранить' }).click()
    await expect(page.getByText('Матрица прав сохранена.')).toBeVisible()

    await page.reload()
    await expect(page.getByLabel(`${roleName}: Просмотр справочников`)).toBeChecked()

    const freshHeader = page.getByRole('columnheader').filter({ hasText: roleName })
    await freshHeader.getByRole('button', { name: 'Удалить' }).click()

    dialog = page.getByRole('dialog')
    await expect(dialog.getByRole('heading', { name: 'Удалить роль?' })).toBeVisible()
    await dialog.getByRole('button', { name: 'Удалить' }).click()

    // The toast proves the request finished; a bare "column disappeared"
    // check could pass during a refetch and cancel the request on teardown.
    await expect(page.getByText('Роль удалена.')).toBeVisible()
    await expect(page.getByRole('columnheader').filter({ hasText: roleName })).toHaveCount(0)
  })

  test('system roles have no rename or delete actions', async ({ page }) => {
    await login(page)
    await page.goto('/roles')

    const adminHeader = page.getByRole('columnheader').filter({ hasText: 'Администратор' })
    await expect(adminHeader).toBeVisible()
    await expect(adminHeader.getByRole('button', { name: 'Удалить' })).toHaveCount(0)
    await expect(adminHeader.getByRole('button', { name: 'Переименовать' })).toHaveCount(0)
  })
})
