import { useMutation, useQueryClient } from '@tanstack/react-query'
import { toApiError, type ApiError } from '@/lib/api-error'
import { commitImport, previewImport, type ImportBatch, type ImportType } from '../api/importsApi'

export function usePreviewImport() {
  return useMutation<ImportBatch, ApiError, { type: ImportType; file: File }>({
    mutationFn: async ({ type, file }) => {
      try {
        return await previewImport(type, file)
      } catch (error) {
        throw toApiError(error)
      }
    },
  })
}

export function useCommitImport() {
  const queryClient = useQueryClient()

  return useMutation<ImportBatch, ApiError, number>({
    mutationFn: async (id) => {
      try {
        return await commitImport(id)
      } catch (error) {
        throw toApiError(error)
      }
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['users'] }),
  })
}
