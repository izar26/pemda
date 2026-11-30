import { useCallback, useState } from 'react'
import { isAxiosError } from 'axios'
import type { ForceDeleteEntityType } from '@/services/force-delete-service'

export interface ForceDeleteTarget {
  type: ForceDeleteEntityType
  id: string
  blockerMessage?: string
  onSuccess?: () => void
}

export function isValidationBlockerError(error: unknown): boolean {
  return isAxiosError(error) && error.response?.status === 422
}

export function extractApiErrorMessage(error: unknown, fallback: string): string {
  if (isAxiosError<{ message?: string }>(error) && error.response?.data?.message) {
    return error.response.data.message
  }
  if (error instanceof Error && error.message) {
    return error.message
  }
  return fallback
}

export function useForceDeleteModal() {
  const [target, setTarget] = useState<ForceDeleteTarget | null>(null)

  const openForceDelete = useCallback((nextTarget: ForceDeleteTarget) => {
    setTarget(nextTarget)
  }, [])

  const closeForceDelete = useCallback(() => {
    setTarget(null)
  }, [])

  return {
    forceDeleteTarget: target,
    openForceDelete,
    closeForceDelete,
  }
}
