import type { Locator } from '@playwright/test'

/**
 * The demo teacher is active because 102 requires an active teacher for a
 * create/real tutor change. Specs that used to create a pending user and
 * assign it immediately must select this account instead.
 */
export const ACTIVE_TUTOR_IIN = '990000000005'
export const ACTIVE_TUTOR_LABEL = 'Демо Преподаватель · 990000000005'

/** Stable demo accounts from DemoSeeder; they share DEMO_PASSWORD. */
export const DEMO_TUTOR_IIN = ACTIVE_TUTOR_IIN
export const DEMO_EXTERNAL_IIN = '990000000006'

export async function selectActiveTutor(dialog: Locator): Promise<void> {
  await dialog.getByLabel('Поиск: Тьютор').fill(ACTIVE_TUTOR_IIN)
  await dialog.getByLabel('Тьютор', { exact: true }).selectOption({
    label: ACTIVE_TUTOR_LABEL,
  })
}
