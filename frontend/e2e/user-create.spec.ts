import { expect, test } from '@playwright/test'
import { storageStateFor } from './auth-state'

const iin = process.env.E2E_IIN
const password = process.env.E2E_PASSWORD

function uniqueIin(): string {
  const random = Math.floor(Math.random() * 9) + 1
  const tail = String(Date.now()).slice(-11)

  return `${random}${tail}`
}

test.use({ storageState: storageStateFor('admin') })

test.describe('manual user creation', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('admin creates a user and sees the initial-password notice', async ({ page }) => {
    const newIin = uniqueIin()

    await page.goto('/')
    await page.goto('/users')

    await page.getByRole('button', { name: 'Добавить пользователя' }).click()

    let dialog = page.getByRole('dialog')
    await expect(dialog.getByRole('heading', { name: 'Новый пользователь' })).toBeVisible()

    await dialog.getByRole('button', { name: 'Создать' }).click()
    await expect(dialog.getByText('ИИН состоит из 12 цифр')).toBeVisible()

    await dialog.getByLabel('ИИН').fill(newIin)
    await dialog.getByLabel('Фамилия').fill('E2E')
    await dialog.getByLabel('Имя').fill('Новый')
    await dialog.getByRole('button', { name: 'Создать' }).click()

    // Staff-created accounts are active; the dialog explains the shared
    // initial password and offers an optional email link.
    dialog = page.getByRole('dialog')
    await expect(dialog.getByRole('heading', { name: 'Приглашение' })).toBeVisible()
    await expect(dialog.getByText('Пользователь входит с начальным паролем')).toBeVisible()
    await expect(dialog.getByText(/^\d{6}$/)).toHaveCount(0)

    await dialog.getByRole('button', { name: 'Закрыть', exact: true }).click()
  })
})
