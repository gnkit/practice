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

  test('admin creates an assignment with a tutor, edits and deletes it', async ({ page }) => {
    const tag = suffix()
    const typeName = `E2E Практика ${tag}`
    const orgName = `E2E Организация ${tag}`
    const otherOrgName = `E2E Организация ${tag} Б`
    const orderNumber = `E2E-${tag}`

    await login(page)

    // Practice type: names only
    await page.goto('/practice-types')
    await page.getByRole('button', { name: 'Добавить тип' }).click()
    let dialog = page.getByRole('dialog')
    await dialog.getByLabel('Название (ru)').fill(typeName)
    await dialog.getByRole('button', { name: 'Сохранить' }).click()
    await expect(page.getByRole('cell', { name: typeName })).toBeVisible()

    // Institution, plus a second one to switch to while editing
    for (const name of [orgName, otherOrgName]) {
      await page.goto('/institutions')
      await page.getByRole('button', { name: 'Добавить организацию' }).click()
      dialog = page.getByRole('dialog')
      await dialog.getByLabel('Название', { exact: true }).fill(name)
      await dialog.getByRole('button', { name: 'Сохранить' }).click()
      await expect(page.getByRole('cell', { name })).toBeVisible()
    }

    // Order: number only
    await page.goto('/orders')
    await page.getByRole('button', { name: 'Добавить приказ' }).click()
    dialog = page.getByRole('dialog')
    await dialog.getByLabel('Номер').fill(orderNumber)
    await dialog.getByRole('button', { name: 'Сохранить' }).click()
    await expect(page.getByRole('cell', { name: orderNumber })).toBeVisible()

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

    // Assignment: order, student, institution, tutor
    await page.goto('/assignments')
    await page.getByRole('button', { name: 'Добавить назначение' }).click()
    dialog = page.getByRole('dialog')

    await dialog.getByLabel('Приказ', { exact: true }).selectOption({ label: orderNumber })
    await dialog.getByLabel('Студент').selectOption({ index: 1 })
    await dialog.getByLabel('Организация').selectOption({ label: orgName })
    await dialog.getByLabel('Тьютор').selectOption({ label: `${tutorName} · ${tutorIin}` })

    await dialog.getByRole('button', { name: 'Создать' }).click()

    const row = page.getByRole('row').filter({ hasText: orderNumber }).first()
    await expect(row).toBeVisible()
    await expect(row).toContainText(orgName)
    await expect(row).toContainText(tutorName)

    // Edit: switch the institution, the tutor stays
    await row.getByRole('button', { name: 'Изменить' }).click()
    dialog = page.getByRole('dialog')
    await expect(dialog.getByRole('heading', { name: 'Изменить назначение' })).toBeVisible()
    await dialog.getByLabel('Организация').selectOption({ label: otherOrgName })
    await dialog.getByRole('button', { name: 'Сохранить' }).click()

    await expect(page.getByText('Назначение обновлено.')).toBeVisible()
    await expect(row).toContainText(otherOrgName)

    // Delete
    await row.getByRole('button', { name: 'Удалить' }).click()
    dialog = page.getByRole('dialog')
    await expect(dialog.getByRole('heading', { name: 'Удалить назначение?' })).toBeVisible()
    await dialog.getByRole('button', { name: 'Удалить', exact: true }).click()

    await expect(page.getByText('Назначение удалено.')).toBeVisible()
    await expect(page.getByRole('row').filter({ hasText: orderNumber })).toHaveCount(0)
  })
})
