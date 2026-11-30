import { z } from 'zod'
import type { User } from '../../data/schema'

const REGIONAL_LEADER_TITLES = [
  'Bupati',
  'Wakil Bupati',
  'Sekda',
  'Sekretaris Daerah',
  'Pimpinan Daerah',
]

export const userAccountFormSchema = z
  .object({
    account_type: z.enum(['pegawai', 'direct']),
    opd_id: z.string().optional(),
    pegawai_id: z.string().optional(),
    name: z.string().optional(),
    email: z.string().optional(),
    nip: z.string().optional(),
    phone: z.string().optional(),
    jabatan: z.string().optional(),
    role: z.string().min(1, 'Peran (Role) wajib dipilih.'),
    password: z.string().optional(),
    status: z.enum(['active', 'inactive'], {
      message: 'Status akun wajib dipilih (Aktif atau Nonaktif).',
    }),
    isEdit: z.boolean(),
  })
  .refine(
    (data) => {
      if (data.isEdit || data.account_type !== 'pegawai') return true
      return Boolean(data.opd_id && data.opd_id.trim().length > 0)
    },
    {
      message: 'Instansi / Perangkat Daerah (OPD) wajib dipilih terlebih dahulu.',
      path: ['opd_id'],
    }
  )
  .refine(
    (data) => {
      if (data.isEdit || data.account_type !== 'pegawai') return true
      return Boolean(data.pegawai_id && data.pegawai_id.trim().length > 0)
    },
    {
      message: 'Pegawai wajib dipilih.',
      path: ['pegawai_id'],
    }
  )
  .refine(
    (data) => {
      if (data.account_type !== 'direct') return true
      return Boolean(data.name && data.name.trim().length >= 3)
    },
    {
      message: 'Nama lengkap wajib diisi minimal 3 karakter.',
      path: ['name'],
    }
  )
  .refine(
    (data) => {
      if (data.account_type !== 'direct') return true
      if (!data.email || data.email.trim().length === 0) return false
      return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(data.email)
    },
    {
      message: 'Email yang valid wajib diisi.',
      path: ['email'],
    }
  )
  .refine(
    (data) => {
      if (data.account_type !== 'direct') return true
      return Boolean(
        data.jabatan &&
          ['Bupati', 'Sekda', 'Wakil Bupati', 'Sekretaris Daerah'].includes(
            data.jabatan
          )
      )
    },
    {
      message: 'Jabatan pimpinan daerah wajib dipilih (Bupati atau Sekda).',
      path: ['jabatan'],
    }
  )
  .refine(
    (data) => {
      if (data.isEdit) return true
      return Boolean(data.password && data.password.trim().length > 0)
    },
    {
      message: 'Kata sandi akun wajib diisi.',
      path: ['password'],
    }
  )
  .refine(
    (data) => {
      if (data.isEdit && (!data.password || data.password.length === 0)) return true
      return Boolean(data.password && data.password.length >= 8)
    },
    {
      message: 'Kata sandi minimal 8 karakter.',
      path: ['password'],
    }
  )
  .refine(
    (data) => {
      if (!data.password || data.password.length === 0) return true
      return (
        /[a-z]/.test(data.password) &&
        /[A-Z]/.test(data.password) &&
        /\d/.test(data.password) &&
        /[^a-zA-Z0-9]/.test(data.password)
      )
    },
    {
      message: 'Kata sandi harus mengandung huruf besar, huruf kecil, angka, dan simbol.',
      path: ['password'],
    }
  )

export type UserAccountFormValues = z.infer<typeof userAccountFormSchema>

export function isRegionalLeaderUser(user: User): boolean {
  return (
    Boolean(user.is_pimpinan_daerah) ||
    (!user.opd_id &&
      (user.role === 'Executive' ||
        REGIONAL_LEADER_TITLES.includes(user.jabatan || '')))
  )
}

export function getPasswordCriteria(password: string) {
  return [
    { id: 'min_length', label: 'Min. 8 Karakter', valid: password.length >= 8 },
    { id: 'uppercase', label: 'Huruf Besar (A-Z)', valid: /[A-Z]/.test(password) },
    { id: 'lowercase', label: 'Huruf Kecil (a-z)', valid: /[a-z]/.test(password) },
    { id: 'number', label: 'Angka (0-9)', valid: /[0-9]/.test(password) },
    {
      id: 'symbol',
      label: 'Simbol Unik (!@#$%)',
      valid: /[^a-zA-Z0-9]/.test(password),
    },
  ]
}

export function createSecureRandomPassword(): string {
  const uppercase = 'ABCDEFGHJKLMNPQRSTUVWXYZ'
  const lowercase = 'abcdefghijkmnopqrstuvwxyz'
  const numbers = '23456789'
  const symbols = '!@#$%^&*()_+-='
  const all = uppercase + lowercase + numbers + symbols

  let pwd = ''
  pwd += uppercase[Math.floor(Math.random() * uppercase.length)]
  pwd += lowercase[Math.floor(Math.random() * lowercase.length)]
  pwd += numbers[Math.floor(Math.random() * numbers.length)]
  pwd += symbols[Math.floor(Math.random() * symbols.length)]

  for (let i = 4; i < 14; i++) {
    pwd += all[Math.floor(Math.random() * all.length)]
  }

  return pwd
    .split('')
    .sort(() => 0.5 - Math.random())
    .join('')
}
