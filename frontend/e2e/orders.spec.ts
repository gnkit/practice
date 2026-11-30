import { expect, test, type Locator, type Page } from '@playwright/test'

const iin = process.env.E2E_IIN
const password = process.env.E2E_PASSWORD

const PERIOD_LABEL = '19.01.2026 — 01.02.2026'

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

async function createInstitution(page: Page, name: string) {
  await page.goto('/institutions')
  await page.getByRole('button', { name: 'Добавить организацию' }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Название', { exact: true }).fill(name)
  await dialog.getByRole('button', { name: 'Сохранить' }).click()
  await expect(page.getByRole('cell', { name })).toBeVisible()
}

async function createOrder(page: Page, number: string) {
  await page.goto('/orders')
  await page.getByRole('button', { name: 'Добавить приказ' }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Номер').fill(number)
  await dialog.getByRole('button', { name: 'Добавить период' }).click()
  await dialog.getByLabel('С', { exact: true }).fill('2026-01-19')
  await dialog.getByLabel('По', { exact: true }).fill('2026-02-01')
  await dialog.getByRole('button', { name: 'Сохранить' }).click()
  await expect(page.getByRole('cell', { name: number })).toBeVisible()
}

async function createTutor(page: Page, tag: string): Promise<{ iin: string; label: string }> {
  const tutorIin = uniqueIin()
  const tutorName = `E2E Тьютор ${tag}`

  await page.goto('/users')
  await page.getByRole('button', { name: 'Добавить пользователя' }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('ИИН').fill(tutorIin)
  await dialog.getByLabel('Сотрудник').check()
  await dialog.getByLabel('Преподаватель').check()
  await dialog.getByLabel('Фамилия').fill('E2E')
  await dialog.getByLabel('Имя').fill(`Тьютор ${tag}`)
  await dialog.getByRole('button', { name: 'Создать' }).click()

  const invitation = page.getByRole('dialog')
  await expect(invitation.getByRole('heading', { name: 'Код активации' })).toBeVisible()
  await invitation.getByRole('button', { name: 'Закрыть', exact: true }).click()
  await expect(page.getByText('Пользователь создан. Выдайте код активации.')).toBeVisible()

  return { iin: tutorIin, label: `${tutorName} · ${tutorIin}` }
}

async function openBulkAssignment(
  page: Page,
  data: { orderNumber: string; orgName: string; tutorLabel: string },
) {
  await page.goto('/assignments')
  await page.getByRole('button', { name: 'Массовое назначение' }).click()

  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Приказ', { exact: true }).selectOption({ label: data.orderNumber })
  await dialog.getByLabel('Период из приказа').selectOption({ label: PERIOD_LABEL })
  await dialog.getByLabel('Организация').selectOption({ label: data.orgName })
  await dialog.getByLabel('Тьютор').selectOption({ label: data.tutorLabel })
  await dialog.getByRole('checkbox').first().check()

  return dialog
}

async function createFromPreview(dialog: Locator) {
  const confirmOverlap = dialog.getByLabel('Создать несмотря на пересечения по датам')

  if (await confirmOverlap.isVisible()) {
    await confirmOverlap.check()
  }

  await dialog.getByRole('button', { name: /^Создать \d+$/ }).click()
}

test.describe('orders and assignments', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('admin creates a single assignment with a diary', async ({ page }) => {
    const tag = suffix()
    const orgName = `E2E Организация ${tag}`
    const orderNumber = `E2E-S-${tag}`

    await login(page)

    await createInstitution(page, orgName)
    await createOrder(page, orderNumber)
    const tutor = await createTutor(page, tag)

    await page.goto('/assignments')
    await page.getByRole('button', { name: 'Одно назначение' }).click()

    const dialog = page.getByRole('dialog')
    await expect(dialog.getByRole('heading', { name: 'Одно назначение' })).toBeVisible()
    await dialog.getByLabel('Приказ', { exact: true }).selectOption({ label: orderNumber })
    await dialog.getByLabel('Период из приказа').selectOption({ label: PERIOD_LABEL })
    await dialog.getByLabel('Организация').selectOption({ label: orgName })
    await dialog.getByLabel('Тьютор').selectOption({ label: tutor.label })
    await dialog.getByRole('radio').first().check()
    await dialog.getByRole('button', { name: 'Создать назначение' }).click()

    await expect(page.getByText('Назначение создано вместе с дневником.')).toBeVisible()

    const row = page.getByRole('row').filter({ hasText: orderNumber }).first()
    await expect(row).toBeVisible()
    await expect(row).toContainText(orgName)

    await page.goto('/diaries')
    await expect(
      page.getByRole('row').filter({ hasText: orderNumber }).first(),
    ).toBeVisible()
  })

  test('admin creates an order with a period and a bulk assignment', async ({ page }) => {
    const tag = suffix()
    const orgName = `E2E Организация ${tag}`
    const otherOrgName = `E2E Организация ${tag} Б`
    const orderNumber = `E2E-${tag}`

    await login(page)

    await createInstitution(page, orgName)
    await createInstitution(page, otherOrgName)
    await createOrder(page, orderNumber)

    const tutor = await createTutor(page, tag)
    let dialog = await openBulkAssignment(page, {
      orderNumber,
      orgName,
      tutorLabel: tutor.label,
    })

    await dialog.getByRole('button', { name: 'Проверить' }).click()
    await expect(dialog.getByText(/К созданию: 1/)).toBeVisible()
    await createFromPreview(dialog)

    await expect(page.getByText('Создано назначений: 1. Пропущено: 0.')).toBeVisible()

    const row = page.getByRole('row').filter({ hasText: orderNumber }).first()
    await expect(row).toBeVisible()
    await expect(row).toContainText(orgName)

    // The diary was created together with the assignment
    await page.goto('/diaries')
    const diaryRow = page.getByRole('row').filter({ hasText: orderNumber }).first()
    await expect(diaryRow).toBeVisible()
    await diaryRow.getByRole('link', { name: 'Открыть' }).click()

    // Date change asks for confirmation and recalculates weeks
    await expect(page.getByRole('heading', { name: 'Период практики' })).toBeVisible()
    await page.getByLabel('По', { exact: true }).fill('2026-02-08')
    await page.getByRole('button', { name: 'Сохранить период' }).click()

    const confirm = page.getByRole('dialog')
    await expect(confirm.getByRole('heading', { name: 'Изменить период практики?' })).toBeVisible()
    await confirm.getByRole('button', { name: 'Сохранить', exact: true }).click()
    await expect(page.getByText('Период обновлён, недели пересчитаны.')).toBeVisible()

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

    // Delete removes the assignment and its diary
    await editedRow.getByRole('button', { name: 'Удалить' }).click()
    dialog = page.getByRole('dialog')
    await expect(dialog.getByRole('heading', { name: 'Удалить назначение?' })).toBeVisible()
    await dialog.getByRole('button', { name: 'Удалить', exact: true }).click()

    await expect(page.getByText('Назначение удалено.')).toBeVisible()
    await expect(page.getByRole('row').filter({ hasText: orderNumber })).toHaveCount(0)

    await page.goto('/diaries')
    await expect(page.getByRole('cell', { name: orderNumber })).toHaveCount(0)
  })

  test('overlap in another institution needs explicit confirmation', async ({ page }) => {
    const tag = suffix()
    const firstOrder = `E2E-A-${tag}`
    const secondOrder = `E2E-B-${tag}`
    const firstOrg = `E2E Организация ${tag} A`
    const secondOrg = `E2E Организация ${tag} B`

    await login(page)

    await createInstitution(page, firstOrg)
    await createInstitution(page, secondOrg)
    await createOrder(page, firstOrder)
    await createOrder(page, secondOrder)

    const tutor = await createTutor(page, tag)

    let dialog = await openBulkAssignment(page, {
      orderNumber: firstOrder,
      orgName: firstOrg,
      tutorLabel: tutor.label,
    })
    await dialog.getByRole('button', { name: 'Проверить' }).click()
    await expect(dialog.getByText(/К созданию: 1/)).toBeVisible()
    await createFromPreview(dialog)
    await expect(page.getByText('Создано назначений: 1. Пропущено: 0.')).toBeVisible()

    dialog = await openBulkAssignment(page, {
      orderNumber: secondOrder,
      orgName: secondOrg,
      tutorLabel: tutor.label,
    })
    await dialog.getByRole('button', { name: 'Проверить' }).click()
    await expect(dialog.getByText(/предупреждений: 1/)).toBeVisible()

    const confirmOverlap = dialog.getByLabel('Создать несмотря на пересечения по датам')
    await expect(confirmOverlap).toBeVisible()
    await confirmOverlap.check()
    await dialog.getByRole('button', { name: /^Создать \d+$/ }).click()

    await expect(page.getByText('Создано назначений: 1. Пропущено: 0.')).toBeVisible()
    await expect(page.getByRole('row').filter({ hasText: secondOrder })).toHaveCount(1)
  })
})
