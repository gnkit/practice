import { useCallback } from 'react'
import { RemoteSelect, type RemoteOption } from '@/shared/ui/RemoteSelect'
import { loadReviewerOptions } from '../model/remoteOptions'

export interface DiaryReviewerSelectProps {
  diaryId: number
  id: string
  label: string
  value: string
  onChange: (value: string) => void
  placeholder: string
  disabled?: boolean | undefined
  initialLabel?: string | undefined
}

/**
 * Diary-scoped reviewer directory. Unlike the general user picker it must not
 * apply the active role's department scope: school reviewers often have no
 * placement at all, but they are still valid for this diary.
 */
export function DiaryReviewerSelect({
  diaryId,
  id,
  label,
  value,
  onChange,
  placeholder,
  disabled = false,
  initialLabel,
}: DiaryReviewerSelectProps) {
  const load = useCallback(
    (search: string): Promise<RemoteOption[]> => loadReviewerOptions(diaryId, search),
    [diaryId],
  )

  return (
    <RemoteSelect
      id={id}
      label={label}
      value={value}
      onChange={onChange}
      load={load}
      queryKey={`diary-reviewers-${diaryId}`}
      placeholder={placeholder}
      disabled={disabled}
      initialLabel={initialLabel}
    />
  )
}
