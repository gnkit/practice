import { Eye, EyeOff } from 'lucide-react'
import { useState, type ComponentProps, type Ref } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from './button'
import { Input } from './input'

type PasswordInputProps = ComponentProps<typeof Input> & { ref?: Ref<HTMLInputElement> }

/** Password field with a show/hide toggle; forwards refs for RHF. */
export function PasswordInput({ ref, className, ...props }: PasswordInputProps) {
  const { t } = useTranslation()
  const [visible, setVisible] = useState(false)

  return (
    <div className="relative">
      <Input
        ref={ref}
        type={visible ? 'text' : 'password'}
        className={className ? `pr-11 ${className}` : 'pr-11'}
        {...props}
      />
      <Button
        type="button"
        variant="ghost"
        size="icon"
        className="absolute right-1 top-1/2 size-9 -translate-y-1/2 sm:size-8"
        aria-label={visible ? t('auth.hidePassword') : t('auth.showPassword')}
        aria-pressed={visible}
        onClick={() => setVisible((current) => !current)}
      >
        {visible ? (
          <EyeOff className="size-4" aria-hidden="true" />
        ) : (
          <Eye className="size-4" aria-hidden="true" />
        )}
      </Button>
    </div>
  )
}
