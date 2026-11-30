import { useCallback, useEffect, useState } from 'react'
import { isAxiosError } from 'axios'
import { useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, Lock, ShieldAlert, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import {
  forceDeleteService,
  type ForceDeleteEntityType,
  type ForceDeleteImpactResponse,
} from '@/services/force-delete-service'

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

interface ForceDeleteDialogProps {
  target: ForceDeleteTarget | null
  onClose: () => void
}

export function ForceDeleteDialog({ target, onClose }: ForceDeleteDialogProps) {
  const queryClient = useQueryClient()
  const [impact, setImpact] = useState<ForceDeleteImpactResponse | null>(null)
  const [isLoadingImpact, setIsLoadingImpact] = useState(false)
  const [loadError, setLoadError] = useState<string | null>(null)
  const [acknowledged, setAcknowledged] = useState(false)
  const [confirmText, setConfirmText] = useState('')
  const [isExecuting, setIsExecuting] = useState(false)

  useEffect(() => {
    if (!target) {
      setImpact(null)
      setLoadError(null)
      setAcknowledged(false)
      setConfirmText('')
      return
    }

    let cancelled = false
    setIsLoadingImpact(true)
    setLoadError(null)
    setAcknowledged(false)
    setConfirmText('')

    forceDeleteService
      .getImpact(target.type, target.id)
      .then((data) => {
        if (!cancelled) {
          setImpact(data)
        }
      })
      .catch((error: unknown) => {
        if (!cancelled) {
          setLoadError(extractApiErrorMessage(error, 'Gagal memuat rincian dampak penghapusan.'))
        }
      })
      .finally(() => {
        if (!cancelled) {
          setIsLoadingImpact(false)
        }
      })

    return () => {
      cancelled = true
    }
  }, [target])

  const phrase = impact?.confirm_phrase || 'HAPUS'
  const canSubmit = Boolean(
    impact?.can_force_delete &&
      acknowledged &&
      confirmText.trim() === phrase &&
      !isExecuting &&
      !isLoadingImpact
  )

  async function handleExecute() {
    if (!target || !canSubmit) return
    setIsExecuting(true)
    try {
      const result = await forceDeleteService.execute({
        type: target.type,
        id: target.id,
        confirmation_text: confirmText.trim(),
      })
      toast.success(result.message)
      queryClient.invalidateQueries({ queryKey: ['audit-logs'] })
      queryClient.invalidateQueries({ queryKey: ['dashboard'] })
      target.onSuccess?.()
      onClose()
    } catch (error: unknown) {
      toast.error(extractApiErrorMessage(error, 'Gagal melakukan penghapusan paksa.'))
    } finally {
      setIsExecuting(false)
    }
  }

  return (
    <Dialog open={Boolean(target)} onOpenChange={(open) => !open && !isExecuting && onClose()}>
      <DialogContent className='sm:max-w-lg max-h-[90vh] overflow-y-auto'>
        <DialogHeader>
          <DialogTitle className='flex items-center gap-2 text-destructive'>
            <ShieldAlert className='h-5 w-5 shrink-0' />
            <span>Hapus Paksa Semua Turunan (Superadmin)</span>
          </DialogTitle>
          <DialogDescription className='text-xs'>
            Mode penghapusan tingkat lanjut. Seluruh data di bawah induk ini beserta form langkah
            berikutnya akan dihapus permanen tanpa sisa.
          </DialogDescription>
        </DialogHeader>

        <div className='space-y-3 text-xs'>
          {target?.blockerMessage && (
            <div className='rounded-md border border-amber-500/30 bg-amber-500/10 p-2.5 text-amber-900 dark:text-amber-300 leading-relaxed'>
              <span className='font-semibold'>Alasan penolakan standar: </span>
              {target.blockerMessage}
            </div>
          )}

          {isLoadingImpact && (
            <div className='space-y-2 py-2'>
              <Skeleton className='h-5 w-3/4' />
              <Skeleton className='h-24 w-full' />
            </div>
          )}

          {loadError && (
            <div className='rounded-md border border-destructive/30 bg-destructive/10 p-3 text-destructive'>
              {loadError}
            </div>
          )}

          {impact && !isLoadingImpact && (
            <>
              <div className='rounded-md border bg-muted/40 p-2.5'>
                <div className='text-[11px] text-muted-foreground'>Target Penghapusan</div>
                <div className='font-semibold text-foreground break-words mt-0.5'>
                  {impact.target_label}
                </div>
              </div>

              {!impact.can_force_delete ? (
                <div className='rounded-md border border-destructive/30 bg-destructive/10 p-3 text-destructive flex items-start gap-2'>
                  <Lock className='h-4 w-4 shrink-0 mt-0.5' />
                  <div>
                    <p className='font-semibold'>Diblokir Mutlak</p>
                    <p className='mt-0.5'>{impact.blocked_reason}</p>
                  </div>
                </div>
              ) : (
                <>
                  <div className='rounded-md border border-destructive/30 bg-destructive/5 p-3 space-y-2'>
                    <div className='flex items-center justify-between gap-2'>
                      <span className='font-semibold text-destructive flex items-center gap-1.5'>
                        <AlertTriangle className='h-4 w-4 shrink-0' />
                        Rincian Data Turunan yang Akan Ikut Dihapus
                      </span>
                      <Badge variant='destructive' className='font-mono text-[11px]'>
                        {impact.total_affected} total item
                      </Badge>
                    </div>

                    {impact.impacts.length === 0 ? (
                      <p className='text-muted-foreground'>
                        Tidak ada data turunan tambahan selain target utama.
                      </p>
                    ) : (
                      <ul className='space-y-1 max-h-48 overflow-y-auto pr-1'>
                        {impact.impacts.map((item) => (
                          <li
                            key={item.label}
                            className='flex items-center justify-between gap-2 rounded bg-background/80 px-2 py-1 border border-border/60'
                          >
                            <span className='text-foreground'>{item.label}</span>
                            <Badge variant='secondary' className='font-mono text-[11px]'>
                              {item.count}
                            </Badge>
                          </li>
                        ))}
                      </ul>
                    )}

                    {impact.warning_notes.length > 0 && (
                      <div className='space-y-1 pt-1 border-t border-destructive/20 text-[11px] text-destructive'>
                        {impact.warning_notes.map((note) => (
                          <p key={note}>• {note}</p>
                        ))}
                      </div>
                    )}
                  </div>

                  {/* Layer 1 Confirmation: Checkbox */}
                  <div className='flex items-start gap-2.5 rounded-md border p-2.5 bg-background'>
                    <Checkbox
                      id='force-delete-ack'
                      checked={acknowledged}
                      onCheckedChange={(checked) => setAcknowledged(checked === true)}
                    />
                    <Label
                      htmlFor='force-delete-ack'
                      className='text-xs font-normal leading-relaxed cursor-pointer'
                    >
                      Saya memahami bahwa seluruh data di atas akan dihapus{' '}
                      <strong className='text-destructive'>permanen tanpa sisa</strong> dan tidak
                      dapat dibatalkan (tidak ada undo).
                    </Label>
                  </div>

                  {/* Layer 2 Confirmation: Type Phrase */}
                  <div className='space-y-1.5'>
                    <Label htmlFor='force-delete-phrase' className='text-xs'>
                      Ketik <code className='font-mono font-bold text-destructive'>{phrase}</code>{' '}
                      untuk mengonfirmasi:
                    </Label>
                    <Input
                      id='force-delete-phrase'
                      value={confirmText}
                      onChange={(e) => setConfirmText(e.target.value)}
                      placeholder={phrase}
                      autoComplete='off'
                      className='font-mono text-xs'
                    />
                  </div>
                </>
              )}
            </>
          )}
        </div>

        <DialogFooter className='gap-2 sm:gap-0'>
          <Button type='button' variant='outline' onClick={onClose} disabled={isExecuting}>
            Batal
          </Button>
          {impact?.can_force_delete && (
            <Button
              type='button'
              variant='destructive'
              disabled={!canSubmit}
              onClick={handleExecute}
              className='gap-1.5'
            >
              <Trash2 className='h-4 w-4' />
              {isExecuting ? 'Menghapus...' : 'Hapus Paksa Permanen'}
            </Button>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
