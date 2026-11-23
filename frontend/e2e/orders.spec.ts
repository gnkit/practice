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

test.describe('orders and assignments', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('admin creates an order and an assignment, then cancels it', async ({ page }) => {
    const tag = suffix()
    const typeName = `E2E Практика ${tag}`
    const orgName = `E2E Организация ${tag}`
    const orderNumber = `E2E-${tag}`

    await login(page)

    // Practice type
    await page.goto('/practice-types')
    await page.getByRole('button', { name: 'Добавить тип' }).click()
    let dialog = page.getByRole('dialog')
    await dialog.getByLabel('Код').fill(`E2E${tag}`)
    await dialog.getByLabel('Название (ru)').fill(typeName)
    await dialog.getByRole('button', { name: 'Сохранить' }).click()
    await expect(page.getByRole('cell', { name: typeName })).toBeVisible()

    // Institution
    await page.goto('/institutions')
    await page.getByRole('button', { name: 'Добавить организацию' }).click()
    dialog = page.getByRole('dialog')
    await dialog.getByLabel('Название', { exact: true }).fill(orgName)
    await dialog.getByRole('button', { name: 'Сохранить' }).click()
    await expect(page.getByRole('cell', { name: orgName })).toBeVisible()

    // Order
    await page.goto('/orders')
    await page.getByRole('button', { name: 'Добавить приказ' }).click()
    dialog = page.getByRole('dialog')
    await dialog.getByLabel('Номер').fill(orderNumber)
    await dialog.getByLabel('Дата').fill('2026-09-01')
    await dialog.getByRole('button', { name: 'Сохранить' }).click()
    await expect(page.getByRole('cell', { name: orderNumber })).toBeVisible()

    // Assignment
    await page.goto('/assignments')
    await page.getByRole('button', { name: 'Добавить назначение' }).click()
    dialog = page.getByRole('dialog')

    await dialog.getByLabel('Приказ', { exact: true }).selectOption({ label: `${orderNumber} от 2026-09-01` })
    await dialog.getByLabel('Студент').selectOption({ index: 1 })
    await dialog.getByLabel('Тип практики').selectOption({ label: typeName })
    await dialog.getByLabel('Организация').selectOption({ label: orgName })
    await dialog.getByLabel('Место практики').fill(orgName)
    await dialog.getByLabel('Начало').fill('2026-09-01')
    await dialog.getByLabel('Окончание').fill('2026-09-30')
    await dialog.getByLabel('Дедлайн сдачи').fill('2026-10-07')

    await dialog.getByRole('button', { name: 'Создать' }).click()

    const row = page.getByRole('row').filter({ hasText: orderNumber }).first()
    await expect(row).toBeVisible()
    await expect(row.getByText('Активно')).toBeVisible()

    // Cancel
    await row.getByRole('button', { name: 'Отменить' }).click()
    const confirm = page.getByRole('dialog')
    await confirm.getByRole('button', { name: 'Отменить назначение' }).click()

    await expect(page.getByText('Назначение отменено.')).toBeVisible()
    await expect(
      page.getByRole('row').filter({ hasText: orderNumber }).first().getByText('Отменено'),
    ).toBeVisible()
  })
})
