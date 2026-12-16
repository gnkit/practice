import { expect, test } from '@playwright/test'
import { storageStateFor } from './auth-state'
import { flushCleanup, trackCleanup } from './cleanup'
import { pickDate } from './date-field'

const iin = process.env.E2E_IIN
const password = process.env.E2E_PASSWORD

// Sanctum treats a request as stateful only when it comes from the SPA origin,
// so the direct API reads must carry Origin/Referer.
const baseURL = process.env.E2E_BASE_URL || 'http://localhost:8000'
const apiHeaders = {
  Accept: 'application/json',
  Origin: baseURL,
  Referer: `${baseURL}/`,
}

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

test.describe('order constructor (spec 116)', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('admin builds an order from a whole group and downloads the DOCX', async ({ page }) => {
    // Reference data is read through the API so the spec works on any demo DB.
    const groups = await (
      await page.request.get('/api/v1/groups?per_page=50', { headers: apiHeaders })
    ).json()
    const institutions = await (
      await page.request.get('/api/v1/institutions?per_page=1', { headers: apiHeaders })
    ).json()
    const teachers = await (
      await page.request.get(
        '/api/v1/users?filter[role]=teacher&filter[status]=active&per_page=1',
        { headers: apiHeaders },
      )
    ).json()

    const group = groups.data[0]
    const institution = institutions.data[0]
    const teacher = teachers.data[0]

    expect(group, 'the demo database needs at least one group').toBeTruthy()
    expect(institution, 'the demo database needs at least one institution').toBeTruthy()
    expect(teacher, 'the demo database needs an active teacher').toBeTruthy()

    const tag = suffix()

    await page.goto('/orders/new')
    await page.getByLabel('Заголовок').fill(`E2E приказ ${tag}`)
    await page.getByLabel('Преамбула').fill('БҰЙЫРАМЫН:')
    await page.getByLabel('Подписант').fill('E2E Подписант')

    const createdOrder = page.waitForResponse(
      (response) =>
        response.url().endsWith('/api/v1/orders') && response.request().method() === 'POST',
    )
    await page.getByRole('button', { name: 'Сохранить документ' }).click()
    const orderBody = await (await createdOrder).json()
    const orderId = orderBody.data.id as number
    trackCleanup(`/api/v1/orders/${orderId}`)

    await expect(page).toHaveURL(new RegExp(`/orders/${orderId}/edit`))

    // Section with dates.
    await page.getByPlaceholder('Номер пункта (1, 1.1)').fill('1')
    await pickDate(page, 'Дата начала пункта', '2026-01-19')
    await pickDate(page, 'Дата окончания пункта', '2026-05-01')
    // The placeholder embeds the academic year, which rolls over every autumn.
    await page.getByPlaceholder(/оқу жылында/).fill('Оқу практикасы {period} ұйымдастырылсын.')

    const createdSection = page.waitForResponse(
      (response) =>
        response.url().includes(`/api/v1/orders/${orderId}/sections`) &&
        response.request().method() === 'POST',
    )
    await page.getByRole('button', { name: 'Добавить пункт' }).click()
    expect((await createdSection).status()).toBe(201)

    // Group card: roster, place and supervisor come from the DB.
    await page.getByLabel('Поиск: Группа').fill(group.code)
    await page.getByRole('button', { name: group.code }).first().click()
    await expect(page.getByText(/студентов, новых/)).toBeVisible()

    // Place is the multi-select (created in 117): search, then click the chip-free row.
    await page.getByLabel('Поиск: Место практики').fill(institution.name.slice(0, 30))
    await page.getByRole('button', { name: institution.name }).first().click()
    await expect(page.getByRole('button', { name: `Убрать ${institution.name}` })).toBeVisible()
    const teacherLabel = teacher.iin ? `${teacher.full_name} · ${teacher.iin}` : teacher.full_name
    await page.getByLabel('Поиск: Руководитель практики').fill(teacher.iin ?? teacher.full_name)
    await page.getByRole('button', { name: teacherLabel }).first().click()

    // Spec 123 flow: the picked place + supervisor form a block first; the
    // group itself is created only when the block is submitted.
    await page.getByTestId('add-block').click()
    await expect(page.getByText(institution.name).first()).toBeVisible()

    const createdGroup = page.waitForResponse(
      (response) =>
        /\/sections\/\d+\/groups$/.test(new URL(response.url()).pathname) &&
        response.request().method() === 'POST',
    )
    await page.getByTestId('add-group').click()

    const groupResponse = await createdGroup
    expect(groupResponse.status()).toBe(201)
    const groupPayload = groupResponse.request().postDataJSON() as {
      blocks?: { student_ids?: number[] }[]
    }
    expect(groupPayload.blocks?.length ?? 0).toBeGreaterThan(0)
    expect(groupPayload.blocks?.[0]?.student_ids?.length ?? 0).toBeGreaterThan(0)

    const groupLabel = (await groupResponse.json()).data.group_label as string
    await expect(page.getByText(groupLabel, { exact: true }).first()).toBeVisible()

    // Generate from the review tab and wait for the queued worker.
    await page.getByRole('tab', { name: /Проверка и документ/ }).click()
    await page.getByRole('button', { name: 'Сформировать DOCX/PDF' }).click()

    const download = page.getByRole('link', { name: 'Скачать DOCX' })
    await expect(download).toBeVisible({ timeout: 120_000 })

    const file = await download.evaluate(async (element) => {
      const response = await fetch((element as HTMLAnchorElement).href)
      const blob = await response.blob()

      return { status: response.status, size: blob.size }
    })

    expect(file.status).toBe(200)
    expect(file.size).toBeGreaterThan(1000)
  })
})
