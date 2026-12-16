import { expect, test, type Locator, type Page } from '@playwright/test'
import { pickDate } from './date-field'
import { selectActiveTutor } from './demo-cast'
import { pickRemoteOption } from './remote-select'
import { storageStateFor } from './auth-state'
import { flushCleanup, trackCleanup } from './cleanup'

const iin = process.env.E2E_IIN
const password = process.env.E2E_PASSWORD

const PERIOD_LABEL = '19.01.2026 — 01.02.2026'

test.use({ storageState: storageStateFor('admin') })
test.afterEach(async ({ page }) => {
  await flushCleanup(page)
})

function suffix(): string {
  return Math.random()
    .toString(36)
    .replace(/[^a-z0-9]/g, '')
    .slice(0, 6)
    .toUpperCase()
}

async function createInstitution(page: Page, name: string) {
  await page.goto('/institutions')
  await page.getByRole('button', { name: 'Добавить организацию' }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Название', { exact: true }).fill(name)

  // The list is ordered by name and paginated, so the created row is not
  // guaranteed to be on page one on a reused dev database. The 201 response
  // and the dialog closing are the deterministic success signals.
  const created = page.waitForResponse(
    (response) =>
      response.url().endsWith('/api/v1/institutions') && response.request().method() === 'POST',
  )
  await dialog.getByRole('button', { name: 'Сохранить' }).click()
  const response = await created
  expect(response.status()).toBe(201)
  const body = await response.json()
  trackCleanup(`/api/v1/institutions/${body.data.id}`)
  await expect(dialog).toHaveCount(0)
}

// The constructor has no order-number field (the number is assigned when
// signing, 128/D8), so these specs seed a draft via the API from the
// authenticated page and locate it by its unique title/period/org until it
// is signed. The constructor UI itself is covered by order-editor.spec.ts;
// the assignment flows below stay UI-driven.
async function createOrder(page: Page, number: string) {
  await page.goto('/orders')

  const orderTitle = `E2E приказ ${number}`

  const created = await page.evaluate(
    async ({ title }) => {
      const xsrf = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
      const headers = {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-XSRF-TOKEN': xsrf,
      }
      const orderResponse = await fetch('/api/v1/orders', {
        method: 'POST',
        credentials: 'include',
        headers,
        body: JSON.stringify({
          type: 'direction',
          academic_year: '2025-2026',
          title,
          preamble: 'БҰЙЫРАМЫН:',
          signatory_label: 'E2E Подписант',
        }),
      })
      const orderBody = await orderResponse.json()

      if (orderResponse.status !== 201) {
        return { status: orderResponse.status, body: orderBody, sectionStatus: 0 }
      }

      const sectionResponse = await fetch(`/api/v1/orders/${orderBody.data.id}/sections`, {
        method: 'POST',
        credentials: 'include',
        headers,
        body: JSON.stringify({
          number_label: '1',
          body: 'Практика {period}',
          starts_on: '2026-01-19',
          ends_on: '2026-02-01',
        }),
      })

      return {
        status: orderResponse.status,
        body: orderBody,
        sectionStatus: sectionResponse.status,
      }
    },
    { title: orderTitle },
  )

  expect(created.status, JSON.stringify(created.body)).toBe(201)
  expect(created.sectionStatus).toBe(201)
  trackCleanup(`/api/v1/orders/${created.body.data.id}`)
}

function orderOptionLabel(orderNumber: string): string {
  return `E2E приказ ${orderNumber}`
}

async function openBulkAssignment(page: Page, data: { orderNumber: string; orgName: string }) {
  await page.goto('/assignments')
  await page.getByRole('button', { name: 'Массовое назначение' }).click()

  const dialog = page.getByRole('dialog')
  await pickRemoteOption(dialog, 'Приказ', orderOptionLabel(data.orderNumber))
  await dialog.getByLabel('Период из приказа').selectOption({ label: PERIOD_LABEL })
  await pickRemoteOption(dialog, 'Организация', data.orgName)
  await selectActiveTutor(dialog)
  await dialog.getByRole('checkbox').first().check()

  return dialog
}

async function createFromPreview(page: Page, dialog: Locator) {
  const created = page.waitForResponse(
    (response) =>
      response.url().endsWith('/api/v1/assignments/bulk') && response.request().method() === 'POST',
  )
  await dialog.getByRole('button', { name: /^Создать \d+$/ }).click()
  const body = await (await created).json()

  for (const row of body.data.created) {
    trackCleanup(`/api/v1/assignments/${row.assignment_id}`)
  }
}

test.describe('orders and assignments', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('admin creates a single assignment with a diary', async ({ page }) => {
    const tag = suffix()
    const orgName = `E2E Организация ${tag}`
    const orderNumber = `E2E-S-${tag}`

    await page.goto('/')

    await createInstitution(page, orgName)
    await createOrder(page, orderNumber)

    await page.goto('/assignments')
    await page.getByRole('button', { name: 'Одно назначение' }).click()

    const dialog = page.getByRole('dialog')
    await expect(dialog.getByRole('heading', { name: 'Одно назначение' })).toBeVisible()
    await pickRemoteOption(dialog, 'Приказ', orderOptionLabel(orderNumber))
    await dialog.getByLabel('Период из приказа').selectOption({ label: PERIOD_LABEL })
    await pickRemoteOption(dialog, 'Организация', orgName)
    await selectActiveTutor(dialog)
    await dialog.getByRole('radio').first().check()
    const createdAssignment = page.waitForResponse(
      (response) =>
        response.url().endsWith('/api/v1/assignments') && response.request().method() === 'POST',
    )
    await dialog.getByRole('button', { name: 'Создать назначение' }).click()
    const assignmentBody = await (await createdAssignment).json()
    trackCleanup(`/api/v1/assignments/${assignmentBody.data.id}`)

    await expect(page.getByText('Назначение создано вместе с дневником.')).toBeVisible()

    const row = page.getByRole('row').filter({ hasText: orgName }).first()
    await expect(row).toBeVisible()
    await expect(row).toContainText(PERIOD_LABEL)

    await page.goto('/diaries')
    await pickRemoteOption(page, 'Приказ', orderOptionLabel(orderNumber))
    await expect(page.getByRole('row').filter({ hasText: PERIOD_LABEL }).first()).toBeVisible()
  })

  test('admin creates an order with a period and a bulk assignment', async ({ page }) => {
    const tag = suffix()
    const orgName = `E2E Организация ${tag}`
    const otherOrgName = `E2E Организация ${tag} Б`
    const orderNumber = `E2E-${tag}`

    await page.goto('/')

    await createInstitution(page, orgName)
    await createInstitution(page, otherOrgName)
    await createOrder(page, orderNumber)

    let dialog = await openBulkAssignment(page, {
      orderNumber,
      orgName,
    })

    await dialog.getByRole('button', { name: 'Проверить' }).click()
    await expect(dialog.getByText(/К созданию: 1/)).toBeVisible()
    await createFromPreview(page, dialog)

    await expect(page.getByText('Создано назначений: 1. Пропущено: 0.')).toBeVisible()

    const row = page.getByRole('row').filter({ hasText: orgName }).first()
    await expect(row).toBeVisible()
    await expect(row).toContainText(PERIOD_LABEL)

    // The diary was created together with the assignment
    await page.goto('/diaries')
    await pickRemoteOption(page, 'Приказ', orderOptionLabel(orderNumber))
    const diaryRow = page.getByRole('row').filter({ hasText: PERIOD_LABEL }).first()
    await expect(diaryRow).toBeVisible()
    await diaryRow.getByRole('link', { name: 'Открыть' }).click()

    // Edit week dates by hand in the main table
    await pickDate(page, 'Начало недели 1', '2026-01-20')
    await page.getByRole('button', { name: 'Сохранить даты' }).click()
    await expect(page.getByText('Даты недель сохранены.')).toBeVisible()

    // Edit: switch the institution
    await page.goto('/assignments')
    const editedRow = page.getByRole('row').filter({ hasText: orgName }).first()
    await editedRow.getByRole('button', { name: 'Изменить' }).click()
    dialog = page.getByRole('dialog')
    await expect(dialog.getByRole('heading', { name: 'Изменить назначение' })).toBeVisible()
    await pickRemoteOption(dialog, 'Организация', otherOrgName)
    await dialog.getByRole('button', { name: 'Сохранить' }).click()

    await expect(page.getByText('Назначение обновлено.')).toBeVisible()
    const updatedRow = page.getByRole('row').filter({ hasText: otherOrgName }).first()
    await expect(updatedRow).toBeVisible()
    await expect(updatedRow).toContainText('20.01.2026 — 01.02.2026')

    // Delete removes the assignment and its diary
    await updatedRow.getByRole('button', { name: 'Удалить' }).click()
    dialog = page.getByRole('dialog')
    await expect(dialog.getByRole('heading', { name: 'Удалить назначение?' })).toBeVisible()
    await dialog.getByRole('button', { name: 'Удалить', exact: true }).click()

    await expect(page.getByText('Назначение удалено.')).toBeVisible()
    await expect(page.getByRole('row').filter({ hasText: otherOrgName })).toHaveCount(0)

    await page.goto('/diaries')
    await pickRemoteOption(page, 'Приказ', orderOptionLabel(orderNumber))
    await expect(page.getByRole('row').filter({ hasText: PERIOD_LABEL })).toHaveCount(0)
  })

  test('overlapping practice in another institution is created with a warning', async ({
    page,
  }) => {
    const tag = suffix()
    const firstOrder = `E2E-A-${tag}`
    const secondOrder = `E2E-B-${tag}`
    const firstOrg = `E2E Организация ${tag} A`
    const secondOrg = `E2E Организация ${tag} B`

    await page.goto('/')

    await createInstitution(page, firstOrg)
    await createInstitution(page, secondOrg)
    await createOrder(page, firstOrder)
    await createOrder(page, secondOrder)

    let dialog = await openBulkAssignment(page, {
      orderNumber: firstOrder,
      orgName: firstOrg,
    })
    await dialog.getByRole('button', { name: 'Проверить' }).click()
    await expect(dialog.getByText(/К созданию: 1/)).toBeVisible()
    await createFromPreview(page, dialog)
    await expect(page.getByText('Создано назначений: 1. Пропущено: 0.')).toBeVisible()

    dialog = await openBulkAssignment(page, {
      orderNumber: secondOrder,
      orgName: secondOrg,
    })
    await dialog.getByRole('button', { name: 'Проверить' }).click()
    await expect(dialog.getByText(/предупреждений: 1/)).toBeVisible()

    const createdSecond = page.waitForResponse(
      (response) =>
        response.url().endsWith('/api/v1/assignments/bulk') &&
        response.request().method() === 'POST',
    )
    await dialog.getByRole('button', { name: /^Создать \d+$/ }).click()
    const secondBody = await (await createdSecond).json()
    for (const row of secondBody.data.created) {
      trackCleanup(`/api/v1/assignments/${row.assignment_id}`)
    }

    await expect(page.getByText('Создано назначений: 1. Пропущено: 0.')).toBeVisible()
    await expect(page.getByRole('row').filter({ hasText: secondOrg })).toHaveCount(1)
  })
})
