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

function suffix(): string {
  return Math.random().toString(36).replace(/[^a-z0-9]/g, '').slice(0, 6).toUpperCase()
}

function uniqueIin(): string {
  const random = Math.floor(Math.random() * 9) + 1
  const tail = String(Date.now()).slice(-11)

  return `${random}${tail}`
}

test.describe('orders and assignments', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('admin creates an order with a period and a bulk assignment', async ({ page }) => {
    const tag = suffix()
    const orgName = `E2E Организация ${tag}`
    const otherOrgName = `E2E Организация ${tag} Б`
    const orderNumber = `E2E-${tag}`

    await login(page)

    // Institutions, the second one is used while editing
    for (const name of [orgName, otherOrgName]) {
      await page.goto('/institutions')
      await page.getByRole('button', { name: 'Добавить организацию' }).click()
      const dialog = page.getByRole('dialog')
      await dialog.getByLabel('Название', { exact: true }).fill(name)
      await dialog.getByRole('button', { name: 'Сохранить' }).click()
      await expect(page.getByRole('cell', { name })).toBeVisible()
    }

    // Order with one period
    await page.goto('/orders')
    await page.getByRole('button', { name: 'Добавить приказ' }).click()
    let dialog = page.getByRole('dialog')
    await dialog.getByLabel('Номер').fill(orderNumber)
    await dialog.getByRole('button', { name: 'Добавить период' }).click()
    await dialog.getByLabel('С', { exact: true }).fill('2026-01-19')
    await dialog.getByLabel('По', { exact: true }).fill('2026-02-01')
    await dialog.getByRole('button', { name: 'Сохранить' }).click()

    await expect(page.getByRole('cell', { name: orderNumber })).toBeVisible()
    await expect(
      page.getByRole('cell', { name: /19\.01\.2026 — 01\.02\.2026/ }).first(),
    ).toBeVisible()

    // Tutor: a university teacher
    const tutorIin = uniqueIin()
    const tutorName = `E2E Тьютор ${tag}`

    await page.goto('/users')
    await page.getByRole('button', { name: 'Добавить пользователя' }).click()
    dialog = page.getByRole('dialog')
    await dialog.getByLabel('ИИН').fill(tutorIin)
    await dialog.getByLabel('Роль').selectOption({ label: 'Преподаватель' })
    await dialog.getByLabel('Фамилия').fill('E2E')
    await dialog.getByLabel('Имя').fill(`Тьютор ${tag}`)
    await dialog.getByRole('button', { name: 'Создать' }).click()

    dialog = page.getByRole('dialog')
    await expect(dialog.getByRole('heading', { name: 'Код активации' })).toBeVisible()
    await dialog.getByRole('button', { name: 'Закрыть', exact: true }).click()
    await expect(page.getByText('Пользователь создан. Выдайте код активации.')).toBeVisible()

    // Bulk assignment: the period fills the dates
    await page.goto('/assignments')
    await page.getByRole('button', { name: 'Добавить назначение' }).click()
    dialog = page.getByRole('dialog')

    await dialog.getByLabel('Приказ', { exact: true }).selectOption({ label: orderNumber })
    await dialog
      .getByLabel('Период из приказа')
      .selectOption({ label: '19.01.2026 — 01.02.2026' })
    await dialog.getByLabel('Организация').selectOption({ label: orgName })
    await dialog.getByLabel('Тьютор').selectOption({ label: `${tutorName} · ${tutorIin}` })

    await dialog.getByRole('checkbox').first().check()
    await dialog.getByRole('button', { name: 'Проверить' }).click()

    await expect(dialog.getByText(/Будет создано: 1/)).toBeVisible()
    await dialog.getByRole('button', { name: 'Создать 1' }).click()

    await expect(page.getByText('Создано назначений: 1. Пропущено: 0.')).toBeVisible()

    const row = page.getByRole('row').filter({ hasText: orderNumber }).first()
    await expect(row).toBeVisible()
    await expect(row).toContainText(orgName)

    // The diary was created together with the assignment
    await page.goto('/diaries')
    await expect(page.getByRole('cell', { name: orderNumber }).first()).toBeVisible()

    // Edit: switch the institution
    await page.goto('/assignments')
    const editedRow = page.getByRole('row').filter({ hasText: orderNumber }).first()
    await editedRow.getByRole('button', { name: 'Изменить' }).click()
    dialog = page.getByRole('dialog')
    await expect(dialog.getByRole('heading', { name: 'Изменить назначение' })).toBeVisible()
    await dialog.getByLabel('Организация').selectOption({ label: otherOrgName })
    await dialog.getByRole('button', { name: 'Сохранить' }).click()

    await expect(page.getByText('Назначение обновлено.')).toBeVisible()
    await expect(editedRow).toContainText(otherOrgName)

    // Delete
    await editedRow.getByRole('button', { name: 'Удалить' }).click()
    dialog = page.getByRole('dialog')
    await expect(dialog.getByRole('heading', { name: 'Удалить назначение?' })).toBeVisible()
    await dialog.getByRole('button', { name: 'Удалить', exact: true }).click()

    await expect(page.getByText('Назначение удалено.')).toBeVisible()
    await expect(page.getByRole('row').filter({ hasText: orderNumber })).toHaveCount(0)
  })
})
