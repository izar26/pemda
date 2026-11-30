import { useState } from 'react'
import { toast } from 'sonner'
import { AlertTriangle, Trash2 } from 'lucide-react'
import { perencanaanService } from '@/services/perencanaan-service'
import type { SasaranPenilaianItem } from '@/types/perencanaan'
import { usePermissions } from '@/hooks/use-permissions'
import { ConfirmDialog } from '@/components/confirm-dialog'
import {
  ForceDeleteDialog,
  extractApiErrorMessage,
  isValidationBlockerError,
  useForceDeleteModal,
} from '@/components/force-delete-dialog'

export interface SasaranDeleteDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  currentRow: SasaranPenilaianItem
  onSuccess: () => void
}

export function SasaranDeleteDialog({
  open,
  onOpenChange,
  currentRow,
  onSuccess,
}: SasaranDeleteDialogProps) {
  const [isSubmitting, setIsSubmitting] = useState(false)
  const { isSuperadmin } = usePermissions()
  const { forceDeleteTarget, openForceDelete, closeForceDelete } = useForceDeleteModal()

  async function handleDelete() {
    setIsSubmitting(true)
    try {
      await perencanaanService.deleteSasaran(currentRow.id)
      toast.success('Sasaran strategis Renstra OPD berhasil dihapus.')
      onSuccess()
      onOpenChange(false)
    } catch (error) {
      const msg = extractApiErrorMessage(error, 'Gagal menghapus data sasaran.')
      if (isSuperadmin && isValidationBlockerError(error)) {
        onOpenChange(false)
        openForceDelete({
          type: 'sasaran',
          id: currentRow.id,
          blockerMessage: msg,
          onSuccess,
        })
        return
      }
      toast.error(msg)
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <>
      <ConfirmDialog
        open={open}
        onOpenChange={onOpenChange}
        title={
          <div className='flex items-center gap-2 text-destructive'>
            <AlertTriangle className='h-5 w-5' />
            <span>Hapus Sasaran Renstra OPD</span>
          </div>
        }
        desc={
          <div className='space-y-2 text-xs'>
            <p>
              Apakah Anda yakin ingin menghapus sasaran{' '}
              <strong className='text-foreground'>"{currentRow.sasaran}"</strong> untuk instansi{' '}
              <strong className='text-foreground'>{currentRow.opd?.nama}</strong>?
            </p>
            <div className='rounded-md border border-amber-500/20 bg-amber-500/10 p-2.5 text-amber-800 dark:text-amber-300 text-[11px] leading-relaxed'>
              Catatan: Pastikan tidak ada indikator kinerja (IKU/Indikator Renstra) yang masih terikat sebelum menghapus sasaran ini.
            </div>
          </div>
        }
        destructive
        confirmText={
          <span className='flex items-center gap-1.5'>
            <Trash2 className='h-4 w-4' />
            Hapus Sasaran
          </span>
        }
        cancelBtnText='Batal'
        isLoading={isSubmitting}
        handleConfirm={handleDelete}
        className='sm:max-w-md'
      />
      <ForceDeleteDialog target={forceDeleteTarget} onClose={closeForceDelete} />
    </>
  )
}
