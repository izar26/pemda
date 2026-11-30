import { useCallback, useState } from 'react'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { usePermissions } from '@/hooks/use-permissions'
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

export interface DeleteWithForceFallbackOptions<TResult = unknown> {
  type: ForceDeleteEntityType
  id: string
  fallbackError: string
  action: () => Promise<TResult>
  successMessage?: string | ((result: TResult) => string)
  onCloseNormal: () => void
  onSuccess?: () => void
  onForceDelete: (target: ForceDeleteTarget) => void
  allowForceDelete?: boolean
  precheckBlockerMessage?: string | null
}

export function useDeleteWithForceFallback() {
  const [isDeleting, setIsDeleting] = useState(false)
  const { isSuperadmin } = usePermissions()

  const executeDelete = useCallback(
    async <TResult = unknown>(
      options: DeleteWithForceFallbackOptions<TResult>
    ): Promise<void> => {
      const canForceDelete = isSuperadmin && (options.allowForceDelete ?? true)

      if (options.precheckBlockerMessage) {
        if (canForceDelete) {
          options.onCloseNormal()
          options.onForceDelete({
            type: options.type,
            id: options.id,
            blockerMessage: options.precheckBlockerMessage,
            onSuccess: options.onSuccess,
          })
          return
        }
        toast.error(options.precheckBlockerMessage)
        return
      }

      setIsDeleting(true)
      try {
        const result = await options.action()
        let message: string | undefined
        if (typeof options.successMessage === 'function') {
          message = options.successMessage(result)
        } else if (typeof options.successMessage === 'string') {
          message = options.successMessage
        } else if (
          result &&
          typeof result === 'object' &&
          'message' in result &&
          typeof (result as { message?: unknown }).message === 'string'
        ) {
          message = (result as { message: string }).message
        }

        if (message) {
          toast.success(message)
        }
        options.onSuccess?.()
        options.onCloseNormal()
      } catch (error) {
        const msg = extractApiErrorMessage(error, options.fallbackError)
        if (canForceDelete && isValidationBlockerError(error)) {
          options.onCloseNormal()
          options.onForceDelete({
            type: options.type,
            id: options.id,
            blockerMessage: msg,
            onSuccess: options.onSuccess,
          })
          return
        }
        toast.error(msg)
      } finally {
        setIsDeleting(false)
      }
    },
    [isSuperadmin]
  )

  return { isDeleting, executeDelete, isSuperadmin }
}
