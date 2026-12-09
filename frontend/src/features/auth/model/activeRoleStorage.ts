/**
 * The remembered active role is scoped by user id. A browser can be shared
 * between accounts, so a global key would let the next user inherit the
 * previous account's choice. The server remains the authority; this is only
 * a UX preference restored after login.
 */
export const ACTIVE_ROLE_STORAGE_PREFIX = 'practice.active_role'

export function activeRoleStorageKey(userId: number | string): string {
  return `${ACTIVE_ROLE_STORAGE_PREFIX}.${userId}`
}

export function readStoredActiveRole(userId: number | string): string | null {
  return window.localStorage.getItem(activeRoleStorageKey(userId))
}

export function storeActiveRole(userId: number | string, role: string | null): void {
  if (role === null) {
    clearStoredActiveRole(userId)

    return
  }

  window.localStorage.setItem(activeRoleStorageKey(userId), role)
}

export function clearStoredActiveRole(userId: number | string): void {
  window.localStorage.removeItem(activeRoleStorageKey(userId))
}

/**
 * Remove every remembered role, including the pre-103 global key. Called on
 * logout so a different account cannot inherit a preference on a shared
 * browser.
 */
export function clearAllStoredActiveRoles(): void {
  const keys: string[] = []

  for (let index = 0; index < window.localStorage.length; index += 1) {
    const key = window.localStorage.key(index)

    if (
      key !== null &&
      (key === ACTIVE_ROLE_STORAGE_PREFIX || key.startsWith(`${ACTIVE_ROLE_STORAGE_PREFIX}.`))
    ) {
      keys.push(key)
    }
  }

  for (const key of keys) {
    window.localStorage.removeItem(key)
  }
}
