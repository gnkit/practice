import type { Locator, Page } from '@playwright/test'

/**
 * Picks a day in a DateField through the calendar. The native date input is
 * gone, so tests must not use `fill('YYYY-MM-DD')`. The scope is a page or a
 * dialog locator, so the helper works both on full pages and inside dialogs.
 */
export async function pickDate(
  scope: Page | Locator,
  label: string,
  iso: string,
): Promise<void> {
  await scope.getByLabel(label, { exact: true }).click()

  const targetMonth = iso.slice(0, 7)

  for (let attempt = 0; attempt < 36; attempt += 1) {
    const current = await scope
      .locator('[data-calendar-month]')
      .last()
      .getAttribute('data-calendar-month')

    if (current === null || current === targetMonth) {
      break
    }

    await scope
      .getByRole('button', {
        name:
          current < targetMonth
            ? /Следующий месяц|Next month|Келесі ай/
            : /Предыдущий месяц|Previous month|Алдыңғы ай/,
      })
      .click()
  }

  await scope.locator(`[data-date="${iso}"]`).click()
}
