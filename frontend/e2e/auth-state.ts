import { existsSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

export const AUTH_DIR = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '.auth')

export type E2ERole = 'admin' | 'student' | 'multi' | 'dean' | 'tutor' | 'external'

export type EmptyStorageState = { cookies: []; origins: [] }

export function authStatePath(role: E2ERole): string {
  return path.join(AUTH_DIR, `${role}.json`)
}

/**
 * Reuses the session created by `global-setup.ts`. A missing file means the
 * run has no credentials for that role: Playwright must get an empty state
 * instead of failing while opening the context, so the spec can skip itself.
 */
export function storageStateFor(role: E2ERole): string | EmptyStorageState {
  const file = authStatePath(role)

  return existsSync(file) ? file : { cookies: [], origins: [] }
}
