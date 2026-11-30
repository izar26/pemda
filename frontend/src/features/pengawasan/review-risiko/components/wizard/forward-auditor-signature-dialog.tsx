import { useState, type FormEvent } from 'react'
import { Loader2, Send } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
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
import { SignaturePad } from '@/components/ui/signature-pad'
import { Textarea } from '@/components/ui/textarea'
import type { ForwardToAuditorPayload } from '@/services/pengajuan-risiko-service'

interface ForwardAuditorSignatureDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  defaultNama: string
  defaultNip: string
  defaultJabatan: string
  defaultTempat?: string
  defaultTanggal?: string
  requiredStepsCount: number
  isPending: boolean
  onConfirm: (payload: ForwardToAuditorPayload) => void
}

export function ForwardAuditorSignatureDialog({
  open,
  onOpenChange,
  defaultNama,
  defaultNip,
  defaultJabatan,
  defaultTempat = 'Cianjur',
  defaultTanggal = new Date().toISOString().slice(0, 10),
  requiredStepsCount,
  isPending,
  onConfirm,
}: ForwardAuditorSignatureDialogProps) {
  if (!open) return null

  return (
    <ForwardAuditorSignatureForm
      onOpenChange={onOpenChange}
      defaultNama={defaultNama}
      defaultNip={defaultNip}
      defaultJabatan={defaultJabatan}
      defaultTempat={defaultTempat}
      defaultTanggal={defaultTanggal}
      requiredStepsCount={requiredStepsCount}
      isPending={isPending}
      onConfirm={onConfirm}
    />
  )
}

function ForwardAuditorSignatureForm({
  onOpenChange,
  defaultNama,
  defaultNip,
  defaultJabatan,
  defaultTempat,
  defaultTanggal,
  requiredStepsCount,
  isPending,
  onConfirm,
}: Omit<ForwardAuditorSignatureDialogProps, 'open'>) {
  const [ttdData, setTtdData] = useState<string | null>(null)
  const [nama, setNama] = useState(defaultNama)
  const [nip, setNip] = useState(defaultNip)
  const [jabatan, setJabatan] = useState(defaultJabatan)
  const [tempat, setTempat] = useState(defaultTempat || 'Cianjur')
  const [tanggal, setTanggal] = useState(
    defaultTanggal || new Date().toISOString().slice(0, 10)
  )
  const [catatan, setCatatan] = useState('')

  const canSubmit =
    !isPending && Boolean(ttdData) && Boolean(nama.trim()) && Boolean(jabatan.trim())

  function handleSubmit(e: FormEvent) {
    e.preventDefault()
    if (!ttdData) {
      toast.error('Mohon bubuhkan tanda tangan Kepala SKPD terlebih dahulu.')
      return
    }
    if (!nama.trim() || !jabatan.trim()) {
      toast.error('Nama dan Jabatan penandatangan wajib diisi.')
      return
    }

    onConfirm({
      ttd_data: ttdData,
      ttd_nama: nama.trim(),
      ttd_nip: nip.trim() || undefined,
      ttd_jabatan: jabatan.trim(),
      ttd_tempat: tempat.trim() || undefined,
      ttd_tanggal: tanggal || undefined,
      catatan: catatan.trim() || undefined,
    })
  }

  return (
    <Dialog
      open
      onOpenChange={(nextOpen) => {
        if (!isPending) onOpenChange(nextOpen)
      }}
    >
      <DialogContent className='sm:max-w-xl max-h-[92dvh] flex flex-col p-0 gap-0 overflow-hidden'>
        <DialogHeader className='px-5 pt-5 pb-3 border-b bg-muted/10 shrink-0 text-start'>
          <DialogTitle className='text-base font-bold'>
            Pengesahan & Tanda Tangan Kepala SKPD
          </DialogTitle>
          <DialogDescription className='text-xs'>
            Seluruh {requiredStepsCount} formulir telah disetujui. Bubuhkan tanda
            tangan manual Kepala SKPD sebelum berkas dikirim ke Evaluator APIP.
          </DialogDescription>
        </DialogHeader>

        <form onSubmit={handleSubmit} className='flex flex-col min-h-0 flex-1'>
          <div className='flex-1 overflow-y-auto px-5 py-4 space-y-4'>
            <div className='space-y-1.5'>
              <Label className='text-xs font-semibold'>
                Tanda Tangan Kepala SKPD <span className='text-destructive'>*</span>
              </Label>
              <SignaturePad
                value={ttdData}
                onChange={setTtdData}
                disabled={isPending}
              />
            </div>

            <div className='grid gap-3 sm:grid-cols-2'>
              <div className='space-y-1.5'>
                <Label htmlFor='ttd_nama' className='text-xs font-semibold'>
                  Nama Penandatangan <span className='text-destructive'>*</span>
                </Label>
                <Input
                  id='ttd_nama'
                  aria-label='Nama penandatangan'
                  value={nama}
                  disabled={isPending}
                  onChange={(e) => setNama(e.target.value)}
                  placeholder='Nama lengkap beserta gelar'
                  className='text-xs'
                  required
                />
              </div>

              <div className='space-y-1.5'>
                <Label htmlFor='ttd_nip' className='text-xs font-semibold'>
                  NIP
                </Label>
                <Input
                  id='ttd_nip'
                  aria-label='NIP penandatangan'
                  value={nip}
                  disabled={isPending}
                  onChange={(e) => setNip(e.target.value)}
                  placeholder='Contoh: 19780101 200501 1 001'
                  className='text-xs'
                />
              </div>
            </div>

            <div className='grid gap-3 sm:grid-cols-3'>
              <div className='space-y-1.5 sm:col-span-1'>
                <Label htmlFor='ttd_tempat' className='text-xs font-semibold'>
                  Tempat
                </Label>
                <Input
                  id='ttd_tempat'
                  aria-label='Tempat pengesahan'
                  value={tempat}
                  disabled={isPending}
                  onChange={(e) => setTempat(e.target.value)}
                  placeholder='Cianjur'
                  className='text-xs'
                />
              </div>

              <div className='space-y-1.5 sm:col-span-2'>
                <Label htmlFor='ttd_tanggal' className='text-xs font-semibold'>
                  Tanggal Pengesahan
                </Label>
                <Input
                  id='ttd_tanggal'
                  type='date'
                  aria-label='Tanggal pengesahan'
                  value={tanggal}
                  disabled={isPending}
                  onChange={(e) => setTanggal(e.target.value)}
                  className='text-xs'
                />
              </div>
            </div>

            <div className='space-y-1.5'>
              <Label htmlFor='ttd_jabatan' className='text-xs font-semibold'>
                Jabatan <span className='text-destructive'>*</span>
              </Label>
              <Input
                id='ttd_jabatan'
                aria-label='Jabatan penandatangan'
                value={jabatan}
                disabled={isPending}
                onChange={(e) => setJabatan(e.target.value)}
                placeholder='Contoh: Kepala Dinas ...'
                className='text-xs'
                required
              />
            </div>

            <div className='space-y-1.5'>
              <Label htmlFor='ttd_catatan' className='text-xs font-semibold'>
                Catatan Pengiriman (Opsional)
              </Label>
              <Textarea
                id='ttd_catatan'
                aria-label='Catatan pengiriman ke evaluator'
                value={catatan}
                disabled={isPending}
                onChange={(e) => setCatatan(e.target.value)}
                placeholder='Catatan pengantar untuk Evaluator APIP...'
                className='min-h-[68px] text-xs'
              />
            </div>
          </div>

          <DialogFooter className='px-5 py-3 border-t bg-muted/10 shrink-0 gap-2'>
            <Button
              type='button'
              variant='outline'
              disabled={isPending}
              onClick={() => onOpenChange(false)}
            >
              Batal
            </Button>
            <Button type='submit' disabled={!canSubmit} className='gap-1.5'>
              {isPending ? (
                <>
                  <Loader2 className='h-3.5 w-3.5 animate-spin' />
                  Mengirim...
                </>
              ) : (
                <>
                  <Send className='h-3.5 w-3.5' />
                  Sahkan & Kirim ke Evaluator
                </>
              )}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
