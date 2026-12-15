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
  await page.getByLabel('Пароль', { exact: true }).fill('secret-password')
  await page.getByRole('button', { name: 'Войти' }).click()

  await expect(page.getByText('ИИН состоит из 12 цифр')).toBeVisible()
})

test('removed activation and code reset screens are not linked', async ({ page }) => {
  await page.goto('/login')

  await expect(page.getByRole('link', { name: 'Активировать аккаунт' })).toHaveCount(0)
  await expect(page.getByRole('link', { name: 'Сбросить пароль по коду' })).toHaveCount(0)
})

test('set-password without a token explains the invalid link', async ({ page }) => {
  await page.goto('/set-password')

  await expect(page.getByText('В ссылке нет токена.')).toBeVisible()
})

test('user can log in and log out', async ({ page }) => {
  test.skip(!iin || !password, 'E2E_IIN and E2E_PASSWORD must be set')

  await page.goto('/login')
  await page.getByLabel('ИИН').fill(iin!)
  await page.getByLabel('Пароль', { exact: true }).fill(password!)
  await page.getByRole('button', { name: 'Войти' }).click()

  await expect(page.getByRole('heading', { name: /Здравствуйте/ })).toBeVisible()

  await page.getByRole('button', { name: 'Выйти' }).click()

  await expect(page).toHaveURL(/\/login$/)
})
