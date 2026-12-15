import { expect, test } from '@playwright/test'
import { storageStateFor } from './auth-state'

const iin = process.env.E2E_IIN
const password = process.env.E2E_PASSWORD

test.use({ storageState: storageStateFor('admin') })

test.describe('language switching', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('ru → kk → ru changes in place and survives reload', async ({ page }) => {
    await page.goto('/')

    // Russian is the default: navigation and <html lang> agree.
    await expect(page.getByRole('link', { name: 'Факультеты', exact: true })).toBeVisible()
    await expect(page.locator('html')).toHaveAttribute('lang', 'ru')

    // kk: labels change without a reload.
    await page.getByLabel('Язык').selectOption('kk')
    await expect(page.getByRole('link', { name: 'Факультеттер', exact: true })).toBeVisible()
    await expect(page.getByRole('heading', { name: /Сәлеметсіз бе/ })).toBeVisible()
    await expect(page.locator('html')).toHaveAttribute('lang', 'kk')

    // The choice survives a full reload.
    await page.reload()
    await expect(page.getByRole('link', { name: 'Факультеттер', exact: true })).toBeVisible()
    await expect(page.getByLabel('Тіл')).toBeVisible()

    // Back to ru, again without a reload, and persisted after reload.
    await page.getByLabel('Тіл').selectOption('ru')
    await expect(page.getByRole('link', { name: 'Факультеты', exact: true })).toBeVisible()
    await expect(page.getByRole('heading', { name: /Здравствуйте/ })).toBeVisible()
    await expect(page.locator('html')).toHaveAttribute('lang', 'ru')

    await page.reload()
    await expect(page.getByRole('link', { name: 'Факультеты', exact: true })).toBeVisible()
  })
})

test.describe('localized reference options', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('faculty select follows ru → kk → en names', async ({ page }) => {
    const tag = Math.random().toString(36).slice(2, 8).toUpperCase()
    const ruName = `E2E Факультет ${tag}`
    const kkName = `E2E Факультет KK ${tag}`
    const enName = `E2E Faculty EN ${tag}`

    await page.goto('/')
    await page.goto('/reference/faculties')
    await page.getByRole('button', { name: 'Добавить факультет' }).click()

    const form = page.getByRole('dialog')
    await form.getByLabel('Название (ru)').fill(ruName)
    await form.getByLabel('Название (kk)').fill(kkName)
    await form.getByLabel('Название (en)').fill(enName)
    await form.getByRole('button', { name: 'Сохранить' }).click()
    await expect(page.getByRole('cell', { name: ruName })).toBeVisible()

    await page.getByLabel('Язык').selectOption('kk')
    // The locale chunk loads asynchronously; wait until kk is applied so the
    // full-page navigation below keeps it instead of racing the switch.
    await expect(page.getByRole('link', { name: 'Факультеттер', exact: true })).toBeVisible()
    await page.goto('/assignments')
    await page.getByRole('button', { name: 'Жаппай тағайындау' }).click()

    let dialog = page.getByRole('dialog')
    let select = dialog.getByLabel('Факультет', { exact: true })
    await dialog.getByLabel('Іздеу: Факультет').fill(kkName)
    await expect(select.locator(`option:text-is("${kkName}")`)).toHaveCount(1)
    await expect(select.locator(`option:text-is("${ruName}")`)).toHaveCount(0)

    await page.keyboard.press('Escape')
    await page.getByLabel('Тіл').selectOption('en')
    await page.getByRole('button', { name: 'Bulk assignment' }).click()

    dialog = page.getByRole('dialog')
    select = dialog.getByLabel('Faculty', { exact: true })
    await dialog.getByLabel('Search: Faculty').fill(enName)
    await expect(select.locator(`option:text-is("${enName}")`)).toHaveCount(1)
    await expect(select.locator(`option:text-is("${kkName}")`)).toHaveCount(0)

    // Cleanup: a permanent E2E faculty would slowly fill page 1 of the list.
    await page.goto('/reference/faculties')
    const row = page.getByRole('row').filter({ hasText: ruName })
    await row.getByRole('button', { name: 'Delete' }).click()
    const removeDialog = page.getByRole('dialog')
    await removeDialog.getByRole('button', { name: 'Delete', exact: true }).click()
    await expect(removeDialog).toHaveCount(0)
    await expect(page.getByRole('cell', { name: ruName })).toHaveCount(0)
  })
})

test.describe('public language switching', () => {
  test('login screen switches ru → kk → ru and keeps <html lang> in sync', async ({ page }) => {
    await page.goto('/login')

    await expect(page.getByRole('heading', { name: 'Вход' })).toBeVisible()
    await expect(page.getByRole('button', { name: 'Войти' })).toBeVisible()
    await expect(page.locator('html')).toHaveAttribute('lang', 'ru')

    await page.getByLabel('Язык').selectOption('kk')
    await expect(page.getByRole('heading', { name: 'Кіру' })).toBeVisible()
    await expect(page.getByRole('button', { name: 'Кіру' })).toBeVisible()
    await expect(page.locator('html')).toHaveAttribute('lang', 'kk')

    await page.reload()
    await expect(page.getByRole('heading', { name: 'Кіру' })).toBeVisible()
    await expect(page.locator('html')).toHaveAttribute('lang', 'kk')

    await page.getByLabel('Тіл').selectOption('ru')
    await expect(page.getByRole('heading', { name: 'Вход' })).toBeVisible()
    await expect(page.getByRole('button', { name: 'Войти' })).toBeVisible()
    await expect(page.locator('html')).toHaveAttribute('lang', 'ru')
  })
})

test.describe('permission matrix localization', () => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  test('roles matrix labels follow the locale', async ({ page }) => {
    await page.goto('/')
    await page.goto('/roles')

    await expect(page.getByRole('cell', { name: 'Справочники', exact: true })).toBeVisible()
    await expect(page.getByText('Просмотр справочников', { exact: true })).toBeVisible()

    await page.getByLabel('Язык').selectOption('kk')
    await expect(page.getByRole('cell', { name: 'Анықтамалықтар', exact: true })).toBeVisible()
    await expect(page.getByText('Анықтамалықтарды қарау', { exact: true })).toBeVisible()
    await expect(page.locator('html')).toHaveAttribute('lang', 'kk')

    await page.reload()
    await expect(page.getByRole('cell', { name: 'Анықтамалықтар', exact: true })).toBeVisible()
    await expect(page.getByText('Анықтамалықтарды қарау', { exact: true })).toBeVisible()

    await page.getByLabel('Тіл').selectOption('ru')
    await expect(page.getByRole('cell', { name: 'Справочники', exact: true })).toBeVisible()
    await expect(page.getByText('Просмотр справочников', { exact: true })).toBeVisible()
  })
})

test.describe('persisted locale', () => {
  test('login screen uses the stored kk locale', async ({ page }) => {
    await page.addInitScript(() => {
      localStorage.setItem('practice.locale', 'kk')
    })
    await page.goto('/login')

    await expect(page.getByRole('heading', { name: 'Кіру' })).toBeVisible()
    await expect(page.getByRole('button', { name: 'Кіру' })).toBeVisible()
  })

  test('unsupported kz locale falls back to Russian', async ({ page }) => {
    await page.addInitScript(() => {
      localStorage.setItem('practice.locale', 'kz')
    })
    await page.goto('/login')

    await expect(page.getByRole('heading', { name: 'Вход' })).toBeVisible()
    await expect(page.getByRole('button', { name: 'Войти' })).toBeVisible()
  })
})
