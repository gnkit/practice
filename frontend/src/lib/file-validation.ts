import i18n from '@/i18n'

export interface FileRules {
  maxMb: number
  extensions: string[]
}

export const REPORT_FILE_RULES: FileRules = {
  maxMb: 10,
  extensions: ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'zip'],
}

export const CHARACTERISTIC_FILE_RULES: FileRules = {
  maxMb: 10,
  extensions: ['pdf', 'jpg', 'jpeg', 'png'],
}

export const ORDER_DOCUMENT_FILE_RULES: FileRules = {
  maxMb: 10,
  extensions: ['pdf', 'doc', 'docx'],
}

export const IMPORT_FILE_RULES: FileRules = {
  maxMb: 64,
  extensions: ['xls', 'xlsx', 'csv'],
}

/**
 * Client-side guard before the request: a clear message instead of a 413/422
 * after a multi-megabyte upload. The server remains authoritative.
 */
export function validateFile(file: File, rules: FileRules): string | null {
  const extension = file.name.split('.').pop()?.toLowerCase() ?? ''

  if (!rules.extensions.includes(extension)) {
    return i18n.t('errors.fileType', { types: rules.extensions.join(', ') })
  }

  if (file.size > rules.maxMb * 1024 * 1024) {
    return i18n.t('errors.fileTooLarge', { max: rules.maxMb })
  }

  return null
}
