import { useEffect, useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { Building2, Loader2, AlertTriangle, Trash2 } from 'lucide-react'
import { opdService } from '@/services/opd-service'
import { OPD_CATEGORIES, type OpdItem, type OpdPayload } from '@/types/opd'
import { useOpd } from './opd-provider'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { usePermissions } from '@/hooks/use-permissions'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { ForceDeleteDialog } from '@/components/force-delete-dialog'
import {
  extractApiErrorMessage,
  isValidationBlockerError,
  useForceDeleteModal,
  type ForceDeleteTarget,
} from '@/lib/force-delete-helpers'
import {
  Form,
  FormControl,
  FormDescription,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from '@/components/ui/form'
import { Input } from '@/components/ui/input'
import { Button } from '@/components/ui/button'
import { Switch } from '@/components/ui/switch'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'

const opdFormSchema = z.object({
  nama: z.string().min(3, 'Nama perangkat daerah minimal 3 karakter').max(255),
  kode: z.string().min(2, 'Kode instansi minimal 2 karakter').max(50),
  kategori: z.string().min(1, 'Pilih kategori perangkat daerah'),
  kepala: z.string().max(255).optional(),
  is_active: z.boolean(),
})

type OpdFormValues = z.infer<typeof opdFormSchema>

interface OpdActionDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  currentRow?: OpdItem | null
  onSuccess: () => void
}

export function OpdActionDialog({
  open,
  onOpenChange,
  currentRow,
  onSuccess,
}: OpdActionDialogProps) {
  const [isSubmitting, setIsSubmitting] = useState(false)
  const isEdit = !!currentRow

  const form = useForm<OpdFormValues>({
    resolver: zodResolver(opdFormSchema),
    defaultValues: {
      nama: '',
      kode: '',
      kategori: 'Dinas',
      kepala: '',
      is_active: true,
    },
  })

  useEffect(() => {
    if (open) {
      if (currentRow) {
        form.reset({
          nama: currentRow.nama,
          kode: currentRow.kode,
          kategori: currentRow.kategori,
          kepala: currentRow.kepala || '',
          is_active: currentRow.is_active,
        })
      } else {
        form.reset({
          nama: '',
          kode: '',
          kategori: 'Dinas',
          kepala: '',
          is_active: true,
        })
      }
    }
  }, [open, currentRow, form])

  async function onSubmit(values: OpdFormValues) {
    setIsSubmitting(true)
    try {
      const payload: OpdPayload = {
        nama: values.nama.trim(),
        kode: values.kode.trim(),
        kategori: values.kategori,
        kepala: values.kepala?.trim() || null,
        is_active: values.is_active,
      }
      if (isEdit && currentRow) {
        payload.urutan = currentRow.urutan
      }

      if (isEdit && currentRow) {
        await opdService.updateOpd(currentRow.id, payload)
        toast.success(`Perangkat daerah "${payload.nama}" berhasil diperbarui.`)
      } else {
        await opdService.createOpd(payload)
        toast.success(`Perangkat daerah "${payload.nama}" berhasil ditambahkan.`)
      }

      onSuccess()
      onOpenChange(false)
    } catch (error) {
      const msg =
        isAxiosError(error) && error.response?.data?.message
          ? error.response.data.message
          : 'Terjadi kesalahan saat menyimpan perangkat daerah.'
      toast.error(msg)
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className='sm:max-w-lg max-h-[88vh] flex flex-col p-0 gap-0 overflow-hidden shadow-2xl'>
        <DialogHeader className='px-6 pt-5 pb-4 border-b bg-muted/10 shrink-0 text-start'>
          <div className='flex items-center gap-3'>
            <div className='flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary'>
              <Building2 className='h-5 w-5' />
            </div>
            <div>
              <DialogTitle className='text-base font-bold text-foreground'>
                {isEdit ? 'Edit Perangkat Daerah' : 'Tambah Perangkat Daerah'}
              </DialogTitle>
              <DialogDescription className='text-xs text-muted-foreground mt-0.5'>
                {isEdit
                  ? 'Perbarui data instansi, kode singkatan, atau kepala perangkat daerah.'
                  : 'Daftarkan instansi perangkat daerah baru ke dalam portal pemerintah daerah.'}
              </DialogDescription>
            </div>
          </div>
        </DialogHeader>

        <div className='flex-1 overflow-y-auto px-6 py-4 min-h-0'>
          <Form {...form}>
            <form
              id='opd-action-form'
              onSubmit={form.handleSubmit(onSubmit)}
              className='space-y-4'
            >
              {/* Nama OPD */}
              <FormField
                control={form.control}
                name='nama'
                render={({ field }) => (
                  <FormItem>
                    <FormLabel className='text-xs font-semibold'>
                      Nama Perangkat Daerah (OPD) <span className='text-destructive'>*</span>
                    </FormLabel>
                    <FormControl>
                      <Input
                        placeholder='Contoh: Dinas Komunikasi dan Informatika'
                        disabled={isSubmitting}
                        {...field}
                      />
                    </FormControl>
                    <FormMessage className='text-xs' />
                  </FormItem>
                )}
              />

              <div className='grid grid-cols-1 sm:grid-cols-2 gap-3'>
                {/* Kode OPD */}
                <FormField
                  control={form.control}
                  name='kode'
                  render={({ field }) => (
                    <FormItem>
                      <FormLabel className='text-xs font-semibold'>
                        Kode / Singkatan <span className='text-destructive'>*</span>
                      </FormLabel>
                      <FormControl>
                        <Input
                          placeholder='Contoh: Diskominfo, Setda'
                          disabled={isSubmitting}
                          {...field}
                        />
                      </FormControl>
                      <FormMessage className='text-xs' />
                    </FormItem>
                  )}
                />

                {/* Kategori */}
                <FormField
                  control={form.control}
                  name='kategori'
                  render={({ field }) => (
                    <FormItem>
                      <FormLabel className='text-xs font-semibold'>
                        Kategori Instansi <span className='text-destructive'>*</span>
                      </FormLabel>
                      <Select
                        disabled={isSubmitting}
                        onValueChange={field.onChange}
                        value={field.value}
                      >
                        <FormControl>
                          <SelectTrigger className='w-full'>
                            <SelectValue placeholder='Pilih kategori...' />
                          </SelectTrigger>
                        </FormControl>
                        <SelectContent>
                          {OPD_CATEGORIES.map((kat) => (
                            <SelectItem key={kat} value={kat}>
                              {kat}
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                      <FormMessage className='text-xs' />
                    </FormItem>
                  )}
                />
              </div>

              <div className='pt-1'>
                {/* Status Aktif */}
                <FormField
                  control={form.control}
                  name='is_active'
                  render={({ field }) => (
                    <FormItem className='flex flex-row items-center justify-between rounded-lg border p-3 shadow-2xs'>
                      <div className='space-y-0.5'>
                        <FormLabel className='text-xs font-semibold'>Status Aktif</FormLabel>
                        <FormDescription className='text-[10px] text-muted-foreground'>
                          {field.value ? 'Dapat dipilih pegawai' : 'Dinonaktifkan'}
                        </FormDescription>
                      </div>
                      <FormControl>
                        <Switch
                          checked={field.value}
                          onCheckedChange={field.onChange}
                          disabled={isSubmitting}
                        />
                      </FormControl>
                    </FormItem>
                  )}
                />
              </div>
            </form>
          </Form>
        </div>

        <DialogFooter className='px-6 py-3 border-t bg-muted/10 shrink-0 flex items-center justify-end gap-2'>
          <Button
            type='button'
            variant='outline'
            size='sm'
            onClick={() => onOpenChange(false)}
            disabled={isSubmitting}
          >
            Batal
          </Button>
          <Button
            type='submit'
            form='opd-action-form'
            size='sm'
            disabled={isSubmitting}
            className='min-w-[120px]'
          >
            {isSubmitting ? (
              <>
                <Loader2 className='mr-2 h-4 w-4 animate-spin' />
                Menyimpan...
              </>
            ) : isEdit ? (
              'Simpan Perubahan'
            ) : (
              'Tambah Instansi'
            )}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

interface OpdDeleteDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  currentRow: OpdItem | null
  onSuccess: () => void
  onForceDelete: (target: ForceDeleteTarget) => void
}

export function OpdDeleteDialog({
  open,
  onOpenChange,
  currentRow,
  onSuccess,
  onForceDelete,
}: OpdDeleteDialogProps) {
  const [isDeleting, setIsDeleting] = useState(false)
  const { isSuperadmin } = usePermissions()

  if (!currentRow) return null

  const hasUsers = (currentRow.users_count ?? 0) > 0

  async function handleDelete() {
    if (!currentRow) return
    if (hasUsers) {
      if (isSuperadmin) {
        onOpenChange(false)
        onForceDelete({
          type: 'opd',
          id: currentRow.id,
          blockerMessage: `Masih terdapat ${currentRow.users_count} pegawai yang ditugaskan di instansi ini.`,
          onSuccess,
        })
      }
      return
    }
    setIsDeleting(true)
    try {
      await opdService.deleteOpd(currentRow.id)
      toast.success(`Perangkat daerah "${currentRow.nama}" berhasil dihapus.`)
      onSuccess()
      onOpenChange(false)
    } catch (error) {
      const msg = extractApiErrorMessage(error, 'Gagal menghapus perangkat daerah.')
      if (isSuperadmin && isValidationBlockerError(error)) {
        onOpenChange(false)
        onForceDelete({
          type: 'opd',
          id: currentRow.id,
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

  const title = (
    <div className='flex items-center gap-2 text-destructive'>
      <AlertTriangle className='h-5 w-5' />
      <span>Hapus Perangkat Daerah</span>
    </div>
  )

  const descContent = (
    <div className='space-y-2 text-xs'>
      <p>
        Apakah Anda yakin ingin menghapus instansi{' '}
        <strong className='text-foreground'>{currentRow.nama}</strong> ({currentRow.kode})?
      </p>

      {hasUsers ? (
        <div className='p-2.5 rounded-md bg-amber-500/10 border border-amber-500/20 text-amber-800 dark:text-amber-300 text-[11px] leading-relaxed flex items-start gap-2'>
          <AlertTriangle className='h-4 w-4 shrink-0 mt-0.5' />
          <span>
            {isSuperadmin ? (
              <>
                <strong>Perhatian:</strong> Masih terdapat <strong>{currentRow.users_count} pegawai</strong> yang ditugaskan di instansi ini. Anda dapat melanjutkan ke proses <strong>Hapus Paksa</strong> untuk menghapus seluruh data terkait instansi ini secara permanen.
              </>
            ) : (
              <>
                <strong>Perhatian:</strong> Masih terdapat <strong>{currentRow.users_count} pegawai</strong> yang ditugaskan di instansi ini. Sistem menolak penghapusan untuk melindungi integritas data pegawai.
              </>
            )}
          </span>
        </div>
      ) : (
        <div className='rounded-md border border-amber-500/20 bg-amber-500/10 p-2.5 text-amber-800 dark:text-amber-300 text-[11px] leading-relaxed'>
          {isSuperadmin
            ? 'Tindakan ini tidak dapat dibatalkan. Jika instansi ini masih memiliki data perencanaan atau risiko terkait, Anda akan diarahkan ke konfirmasi Hapus Paksa.'
            : 'Tindakan ini tidak dapat dibatalkan. Penghapusan akan ditolak oleh sistem jika OPD ini masih memiliki pegawai atau data perencanaan/risiko terkait (Tujuan, Sasaran, Indikator, Form 2B/2C). Bersihkan data dari bawah terlebih dahulu.'}
        </div>
      )}
    </div>
  )

  const showConfirmBtn = !hasUsers || isSuperadmin

  return (
    <>
      <ConfirmDialog
        open={open}
        onOpenChange={onOpenChange}
        title={title}
        desc={descContent}
        destructive
        showConfirmBtn={showConfirmBtn}
        confirmText={
          <span className='flex items-center gap-1.5'>
            <Trash2 className='h-4 w-4' />
            {hasUsers && isSuperadmin ? 'Lanjut ke Hapus Paksa' : 'Hapus Instansi'}
          </span>
        }
        cancelBtnText={showConfirmBtn ? 'Batal' : 'Tutup'}
        isLoading={isDeleting}
        handleConfirm={handleDelete}
        className='sm:max-w-md'
      />
    </>
  )
}

export function OpdDialogs({ onSuccess }: { onSuccess: () => void }) {
  const { open, setOpen, currentRow, setCurrentRow } = useOpd()
  const { forceDeleteTarget, openForceDelete, closeForceDelete } = useForceDeleteModal()

  const handleClose = () => {
    setOpen(null)
    setTimeout(() => setCurrentRow(null), 300)
  }

  return (
    <>
      <OpdActionDialog
        key='opd-add'
        open={open === 'create'}
        onOpenChange={(isOpen) => {
          if (!isOpen) handleClose()
        }}
        onSuccess={() => {
          onSuccess()
          handleClose()
        }}
      />

      {currentRow && (
        <>
          <OpdActionDialog
            key={`opd-edit-${currentRow.id}`}
            open={open === 'edit'}
            onOpenChange={(isOpen) => {
              if (!isOpen) handleClose()
            }}
            currentRow={currentRow}
            onSuccess={() => {
              onSuccess()
              handleClose()
            }}
          />

          <OpdDeleteDialog
            key={`opd-delete-${currentRow.id}`}
            open={open === 'delete'}
            onOpenChange={(isOpen) => {
              if (!isOpen) handleClose()
            }}
            currentRow={currentRow}
            onSuccess={() => {
              onSuccess()
              handleClose()
            }}
            onForceDelete={openForceDelete}
          />
        </>
      )}

      <ForceDeleteDialog target={forceDeleteTarget} onClose={closeForceDelete} />
    </>
  )
}
