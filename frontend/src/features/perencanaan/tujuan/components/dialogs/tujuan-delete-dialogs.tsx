import { useState } from 'react'
import { toast } from 'sonner'
import { AlertTriangle, Trash2 } from 'lucide-react'
import { perencanaanService } from '@/services/perencanaan-service'
import { usePermissions } from '@/hooks/use-permissions'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { ForceDeleteDialog } from '@/components/force-delete-dialog'
import {
  extractApiErrorMessage,
  isValidationBlockerError,
  useForceDeleteModal,
} from '@/lib/force-delete-helpers'
import type { ForceDeleteEntityType } from '@/services/force-delete-service'
import { useTujuan } from '../tujuan-provider'

export interface TujuanDeleteDialogsProps {
  onSuccess: () => void
}

export function TujuanDeleteDialogs({ onSuccess }: { onSuccess: () => void }) {
  const {
    open,
    setOpen,
    currentRow,
    setCurrentRow,
    currentTujuanIndikator,
    setCurrentTujuanIndikator,
    currentSasaran,
    setCurrentSasaran,
    currentIndikator,
    setCurrentIndikator,
  } = useTujuan()
  const [isDeleting, setIsDeleting] = useState(false)
  const { isSuperadmin } = usePermissions()
  const { forceDeleteTarget, openForceDelete, closeForceDelete } = useForceDeleteModal()

  async function runDelete(options: {
    type: ForceDeleteEntityType
    id: string
    fallbackError: string
    action: () => Promise<{ message: string }>
    onCloseNormal: () => void
  }) {
    setIsDeleting(true)
    try {
      const res = await options.action()
      toast.success(res.message)
      onSuccess()
      options.onCloseNormal()
    } catch (error) {
      const msg = extractApiErrorMessage(error, options.fallbackError)
      if (isSuperadmin && isValidationBlockerError(error)) {
        options.onCloseNormal()
        openForceDelete({
          type: options.type,
          id: options.id,
          blockerMessage: msg,
          onSuccess,
        })
        return
      }
      toast.error(msg)
    } finally {
      setIsDeleting(false)
    }
  }

  async function handleDeleteTujuan() {
    if (!currentRow) return
    await runDelete({
      type: 'tujuan',
      id: currentRow.id,
      fallbackError: 'Gagal menghapus data tujuan.',
      action: () => perencanaanService.deleteTujuan(currentRow.id),
      onCloseNormal: () => {
        setOpen(null)
        setCurrentRow(null)
      },
    })
  }

  async function handleDeleteSasaran() {
    if (!currentSasaran) return
    await runDelete({
      type: 'sasaran',
      id: currentSasaran.id,
      fallbackError: 'Gagal menghapus data sasaran.',
      action: () => perencanaanService.deleteSasaran(currentSasaran.id),
      onCloseNormal: () => {
        setOpen(null)
        setCurrentSasaran(null)
      },
    })
  }

  async function handleDeleteIndikator() {
    if (!currentIndikator) return
    await runDelete({
      type: 'indikator',
      id: currentIndikator.id,
      fallbackError: 'Gagal menghapus data indikator.',
      action: () => perencanaanService.deleteIndikator(currentIndikator.id),
      onCloseNormal: () => {
        setOpen(null)
        setCurrentIndikator(null)
      },
    })
  }

  async function handleDeleteTujuanIndikator() {
    if (!currentRow || !currentTujuanIndikator) return
    await runDelete({
      type: 'tujuan-indikator',
      id: currentTujuanIndikator.id,
      fallbackError: 'Gagal menghapus Indikator Tujuan.',
      action: () =>
        perencanaanService.deleteTujuanIndikator(currentRow.id, currentTujuanIndikator.id),
      onCloseNormal: () => {
        setOpen(null)
        setCurrentTujuanIndikator(null)
      },
    })
  }

  return (
    <>
      {/* Delete Tujuan */}
      {currentRow && (
        <ConfirmDialog
          open={open === 'delete'}
          onOpenChange={(val) => {
            if (!val) {
              setOpen(null)
              setCurrentRow(null)
            }
          }}
          handleConfirm={handleDeleteTujuan}
          isLoading={isDeleting}
          title={
            <span className='flex items-center gap-2 text-destructive'>
              <AlertTriangle className='h-5 w-5' />
              Hapus Tujuan Strategis
            </span>
          }
          desc={
            <div className='space-y-2 text-xs'>
              <p>
                Apakah Anda yakin ingin menghapus tujuan pada{' '}
                <span className='font-semibold text-foreground'>
                  {currentRow.opd?.nama}
                </span>
                ?
              </p>
              <div className='rounded-md bg-muted/60 p-2.5 border text-foreground font-medium'>
                &ldquo;{currentRow.tujuan}&rdquo;
              </div>
              <p className='text-destructive font-medium'>
                Perhatian: Penghapusan akan ditolak oleh sistem jika tujuan ini masih memiliki Sasaran/Indikator atau digunakan pada Konteks Penilaian (Form 2B). Bersihkan data dari bawah terlebih dahulu.
              </p>
            </div>
          }
          confirmText={
            <span className='flex items-center gap-1.5'>
              <Trash2 className='h-3.5 w-3.5' />
              Ya, Hapus Tujuan
            </span>
          }
          destructive
        />
      )}

      {/* Delete Sasaran */}
      {currentSasaran && (
        <ConfirmDialog
          open={open === 'delete-sasaran'}
          onOpenChange={(val) => {
            if (!val) {
              setOpen(null)
              setCurrentSasaran(null)
            }
          }}
          handleConfirm={handleDeleteSasaran}
          isLoading={isDeleting}
          title={
            <span className='flex items-center gap-2 text-destructive'>
              <AlertTriangle className='h-5 w-5' />
              Hapus Sasaran Strategis
            </span>
          }
          desc={
            <div className='space-y-2 text-xs'>
              <p>Apakah Anda yakin ingin menghapus sasaran ini?</p>
              <div className='rounded-md bg-muted/60 p-2.5 border text-foreground font-medium'>
                &ldquo;{currentSasaran.sasaran}&rdquo;
              </div>
              <p className='text-destructive font-medium'>
                Perhatian: Penghapusan akan ditolak oleh sistem jika sasaran ini masih memiliki Indikator atau digunakan pada Konteks Penilaian (Form 2B). Bersihkan data dari bawah terlebih dahulu.
              </p>
            </div>
          }
          confirmText={
            <span className='flex items-center gap-1.5'>
              <Trash2 className='h-3.5 w-3.5' />
              Ya, Hapus Sasaran
            </span>
          }
          destructive
        />
      )}

      {/* Delete Indikator */}
      {currentIndikator && (
        <ConfirmDialog
          open={open === 'delete-indikator'}
          onOpenChange={(val) => {
            if (!val) {
              setOpen(null)
              setCurrentIndikator(null)
            }
          }}
          handleConfirm={handleDeleteIndikator}
          isLoading={isDeleting}
          title={
            <span className='flex items-center gap-2 text-destructive'>
              <AlertTriangle className='h-5 w-5' />
              Hapus Indikator Kinerja
            </span>
          }
          desc={
            <div className='space-y-2 text-xs'>
              <p>
                Apakah Anda yakin ingin menghapus indikator{' '}
                <span className='font-semibold text-foreground'>
                  ({currentIndikator.jenis})
                </span>{' '}
                berikut?
              </p>
              <div className='rounded-md bg-muted/60 p-2.5 border text-foreground font-medium'>
                &ldquo;{currentIndikator.indikator}&rdquo;
              </div>
            </div>
          }
          confirmText={
            <span className='flex items-center gap-1.5'>
              <Trash2 className='h-3.5 w-3.5' />
              Ya, Hapus Indikator
            </span>
          }
          destructive
        />
      )}

      {/* Delete Indikator Tujuan */}
      {currentRow && currentTujuanIndikator && (
        <ConfirmDialog
          open={open === 'delete-tujuan-indikator'}
          onOpenChange={(val) => {
            if (!val) {
              setOpen(null)
              setCurrentTujuanIndikator(null)
            }
          }}
          handleConfirm={handleDeleteTujuanIndikator}
          isLoading={isDeleting}
          title={
            <span className='flex items-center gap-2 text-destructive'>
              <AlertTriangle className='h-5 w-5' />
              Hapus Indikator Tujuan
            </span>
          }
          desc={
            <div className='space-y-2 text-xs'>
              <p>Apakah Anda yakin ingin menghapus Indikator Tujuan berikut?</p>
              <div className='rounded-md bg-muted/60 p-2.5 border text-foreground font-medium'>
                &ldquo;{currentTujuanIndikator.indikator}&rdquo;
              </div>
            </div>
          }
          confirmText={
            <span className='flex items-center gap-1.5'>
              <Trash2 className='h-3.5 w-3.5' />
              Ya, Hapus Indikator Tujuan
            </span>
          }
          destructive
        />
      )}

      <ForceDeleteDialog target={forceDeleteTarget} onClose={closeForceDelete} />
    </>
  )
}
