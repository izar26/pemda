import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { CalendarClock, Loader2, RotateCcw } from 'lucide-react'
import { formatPeriodeDateId } from '@/hooks/use-periode-status'
import { perencanaanService } from '@/services/perencanaan-service'
import type { PeriodePenilaianItem } from '@/types/perencanaan'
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
  FormDescription,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from '@/components/ui/form'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'

function addDaysIso(dateStr: string, days: number): string {
  const [y, m, d] = dateStr.split('-').map((n) => parseInt(n, 10))
  const dt = new Date(Date.UTC(y, m - 1, d + days))
  return dt.toISOString().slice(0, 10)
}

export interface PeriodeExtendDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  currentRow: PeriodePenilaianItem
  onSuccess: () => void
}

export function PeriodeExtendDialog({
  open,
  onOpenChange,
  currentRow,
  onSuccess,
}: PeriodeExtendDialogProps) {
  const [isSubmitting, setIsSubmitting] = useState(false)
  const minExtensionDate = addDaysIso(currentRow.tanggal_akhir, 1)

  const formSchema = z.object({
    tanggal_perpanjangan: z
      .string()
      .min(1, 'Tanggal perpanjangan wajib dipilih')
      .refine(
        (val) => val > currentRow.tanggal_akhir,
        `Tanggal perpanjangan harus setelah ${formatPeriodeDateId(currentRow.tanggal_akhir)}`
      ),
    catatan_perpanjangan: z
      .string()
      .max(500, 'Catatan maksimal 500 karakter')
      .optional(),
  })

  type FormValues = z.infer<typeof formSchema>

  const form = useForm<FormValues>({
    resolver: zodResolver(formSchema),
    defaultValues: {
      tanggal_perpanjangan: currentRow.tanggal_perpanjangan || minExtensionDate,
      catatan_perpanjangan: currentRow.catatan_perpanjangan || '',
    },
  })

  async function onSubmit(values: FormValues) {
    try {
      setIsSubmitting(true)
      await perencanaanService.extendPeriode(currentRow.id, {
        tanggal_perpanjangan: values.tanggal_perpanjangan,
        catatan_perpanjangan: values.catatan_perpanjangan?.trim() || null,
      })
      toast.success(
        `Masa perpanjangan (Periode Toleransi) ditetapkan s.d. ${formatPeriodeDateId(values.tanggal_perpanjangan)}.`
      )
      onSuccess()
    } catch (error: unknown) {
      const msg = isAxiosError<{
        message?: string
        errors?: Record<string, string[]>
      }>(error)
        ? error.response?.data?.errors?.tanggal_perpanjangan?.[0] ||
          error.response?.data?.message ||
          'Gagal menyimpan perpanjangan periode.'
        : 'Gagal menyimpan perpanjangan periode.'
      toast.error(msg)
    } finally {
      setIsSubmitting(false)
    }
  }

  async function handleRevoke() {
    try {
      setIsSubmitting(true)
      await perencanaanService.extendPeriode(currentRow.id, {
        tanggal_perpanjangan: null,
        catatan_perpanjangan: null,
      })
      toast.success('Masa perpanjangan (Periode Toleransi) berhasil dicabut.')
      onSuccess()
    } catch (error: unknown) {
      const msg = isAxiosError<{ message?: string }>(error)
        ? error.response?.data?.message || 'Gagal mencabut perpanjangan periode.'
        : 'Gagal mencabut perpanjangan periode.'
      toast.error(msg)
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className='sm:max-w-lg'>
        <DialogHeader>
          <DialogTitle className='flex items-center gap-2'>
            <CalendarClock className='h-5 w-5 text-amber-600' />
            <span>Atur Perpanjangan (Periode Toleransi)</span>
          </DialogTitle>
          <DialogDescription className='text-xs leading-relaxed'>
            Tetapkan batas waktu tambahan untuk <strong>{currentRow.nama_periode}</strong> (Tahun {currentRow.tahun_penilaian}) setelah tanggal batas resmi berakhir pada{' '}
            <strong>{formatPeriodeDateId(currentRow.tanggal_akhir)}</strong>. Tanggal perpanjangan diperbolehkan melintasi akhir tahun anggaran.
          </DialogDescription>
        </DialogHeader>

        <Form {...form}>
          <form onSubmit={form.handleSubmit(onSubmit)} className='space-y-4'>
            <FormField
              control={form.control}
              name='tanggal_perpanjangan'
              render={({ field }) => (
                <FormItem>
                  <FormLabel className='text-xs font-semibold'>
                    Tanggal Batas Toleransi <span className='text-destructive'>*</span>
                  </FormLabel>
                  <FormControl>
                    <Input
                      type='date'
                      min={minExtensionDate}
                      value={field.value}
                      onChange={field.onChange}
                    />
                  </FormControl>
                  <FormDescription className='text-[11px]'>
                    Harus lebih besar dari {formatPeriodeDateId(currentRow.tanggal_akhir)}. Selama rentang masa ini, form terbuka dengan peringatan &ldquo;PERIODE TOLERANSI&rdquo;.
                  </FormDescription>
                  <FormMessage className='text-xs' />
                </FormItem>
              )}
            />

            <FormField
              control={form.control}
              name='catatan_perpanjangan'
              render={({ field }) => (
                <FormItem>
                  <FormLabel className='text-xs font-semibold'>
                    Alasan / Catatan Perpanjangan (Opsional)
                  </FormLabel>
                  <FormControl>
                    <Textarea
                      rows={3}
                      placeholder='Contoh: Perpanjangan penyelesaian rekonsiliasi data akhir tahun OPD...'
                      value={field.value || ''}
                      onChange={field.onChange}
                    />
                  </FormControl>
                  <FormMessage className='text-xs' />
                </FormItem>
              )}
            />

            <DialogFooter className='flex-col-reverse gap-2 sm:flex-row sm:justify-between pt-2'>
              <div>
                {currentRow.tanggal_perpanjangan && (
                  <Button
                    type='button'
                    variant='outline'
                    size='sm'
                    disabled={isSubmitting}
                    onClick={() => void handleRevoke()}
                    className='gap-1.5 text-destructive border-destructive/40 hover:bg-destructive/10'
                  >
                    <RotateCcw className='h-3.5 w-3.5' />
                    <span>Cabut Perpanjangan</span>
                  </Button>
                )}
              </div>
              <div className='flex items-center justify-end gap-2'>
                <Button
                  type='button'
                  variant='ghost'
                  size='sm'
                  disabled={isSubmitting}
                  onClick={() => onOpenChange(false)}
                >
                  Batal
                </Button>
                <Button type='submit' size='sm' disabled={isSubmitting}>
                  {isSubmitting && <Loader2 className='mr-1.5 h-3.5 w-3.5 animate-spin' />}
                  Simpan Perpanjangan
                </Button>
              </div>
            </DialogFooter>
          </form>
        </Form>
      </DialogContent>
    </Dialog>
  )
}
