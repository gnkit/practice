import type { Locator, Page } from '@playwright/test'

/**
 * `RemoteSelect` loads only the first server page, so on a reused dev database
 * the target row may be outside it. Type into the search input (the same UX a
 * user follows) before selecting the option.
 */
export async function pickRemoteOption(
  dialog: Page | Locator,
  field: string,
  option: string,
): Promise<void> {
  await dialog.getByLabel(`Поиск: ${field}`).fill(option)
  await dialog.getByLabel(field, { exact: true }).selectOption({ label: option })
}
