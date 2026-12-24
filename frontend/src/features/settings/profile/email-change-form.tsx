import { useState, type FormEvent } from 'react'
import { isAxiosError } from 'axios'
import { authService } from '@/services/auth-service'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'

type Props = {
  onVerified: (
    user: Awaited<ReturnType<typeof authService.changeEmail>>
  ) => void
}

export function EmailChangeForm({ onVerified }: Props) {
  const [open, setOpen] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  function close() {
    setOpen(false)
    setError('')
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (busy) return
    const data = new FormData(event.currentTarget)
    const email = String(data.get('email')).trim().toLowerCase()
    const currentPassword = String(data.get('current_password'))
    setBusy(true)
    setError('')
    try {
      const user = await authService.changeEmail(email, currentPassword)
      onVerified(user)
      close()
      toast.success('Email login berhasil diubah.')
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
      <div className='space-y-2'>
        <p className='text-sm text-muted-foreground'>
          Masukkan alamat email baru dan konfirmasi dengan kata sandi saat ini.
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
      {error && (
        <p className='text-sm text-destructive' role='alert'>
          {error}
        </p>
      )}
      <div className='flex flex-wrap gap-2'>
        <Button disabled={busy}>
          {busy ? 'Menyimpan…' : 'Simpan email baru'}
        </Button>
        <Button type='button' variant='ghost' disabled={busy} onClick={close}>
          Batal
        </Button>
      </div>
    </form>
  )
}
