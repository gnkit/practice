import { expect, test, type Page } from '@playwright/test'

const adminIin = process.env.E2E_IIN
const adminPassword = process.env.E2E_PASSWORD
const studentIin = process.env.E2E_STUDENT_IIN
const studentPassword = process.env.E2E_STUDENT_PASSWORD

async function login(page: Page, iin: string, password: string) {
  await page.goto('/login')
  await page.getByLabel('ИИН').fill(iin)
  await page.getByLabel('Пароль').fill(password)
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

test.describe('week submission', () => {
  test.skip(
    !adminIin || !adminPassword || !studentIin || !studentPassword,
    'E2E_IIN, E2E_PASSWORD, E2E_STUDENT_IIN and E2E_STUDENT_PASSWORD must be set',
  )

  test('student uploads a report and submits a week', async ({ page }) => {
    const tag = suffix()
    const orgName = `E2E Организация ${tag}`
    const orderNumber = `E2E-W-${tag}`
    const tutorIin = uniqueIin()

    await login(page, adminIin!, adminPassword!)

    // Institution
    await page.goto('/institutions')
    await page.getByRole('button', { name: 'Добавить организацию' }).click()
    let dialog = page.getByRole('dialog')
    await dialog.getByLabel('Название', { exact: true }).fill(orgName)
    await dialog.getByRole('button', { name: 'Сохранить' }).click()
    await expect(page.getByRole('cell', { name: orgName })).toBeVisible()

    // Order with a future period, so the submission is not late
    await page.goto('/orders')
    await page.getByRole('button', { name: 'Добавить приказ' }).click()
    dialog = page.getByRole('dialog')
    await dialog.getByLabel('Номер').fill(orderNumber)
    await dialog.getByRole('button', { name: 'Добавить период' }).click()
    await dialog.getByLabel('С', { exact: true }).fill('2026-12-01')
    await dialog.getByLabel('По', { exact: true }).fill('2026-12-14')
    await dialog.getByRole('button', { name: 'Сохранить' }).click()
    await expect(page.getByRole('cell', { name: orderNumber })).toBeVisible()

    // Tutor
    await page.goto('/users')
    await page.getByRole('button', { name: 'Добавить пользователя' }).click()
    dialog = page.getByRole('dialog')
    await dialog.getByLabel('ИИН').fill(tutorIin)
    await dialog.getByLabel('Роль').selectOption({ label: 'Преподаватель' })
    await dialog.getByLabel('Фамилия').fill('E2E')
    await dialog.getByLabel('Имя').fill(`Тьютор ${tag}`)
    await dialog.getByRole('button', { name: 'Создать' }).click()
    dialog = page.getByRole('dialog')
    await dialog.getByRole('button', { name: 'Закрыть', exact: true }).click()
    await expect(page.getByText('Пользователь создан. Выдайте код активации.')).toBeVisible()

    // Bulk assignment for the known student only
    await page.goto('/assignments')
    await page.getByRole('button', { name: 'Добавить назначение' }).click()
    dialog = page.getByRole('dialog')
    await dialog.getByLabel('Приказ', { exact: true }).selectOption({ label: orderNumber })
    await dialog.getByLabel('Период из приказа').selectOption({ label: '01.12.2026 — 14.12.2026' })
    await dialog.getByLabel('Организация').selectOption({ label: orgName })
    await dialog
      .getByLabel('Тьютор')
      .selectOption({ label: `E2E Тьютор ${tag} · ${tutorIin}` })

    const studentCheckbox = dialog
      .locator('label')
      .filter({ hasText: studentIin! })
      .locator('input[type=checkbox]')

    await expect(studentCheckbox).toHaveCount(1)
    await studentCheckbox.check()

    await dialog.getByRole('button', { name: 'Проверить' }).click()
    await expect(dialog.getByText(/К созданию: 1/)).toBeVisible()

    const confirmOverlap = dialog.getByLabel('Создать несмотря на пересечения по датам')

    if (await confirmOverlap.isVisible()) {
      await confirmOverlap.check()
    }

    await dialog.getByRole('button', { name: /^Создать \d+$/ }).click()
    await expect(page.getByText(/Создано назначений: 1/)).toBeVisible()

    // Student logs in and fills the first week
    await page.getByRole('button', { name: 'Выйти' }).click()
    await login(page, studentIin!, studentPassword!)

    await page.goto('/diaries')
    const row = page.getByRole('row').filter({ hasText: orderNumber }).first()
    await expect(row).toBeVisible()
    await row.getByRole('link', { name: 'Открыть' }).click()

    await page.locator('input[type=file]').first().setInputFiles({
      name: 'report.pdf',
      mimeType: 'application/pdf',
      buffer: Buffer.from('%PDF-1.4 E2E report'),
    })
    await expect(page.getByText('Отчёт загружен.')).toBeVisible()
    await expect(page.getByText('report.pdf')).toBeVisible()

    await page.getByRole('button', { name: 'Отправить неделю' }).first().click()
    await expect(page.getByText('Неделя отправлена.')).toBeVisible()
    await expect(page.getByText('Сдан').first()).toBeVisible()
  })
})
