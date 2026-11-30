import { Send } from 'lucide-react'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'

interface ReviewResubmitDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  formCode: string
  notes: string
  onNotesChange: (value: string) => void
  onSubmit: () => void
  isPending: boolean
}

export function ReviewResubmitDialog({
  open,
  onOpenChange,
  formCode,
  notes,
  onNotesChange,
  onSubmit,
  isPending,
}: ReviewResubmitDialogProps) {
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className='flex max-h-[90dvh] flex-col gap-0 overflow-hidden p-0 shadow-2xl sm:max-w-md'>
        <DialogHeader className='shrink-0 border-b px-4 py-4 sm:px-6'>
          <DialogTitle className='flex items-center gap-2 text-sm font-bold'>
            <Send className='h-4 w-4 text-primary' />
            Kirim Klarifikasi Form {formCode.toUpperCase()} ke Pengawas
          </DialogTitle>
          <DialogDescription className='text-xs'>
            Kirimkan kembali formulir ini disertai catatan klarifikasi langsung
            kepada Pengawas APIP tanpa perlu mengembalikan ke OPD.
          </DialogDescription>
        </DialogHeader>
        <div className='min-h-0 flex-1 space-y-2 overflow-y-auto px-4 py-4 text-xs sm:px-6'>
          <Label className='text-xs font-semibold'>
            Catatan Penjelasan Klarifikasi:
          </Label>
          <Textarea
            rows={3}
            value={notes}
            onChange={(e) => onNotesChange(e.target.value)}
            placeholder='Jelaskan hasil konfirmasi atau rujukan data...'
            className='text-xs'
          />
        </div>
        <DialogFooter className='flex shrink-0 items-center justify-end gap-2 border-t bg-muted/10 px-4 py-3 sm:px-6'>
          <Button
            variant='outline'
            size='sm'
            onClick={() => onOpenChange(false)}
            disabled={isPending}
          >
            Batal
          </Button>
          <Button size='sm' disabled={isPending} onClick={onSubmit}>
            {isPending ? 'Mengirim...' : 'Kirim Klarifikasi ke Pengawas'}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
