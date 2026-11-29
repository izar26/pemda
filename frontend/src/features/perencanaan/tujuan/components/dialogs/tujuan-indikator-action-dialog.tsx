import { useEffect, useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { Flag, Loader2, Sparkles } from 'lucide-react'
import { perencanaanService } from '@/services/perencanaan-service'
import type {
  TujuanIndikatorFormData,
  TujuanIndikatorItem,
  TujuanPenilaianItem,
} from '@/types/perencanaan'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import {
  Form,
  FormControl,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from '@/components/ui/form'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'

export const tujuanIndikatorFormSchema = z.object({
  indikator: z
    .string()
    .min(3, 'Nama Indikator Tujuan minimal 3 karakter.')
    .max(1000, 'Nama Indikator Tujuan maksimal 1000 karakter.'),
  target: z.string().max(100, 'Target maksimal 100 karakter.').optional(),
  satuan: z.string().max(100, 'Satuan maksimal 100 karakter.').optional(),
})

export type TujuanIndikatorFormValues = z.infer<typeof tujuanIndikatorFormSchema>

export interface TujuanIndikatorActionDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  parentTujuan?: TujuanPenilaianItem | null
  currentTujuanIndikator?: TujuanIndikatorItem | null
  onSuccess: () => void
}

export function TujuanIndikatorActionDialog({
  open,
  onOpenChange,
  parentTujuan,
  currentTujuanIndikator,
  onSuccess,
}: TujuanIndikatorActionDialogProps) {
  const [isSubmitting, setIsSubmitting] = useState(false)
  const isEdit = Boolean(currentTujuanIndikator)

  const form = useForm<TujuanIndikatorFormValues>({
    resolver: zodResolver(tujuanIndikatorFormSchema),
    defaultValues: {
      indikator: '',
      target: '',
      satuan: '',
    },
  })

  const currentId = currentTujuanIndikator?.id
  const parentTujuanId = parentTujuan?.id

  useEffect(() => {
    if (!open) return
    if (currentTujuanIndikator) {
      form.reset({
        indikator: currentTujuanIndikator.indikator,
        target: currentTujuanIndikator.target || '',
        satuan: currentTujuanIndikator.satuan || '',
      })
    } else {
      form.reset({
        indikator: '',
        target: '',
        satuan: '',
      })
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, currentId, parentTujuanId])

  async function onSubmit(values: TujuanIndikatorFormValues) {
    if (!parentTujuan) return
    setIsSubmitting(true)
    try {
      const payload: TujuanIndikatorFormData = {
        indikator: values.indikator.trim(),
        target: values.target?.trim() || null,
        satuan: values.satuan?.trim() || null,
      }

      if (isEdit && currentTujuanIndikator) {
        await perencanaanService.updateTujuanIndikator(
          parentTujuan.id,
          currentTujuanIndikator.id,
          payload
        )
        toast.success('Indikator Tujuan berhasil diperbarui.')
      } else {
        await perencanaanService.createTujuanIndikator(parentTujuan.id, payload)
        toast.success('Indikator Tujuan berhasil ditambahkan.')
      }

      onSuccess()
      onOpenChange(false)
    } catch (error) {
      if (isAxiosError(error) && error.response?.data?.message) {
        toast.error(error.response.data.message)
      } else {
        toast.error('Gagal menyimpan Indikator Tujuan.')
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className='sm:max-w-lg max-h-[88vh] flex flex-col p-0 gap-0 overflow-hidden shadow-2xl'>
        <DialogHeader className='px-6 pt-5 pb-4 border-b bg-muted/10 shrink-0 text-start'>
          <div className='flex items-center gap-3'>
            <div className='flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary'>
              <Sparkles className='h-5 w-5' />
            </div>
            <div>
              <DialogTitle className='text-lg font-bold text-foreground'>
                {isEdit ? 'Ubah Indikator Tujuan' : 'Tambah Indikator Tujuan'}
              </DialogTitle>
              <DialogDescription className='text-xs text-muted-foreground mt-0.5'>
                {isEdit
                  ? 'Perbarui Indikator Kinerja (IK), Target, dan Satuan pada Tujuan Strategis.'
                  : 'Tambahkan Indikator Tujuan yang akan muncul pada Form 2B.'}
              </DialogDescription>
            </div>
          </div>
        </DialogHeader>

        <div className='flex-1 overflow-y-auto px-6 py-4 min-h-0'>
          <Form {...form}>
            <form
              id='tujuan-indikator-action-form'
              onSubmit={form.handleSubmit(onSubmit)}
              className='space-y-4'
            >
              <div className='rounded-lg border bg-muted/20 p-3.5 space-y-1.5'>
                <span className='text-[10px] font-semibold uppercase tracking-wider text-muted-foreground flex items-center gap-1.5'>
                  <Flag className='h-3 w-3 text-primary' />
                  Tujuan Strategis Induk
                </span>
                <p className='text-xs font-medium text-foreground leading-relaxed'>
                  {parentTujuan?.tujuan || '-'}
                </p>
              </div>

              <FormField
                control={form.control}
                name='indikator'
                render={({ field }) => (
                  <FormItem>
                    <FormLabel className='text-xs font-semibold'>
                      Indikator Kinerja (IK) <span className='text-destructive'>*</span>
                    </FormLabel>
                    <FormControl>
                      <Textarea
                        {...field}
                        rows={3}
                        disabled={isSubmitting}
                        placeholder='Contoh: Persentase keterbukaan informasi publik perangkat daerah...'
                        className='text-xs resize-none'
                      />
                    </FormControl>
                    <FormMessage className='text-[11px]' />
                  </FormItem>
                )}
              />

              <div className='grid grid-cols-1 sm:grid-cols-2 gap-3'>
                <FormField
                  control={form.control}
                  name='target'
                  render={({ field }) => (
                    <FormItem>
                      <FormLabel className='text-xs font-semibold'>Target</FormLabel>
                      <FormControl>
                        <Input
                          {...field}
                          disabled={isSubmitting}
                          placeholder='Contoh: 90 atau 85.5'
                          className='h-9 text-xs'
                        />
                      </FormControl>
                      <FormMessage className='text-[11px]' />
                    </FormItem>
                  )}
                />

                <FormField
                  control={form.control}
                  name='satuan'
                  render={({ field }) => (
                    <FormItem>
                      <FormLabel className='text-xs font-semibold'>Satuan</FormLabel>
                      <FormControl>
                        <Input
                          {...field}
                          disabled={isSubmitting}
                          placeholder='Contoh: %, Indeks, Dokumen'
                          className='h-9 text-xs'
                        />
                      </FormControl>
                      <FormMessage className='text-[11px]' />
                    </FormItem>
                  )}
                />
              </div>
            </form>
          </Form>
        </div>

        <DialogFooter className='px-6 py-4 border-t bg-muted/10 shrink-0 gap-2 sm:gap-2'>
          <Button
            type='button'
            variant='outline'
            size='sm'
            disabled={isSubmitting}
            onClick={() => onOpenChange(false)}
          >
            Batal
          </Button>
          <Button
            type='submit'
            form='tujuan-indikator-action-form'
            size='sm'
            disabled={isSubmitting}
          >
            {isSubmitting && <Loader2 className='h-3.5 w-3.5 mr-1.5 animate-spin' />}
            {isEdit ? 'Simpan Perubahan' : 'Simpan Indikator Tujuan'}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
