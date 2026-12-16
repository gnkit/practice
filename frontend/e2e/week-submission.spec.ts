import { expect, test } from '@playwright/test'
import { storageStateFor } from './auth-state'
import { flushCleanup, trackCleanup } from './cleanup'
import { pickDate } from './date-field'
import { DEMO_EXTERNAL_IIN, selectActiveTutor } from './demo-cast'
import { pickRemoteOption } from './remote-select'

const adminIin = process.env.E2E_IIN
const adminPassword = process.env.E2E_PASSWORD
const studentIin = process.env.E2E_STUDENT_IIN
const studentPassword = process.env.E2E_STUDENT_PASSWORD
const baseURL = process.env.E2E_BASE_URL || 'http://localhost:8000'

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

function uniqueIin(): string {
  const random = Math.floor(Math.random() * 9) + 1
  const tail = String(Date.now()).slice(-11)

  return `${random}${tail}`
}

function isoDate(offsetDays: number): string {
  const date = new Date()
  date.setDate(date.getDate() + offsetDays)

  const pad = (value: number) => String(value).padStart(2, '0')

  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

function ruDate(iso: string): string {
  return iso.split('-').reverse().join('.')
}

test.describe('week submission', () => {
  test.skip(
    !adminIin || !adminPassword || !studentIin || !studentPassword,
    'E2E_IIN, E2E_PASSWORD, E2E_STUDENT_IIN and E2E_STUDENT_PASSWORD must be set',
  )

  test('admin opens a past week and the student submits a report', async ({ page }) => {
    const tag = suffix()
    const orgName = `E2E Организация ${tag}`
    const orderNumber = `E2E-W-${tag}`
    const orderTitle = `E2E приказ ${orderNumber}`
    const startsOn = isoDate(-14)
    const endsOn = isoDate(-8)
    const periodLabel = `${ruDate(startsOn)} — ${ruDate(endsOn)}`

    await page.goto('/')

    // Institution
    await page.goto('/institutions')
    await page.getByRole('button', { name: 'Добавить организацию' }).click()
    let dialog = page.getByRole('dialog')
    await dialog.getByLabel('Название', { exact: true }).fill(orgName)
    const institutionCreated = page.waitForResponse(
      (response) =>
        response.url().endsWith('/api/v1/institutions') && response.request().method() === 'POST',
    )
    await dialog.getByRole('button', { name: 'Сохранить' }).click()
    const institutionResponse = await institutionCreated
    expect(institutionResponse.status()).toBe(201)
    const institutionBody = await institutionResponse.json()
    trackCleanup(`/api/v1/institutions/${institutionBody.data.id}`)
    await expect(dialog).toHaveCount(0)

    // Order with a period that already ended. Seeded via the API like in
    // orders.spec.ts: the constructor has no editable order-number field.
    await page.goto('/orders')

    const createdOrder = await page.evaluate(
      async ({ title, starts, ends }) => {
        const xsrf = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
        const headers = {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-XSRF-TOKEN': xsrf,
        }
        const startYear = Number(starts.slice(0, 4))
        const startMonth = Number(starts.slice(5, 7))
        const academicYear =
          startMonth >= 9 ? `${startYear}-${startYear + 1}` : `${startYear - 1}-${startYear}`
        const orderResponse = await fetch('/api/v1/orders', {
          method: 'POST',
          credentials: 'include',
          headers,
          body: JSON.stringify({
            type: 'direction',
            academic_year: academicYear,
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
            starts_on: starts,
            ends_on: ends,
          }),
        })

        return {
          status: orderResponse.status,
          body: orderBody,
          sectionStatus: sectionResponse.status,
        }
      },
      { title: orderTitle, starts: startsOn, ends: endsOn },
    )

    expect(createdOrder.status, JSON.stringify(createdOrder.body)).toBe(201)
    expect(createdOrder.sectionStatus).toBe(201)
    trackCleanup(`/api/v1/orders/${createdOrder.body.data.id}`)

    await page.goto('/orders')
    await page.reload()
    await page.getByLabel('Поиск по номеру').fill(orderTitle)
    await expect(page.getByRole('row')).toHaveCount(2)

    // A second reviewer to manage later
    const reviewerName = `E2E Предметник ${tag}`
    const reviewerIin = uniqueIin()

    await page.goto('/users')
    await page.getByRole('button', { name: 'Добавить пользователя' }).click()
    dialog = page.getByRole('dialog')
    await dialog.getByLabel('ИИН').fill(reviewerIin)
    await dialog.getByLabel('Сотрудник или внешний').check()
    await dialog.getByLabel('Внешний оценивающий').check()
    await dialog.getByLabel('Фамилия').fill('E2E')
    await dialog.getByLabel('Имя').fill(`Предметник ${tag}`)
    await dialog.getByRole('button', { name: 'Создать' }).click()

    // Staff-created accounts are active with the shared initial password; the
    // invite dialog only offers an optional email link.
    const invitationDialog = page.getByRole('dialog')
    await expect(
      invitationDialog.getByText('Пользователь входит с начальным паролем'),
    ).toBeVisible()
    await invitationDialog.getByRole('button', { name: 'Закрыть', exact: true }).click()
    await expect(page.getByText('Пользователь создан. Передайте начальный пароль.')).toBeVisible()

    // Bulk assignment for the known student
    await page.goto('/assignments')
    await page.getByRole('button', { name: 'Массовое назначение' }).click()
    dialog = page.getByRole('dialog')
    await pickRemoteOption(dialog, 'Приказ', orderTitle)
    await dialog.getByLabel('Период из приказа').selectOption({ label: periodLabel })
    await pickRemoteOption(dialog, 'Организация', orgName)
    await selectActiveTutor(dialog)

    const studentCheckbox = dialog
      .locator('label')
      .filter({ hasText: studentIin! })
      .locator('input[type=checkbox]')

    await expect(studentCheckbox).toHaveCount(1)
    await studentCheckbox.check()

    await dialog.getByRole('button', { name: 'Проверить' }).click()
    await expect(dialog.getByText(/К созданию: 1/)).toBeVisible()

    const assignmentsCreated = page.waitForResponse(
      (response) =>
        response.url().endsWith('/api/v1/assignments/bulk') &&
        response.request().method() === 'POST',
    )
    await dialog.getByRole('button', { name: /^Создать \d+$/ }).click()
    const assignmentsBody = await (await assignmentsCreated).json()
    for (const row of assignmentsBody.data.created) {
      trackCleanup(`/api/v1/assignments/${row.assignment_id}`)
    }
    await expect(page.getByText(/Создано назначений: 1/)).toBeVisible()

    // A separate browser context for the student, the admin stays logged in
    const studentContext = await page
      .context()
      .browser()!
      .newContext({
        baseURL,
        storageState: storageStateFor('student'),
      })
    const studentPage = await studentContext.newPage()

    await studentPage.goto('/diaries')
    const studentRow = studentPage.getByRole('row').filter({ hasText: periodLabel }).first()
    await expect(studentRow).toBeVisible()
    await studentRow.getByRole('link', { name: 'Открыть' }).click()

    // The week is over and not opened yet: no upload controls
    await expect(
      studentPage.getByText('Срок сдачи недели истёк. Обратитесь к руководителю практики.'),
    ).toBeVisible()
    await expect(studentPage.locator('input[type=file]')).toHaveCount(0)

    // Admin opens the submission window
    await page.goto('/diaries')
    const diaryRow = page.getByRole('row').filter({ hasText: periodLabel }).first()
    await expect(diaryRow).toBeVisible()
    await diaryRow.getByRole('link', { name: 'Открыть' }).click()

    await page.getByRole('button', { name: 'Открыть сдачу' }).first().click()
    await pickDate(page, 'Открыть сдачу до', isoDate(7))
    await page.getByRole('button', { name: 'Открыть сдачу' }).last().click()
    await expect(page.getByText('Сдача открыта.')).toBeVisible()

    // The student reloads and can now upload
    await studentPage.reload()
    await expect(studentPage.locator('input[type=file]').first()).toHaveCount(1)

    await studentPage
      .locator('input[type=file]')
      .first()
      .setInputFiles({
        name: 'report.pdf',
        mimeType: 'application/pdf',
        buffer: Buffer.from('%PDF-1.4 E2E report'),
      })
    await expect(studentPage.getByText('Отчёт загружен.')).toBeVisible()
    await expect(studentPage.getByText('report.pdf')).toBeVisible()

    await studentPage.getByRole('button', { name: 'Отправить неделю' }).first().click()
    await expect(studentPage.getByText('Неделя отправлена.')).toBeVisible()
    await expect(studentPage.getByText('Сдан').first()).toBeVisible()

    // The admin returns the week, the student resubmits, then the admin checks it
    await page.reload()
    await page.getByRole('button', { name: 'Вернуть на доработку' }).click()

    let reviewDialog = page.getByRole('dialog')
    await reviewDialog.getByLabel('Что исправить').fill('Добавьте приложение к отчёту')
    await reviewDialog.getByRole('button', { name: 'Вернуть', exact: true }).click()
    await expect(page.getByText('Неделя возвращена на доработку.')).toBeVisible()

    await studentPage.reload()
    await expect(studentPage.getByText(/^Сдача открыта до \d{2}\.\d{2}\.\d{4}\.$/)).toBeVisible()
    await studentPage.getByRole('button', { name: 'Отправить неделю' }).first().click()
    await expect(studentPage.getByText('Неделя отправлена.')).toBeVisible()

    await page.reload()
    await page.getByRole('button', { name: 'Проверить' }).click()

    reviewDialog = page.getByRole('dialog')
    await expect(reviewDialog.getByRole('heading', { name: 'Проверить неделю?' })).toBeVisible()
    await reviewDialog.getByRole('button', { name: 'Проверить', exact: true }).click()

    await expect(page.getByText('Неделя проверена.')).toBeVisible()
    await expect(page.getByText('Проверен').first()).toBeVisible()

    // The student invites an existing external reviewer by IIN
    await studentPage.reload()
    await studentPage.getByRole('button', { name: 'Пригласить оценивающего' }).click()

    const inviteDialog = studentPage.getByRole('dialog')
    await inviteDialog.getByLabel('ИИН').fill(reviewerIin)
    await inviteDialog.getByRole('button', { name: 'Найти' }).click()
    await expect(inviteDialog.getByText(reviewerName)).toBeVisible()
    await inviteDialog.getByRole('button', { name: 'Добавить' }).click()
    await expect(studentPage.getByText('Оценивающий добавлен.')).toBeVisible()

    const reviewerRow = studentPage.getByRole('row').filter({ hasText: reviewerName }).first()
    await expect(reviewerRow).toBeVisible()

    // Staff sees the publication blocker and can remove the reviewer
    await page.reload()
    await expect(page.getByText('Не все оценивающие выставили оценки.')).toBeVisible()

    const adminReviewerRow = page.getByRole('row').filter({ hasText: reviewerName }).first()
    await adminReviewerRow.getByRole('button', { name: 'Удалить' }).click()

    const removeDialog = page.getByRole('dialog').filter({ hasText: 'Удалить проверяющего?' })
    await removeDialog.getByRole('button', { name: 'Удалить', exact: true }).click()
    await expect(page.getByText('Оценивающий удалён.')).toBeVisible()

    // The student invites the active demo external reviewer, then both
    // reviewers grade and staff publishes the average (acceptance §10.14).
    await studentPage.reload()
    await studentPage.getByRole('button', { name: 'Пригласить оценивающего' }).click()

    const externalInviteDialog = studentPage.getByRole('dialog')
    await externalInviteDialog.getByLabel('ИИН').fill(DEMO_EXTERNAL_IIN)
    await externalInviteDialog.getByRole('button', { name: 'Найти' }).click()
    await expect(externalInviteDialog.getByText('Демо Внешний')).toBeVisible()
    await externalInviteDialog.getByRole('button', { name: 'Добавить' }).click()
    await expect(studentPage.getByText('Оценивающий добавлен.')).toBeVisible()

    const browser = page.context().browser()!

    // The tutor (assignment owner) sets their own grade.
    const tutorContext = await browser.newContext({
      baseURL,
      storageState: storageStateFor('tutor'),
    })
    const tutorPage = await tutorContext.newPage()
    await tutorPage.goto('/diaries')

    const tutorDiaryRow = tutorPage.getByRole('row').filter({ hasText: periodLabel }).first()
    await expect(tutorDiaryRow).toBeVisible()
    await tutorDiaryRow.getByRole('link', { name: 'Открыть' }).click()

    const tutorReviewerRow = tutorPage
      .getByRole('row')
      .filter({ hasText: 'Демо Преподаватель' })
      .first()
    await tutorReviewerRow.getByLabel('Оценка').fill('90')
    await tutorReviewerRow.getByRole('button', { name: 'Сохранить' }).click()
    await expect(tutorPage.getByText('Оценка сохранена.')).toBeVisible()

    // The external reviewer grades the same diary.
    const externalContext = await browser.newContext({
      baseURL,
      storageState: storageStateFor('external'),
    })
    const externalPage = await externalContext.newPage()
    await externalPage.goto('/diaries')

    const externalDiaryRow = externalPage.getByRole('row').filter({ hasText: periodLabel }).first()
    await expect(externalDiaryRow).toBeVisible()
    await externalDiaryRow.getByRole('link', { name: 'Открыть' }).click()

    const externalReviewerRow = externalPage
      .getByRole('row')
      .filter({ hasText: 'Демо Внешний' })
      .first()
    await externalReviewerRow.getByLabel('Оценка').fill('80')
    await externalReviewerRow.getByRole('button', { name: 'Сохранить' }).click()
    await expect(externalPage.getByText('Оценка сохранена.')).toBeVisible()

    // Staff publishes the average: (90 + 80) / 2 = 85.
    await page.reload()
    await expect(page.getByText('Не все оценивающие выставили оценки.')).toHaveCount(0)

    await page.getByRole('button', { name: 'Опубликовать итог' }).click()
    await expect(page.getByText(/Итог опубликован: 85/)).toBeVisible()

    await studentPage.reload()
    await expect(studentPage.getByText(/Итог опубликован: 85/)).toBeVisible()

    await tutorContext.close()
    await externalContext.close()
    await studentContext.close()
  })
})
