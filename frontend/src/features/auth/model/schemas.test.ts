import { describe, expect, it } from 'vitest'
import { changePasswordSchema, loginSchema } from './schemas'

describe('loginSchema', () => {
  it('accepts a twelve digit IIN', () => {
    expect(loginSchema.safeParse({ iin: '990101300123', password: 'secret' }).success).toBe(true)
  })

  it('rejects a short IIN', () => {
    expect(loginSchema.safeParse({ iin: '9901', password: 'secret' }).success).toBe(false)
  })

  it('rejects an empty password', () => {
    expect(loginSchema.safeParse({ iin: '990101300123', password: '' }).success).toBe(false)
  })
})

describe('changePasswordSchema', () => {
  it('requires the current password', () => {
    expect(
      changePasswordSchema.safeParse({
        current_password: '',
        password: 'brand-new-password',
        password_confirmation: 'brand-new-password',
      }).success,
    ).toBe(false)
  })
})
