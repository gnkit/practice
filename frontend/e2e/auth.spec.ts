import { expect, test } from '@playwright/test'

const iin = process.env.E2E_IIN
const password = process.env.E2E_PASSWORD

test('guest is redirected to the login page', async ({ page }) => {
  await page.goto('/')

  await expect(page).toHaveURL(/\/login$/)
  await expect(page.getByRole('heading', { name: 'Вход' })).toBeVisible()
})

test('login form validates the IIN', async ({ page }) => {
  await page.goto('/login')

  await page.getByLabel('ИИН').fill('123')
  await page.getByLabel('Пароль').fill('secret-password')
  await page.getByRole('button', { name: 'Войти' }).click()

  await expect(page.getByText('ИИН состоит из 12 цифр')).toBeVisible()
})

test('activation screen is reachable from login', async ({ page }) => {
  await page.goto('/login')

  await page.getByRole('link', { name: 'Активировать аккаунт' }).click()

  await expect(page).toHaveURL(/\/activate$/)
  await expect(page.getByRole('heading', { name: 'Активация аккаунта' })).toBeVisible()
})

test('password reset screen is reachable from login', async ({ page }) => {
  await page.goto('/login')

  await page.getByRole('link', { name: 'Сбросить пароль по коду' }).click()

  await expect(page).toHaveURL(/\/password\/reset$/)
})

test('user can log in and log out', async ({ page }) => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  await page.goto('/login')
  await page.getByLabel('ИИН').fill(iin!)
  await page.getByLabel('Пароль').fill(password!)
  await page.getByRole('button', { name: 'Войти' }).click()

  await expect(page.getByRole('heading', { name: /Здравствуйте/ })).toBeVisible()

  await page.getByRole('button', { name: 'Выйти' }).click()

  await expect(page).toHaveURL(/\/login$/)
})
