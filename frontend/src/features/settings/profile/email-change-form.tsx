import { useState, type FormEvent } from 'react'
import { isAxiosError } from 'axios'
import { authService } from '@/services/auth-service'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'

type Props = {
  onVerified: (
    user: Awaited<ReturnType<typeof authService.confirmEmailChange>>
  ) => void
}

export function EmailChangeForm({ onVerified }: Props) {
  const [open, setOpen] = useState(false)
  const [pending, setPending] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  function close() {
    setOpen(false)
    setPending('')
    setError('')
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (busy) return
    const data = new FormData(event.currentTarget)
    setBusy(true)
    setError('')
    try {
      if (pending) {
        const user = await authService.confirmEmailChange(
          pending,
          String(data.get('code'))
        )
        onVerified(user)
        close()
        toast.success('Email login berhasil diubah.')
      } else {
        const email = String(data.get('email')).trim().toLowerCase()
        await authService.requestEmailChange(
          email,
          String(data.get('current_password'))
        )
        setPending(email)
      }
    } catch (e) {
      const response = isAxiosError(e) ? e.response : undefined
      setError(
        response?.status === 429
          ? 'Terlalu banyak percobaan. Coba lagi dalam 10 menit.'
          : response?.status === 422
            ? response.data.message
            : 'Gagal mengubah email. Silakan coba lagi.'
      )
    } finally {
      setBusy(false)
    }
  }

  if (!open)
    return (
      <Button type='button' variant='outline' onClick={() => setOpen(true)}>
        Ubah email login
      </Button>
    )

  return (
    <form onSubmit={submit} className='space-y-3 rounded-xl border p-4'>
      <h3 className='font-semibold'>Ubah email login</h3>
      {pending ? (
        <div key='verify' className='space-y-2'>
          <p className='text-sm break-all'>
            Kode dikirim ke {pending} dan berlaku 10 menit.
          </p>
          <label htmlFor='change-code'>Kode verifikasi</label>
          <Input
            id='change-code'
            name='code'
            inputMode='numeric'
            autoComplete='one-time-code'
            pattern='[0-9]{8}'
            maxLength={8}
            required
          />
        </div>
      ) : (
        <div key='request' className='space-y-2'>
          <p className='text-sm'>
            Email lama tetap aktif sampai email baru terverifikasi.
          </p>
          <label htmlFor='change-address'>Email baru</label>
          <Input
            id='change-address'
            name='email'
            type='email'
            maxLength={100}
            required
          />
          <label htmlFor='change-password'>Kata sandi saat ini</label>
          <Input
            id='change-password'
            name='current_password'
            type='password'
            autoComplete='current-password'
            required
          />
        </div>
      )}
      {error && (
        <p className='text-sm text-destructive' role='alert'>
          {error}
        </p>
      )}
      <div className='flex flex-wrap gap-2'>
        <Button disabled={busy}>
          {busy
            ? 'Memproses…'
            : pending
              ? 'Verifikasi dan simpan'
              : 'Kirim kode'}
        </Button>
        {pending && (
          <Button
            type='button'
            variant='outline'
            disabled={busy}
            onClick={() => {
              setPending('')
              setError('')
            }}
          >
            Minta kode baru
          </Button>
        )}
        <Button type='button' variant='ghost' disabled={busy} onClick={close}>
          Batal
        </Button>
      </div>
    </form>
  )
}
