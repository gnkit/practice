export function reviewersText(
  reviewers: { full_name: string; role_label: string; grade: number | null }[],
): string {
  if (reviewers.length === 0) {
    return '—'
  }

  return reviewers
    .map(
      (reviewer) =>
        `${reviewer.full_name} (${reviewer.role_label})` +
        (reviewer.grade === null ? '' : ` — ${reviewer.grade}`),
    )
    .join('; ')
}

export function numberOrDash(value: number | null): string {
  return value === null ? '—' : String(value)
}
