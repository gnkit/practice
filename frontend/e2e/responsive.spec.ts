import AxeBuilder from '@axe-core/playwright'
import { expect, test, type Page } from '@playwright/test'
import { storageStateFor } from './auth-state'

const iin = process.env.E2E_IIN
const password = process.env.E2E_PASSWORD

async function expectNoHorizontalOverflow(page: Page) {
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - window.innerWidth,
  )

  expect(overflow).toBeLessThanOrEqual(0)
}

async function expectNoSeriousAxeViolations(page: Page) {
  const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).analyze()
  const blocking = results.violations.filter(
    (violation) => violation.impact === 'serious' || violation.impact === 'critical',
  )

  expect(
    blocking,
    blocking
      .map(
        (violation) =>
          `${violation.id}: ${violation.nodes.map((node) => node.target.join(' ')).join(', ')}`,
      )
      .join('; '),
  ).toEqual([])
}

test.describe('responsive layout', () => {
  test('login page fits the viewport width', async ({ page }) => {
    await page.goto('/login')

    await expect(page.getByRole('button', { name: 'Войти' })).toBeVisible()
    await expectNoHorizontalOverflow(page)
  })

  test('login page has no serious axe violations', async ({ page }) => {
    await page.goto('/login')

    await expectNoSeriousAxeViolations(page)
  })

  test('primary touch targets are at least 40px tall on small viewports', async ({ page }) => {
    const viewport = page.viewportSize()

    test.skip(viewport === null || viewport.width >= 640, 'small-viewport project only')

    await page.goto('/login')
    const submit = page.getByRole('button', { name: 'Войти' })
    const box = await submit.boundingBox()

    expect(box).not.toBeNull()
    expect(box?.height).toBeGreaterThanOrEqual(40)
  })
})

test.describe('responsive dashboard', () => {
  test.use({ storageState: storageStateFor('admin') })

  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('dashboard fits the viewport width without serious axe violations', async ({ page }) => {
    await page.goto('/')

    await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
    await expectNoHorizontalOverflow(page)
    await expectNoSeriousAxeViolations(page)
  })

  test('admin lists fit the viewport width without serious axe violations', async ({ page }) => {
    for (const path of [
      '/users',
      '/orders',
      '/diaries',
      '/assignments',
      '/imports',
      '/reference/faculties',
      '/reports/performance',
      '/reports/grade-sheet',
    ]) {
      await page.goto(path)

      await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
      await expectNoHorizontalOverflow(page)
      await expectNoSeriousAxeViolations(page)
    }
  })
})

async function openFirstDiary(page: Page) {
  await page.goto('/diaries')

  const firstLink = page.getByRole('link', { name: 'Открыть' }).first()
  await expect(firstLink).toBeVisible()
  await firstLink.click()

  await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
}

test.describe('responsive diary (student)', () => {
  test.use({ storageState: storageStateFor('student') })

  test.skip(
    !process.env.E2E_STUDENT_IIN || !process.env.E2E_STUDENT_PASSWORD,
    'E2E_STUDENT_IIN and E2E_STUDENT_PASSWORD must be set',
  )

  test('diary page fits the viewport width without serious axe violations', async ({ page }) => {
    await openFirstDiary(page)
    await expectNoHorizontalOverflow(page)
    await expectNoSeriousAxeViolations(page)
  })
})

test.describe('responsive diary (tutor)', () => {
  test.use({ storageState: storageStateFor('tutor') })

  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('diary page fits the viewport width without serious axe violations', async ({ page }) => {
    await openFirstDiary(page)
    await expectNoHorizontalOverflow(page)
    await expectNoSeriousAxeViolations(page)
  })
})
