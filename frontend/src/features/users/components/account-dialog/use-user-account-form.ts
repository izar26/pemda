import { useEffect, useMemo, useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { opdService } from '@/services/opd-service'
import { rbacService } from '@/services/rbac-service'
import { userService } from '@/services/user-service'
import type { User } from '../../data/schema'
import {
  createSecureRandomPassword,
  isRegionalLeaderUser,
  userAccountFormSchema,
  type UserAccountFormValues,
} from './user-account-schema'

interface UseUserAccountFormOptions {
  currentRow?: User | null
  open: boolean
  onOpenChange: (open: boolean) => void
}

export function useUserAccountForm({
  currentRow,
  open,
  onOpenChange,
}: UseUserAccountFormOptions) {
  const isEdit = Boolean(currentRow)
  const queryClient = useQueryClient()
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [copiedPassword, setCopiedPassword] = useState(false)

  const { data: opds = [], isLoading: isLoadingOpds } = useQuery({
    queryKey: ['opds', 'list'],
    queryFn: () => opdService.getOpds(),
    enabled: open && !isEdit,
    staleTime: 5 * 60 * 1000,
  })

  const { data: roles = [], isLoading: isLoadingRoles } = useQuery({
    queryKey: ['roles'],
    queryFn: rbacService.getRoles,
    enabled: open,
    staleTime: 5 * 60 * 1000,
  })

  const form = useForm<UserAccountFormValues>({
    resolver: zodResolver(userAccountFormSchema),
    defaultValues: {
      account_type: 'pegawai',
      opd_id: '',
      pegawai_id: '',
      name: '',
      email: '',
      nip: '',
      phone: '',
      jabatan: '',
      role: '',
      password: '',
      status: 'active',
      isEdit: false,
    },
    mode: 'onChange',
  })

  const watchedAccountType = useWatch({
    control: form.control,
    name: 'account_type',
  })
  const watchedOpdId = useWatch({
    control: form.control,
    name: 'opd_id',
  })
  const watchedPegawaiId = useWatch({
    control: form.control,
    name: 'pegawai_id',
  })
  const watchedPassword =
    useWatch({
      control: form.control,
      name: 'password',
    }) || ''

  const { data: pegawaiResponse, isLoading: isLoadingPegawai } = useQuery({
    queryKey: ['pegawai', 'available-for-account', watchedOpdId],
    queryFn: () =>
      userService.getPegawai({
        opd_id: watchedOpdId,
        has_account: false,
        per_page: 200,
      }),
    enabled:
      open &&
      !isEdit &&
      watchedAccountType === 'pegawai' &&
      Boolean(watchedOpdId),
    staleTime: 0,
  })

  const availablePegawaiList = useMemo(
    () => pegawaiResponse?.data || [],
    [pegawaiResponse]
  )

  const opdOptions = useMemo(() => {
    return (Array.isArray(opds) ? opds : []).map((opd) => ({
      value: String(opd.id),
      label: opd.nama,
      group: opd.kategori || 'Perangkat Daerah',
      badge: opd.kategori,
      keywords: [opd.kode, opd.kategori],
    }))
  }, [opds])

  const pegawaiOptions = useMemo(() => {
    return availablePegawaiList.map((p) => ({
      value: String(p.id),
      label: `${p.name}${p.nip ? ` — NIP. ${p.nip}` : ''}`,
      group: p.jabatan === 'Kepala OPD' ? 'Kepala OPD' : 'Pegawai',
      badge: p.jabatan || 'Pegawai',
      keywords: [p.nip || '', p.email || '', p.jabatan || ''],
    }))
  }, [availablePegawaiList])

  const selectedPegawai = useMemo(() => {
    if (watchedAccountType === 'direct') return null
    if (isEdit && currentRow) return currentRow
    return (
      availablePegawaiList.find(
        (p) => String(p.id) === String(watchedPegawaiId)
      ) || null
    )
  }, [
    isEdit,
    currentRow,
    watchedAccountType,
    availablePegawaiList,
    watchedPegawaiId,
  ])

  useEffect(() => {
    if (!open) return
    if (currentRow) {
      const isLeader = isRegionalLeaderUser(currentRow)
      const normalizedStatus =
        currentRow.status === 'inactive' ? 'inactive' : 'active'
      form.reset({
        account_type: isLeader ? 'direct' : 'pegawai',
        opd_id: currentRow.opd_id ? String(currentRow.opd_id) : '',
        pegawai_id: String(currentRow.id),
        name: currentRow.name || '',
        email: currentRow.email || '',
        nip: currentRow.nip || '',
        phone: currentRow.phone || '',
        jabatan: currentRow.jabatan || '',
        role: currentRow.role || '',
        password: '',
        status: normalizedStatus,
        isEdit: true,
      })
    } else {
      form.reset({
        account_type: 'pegawai',
        opd_id: '',
        pegawai_id: '',
        name: '',
        email: '',
        nip: '',
        phone: '',
        jabatan: '',
        role: '',
        password: '',
        status: 'active',
        isEdit: false,
      })
    }
  }, [open, currentRow, form])

  useEffect(() => {
    if (open && watchedAccountType === 'direct') {
      if (form.getValues('role') !== 'Executive') {
        form.setValue('role', 'Executive', { shouldValidate: true })
      }
      const curJabatan = form.getValues('jabatan')
      if (
        !curJabatan ||
        !['Bupati', 'Sekda', 'Wakil Bupati', 'Sekretaris Daerah'].includes(
          curJabatan
        )
      ) {
        form.setValue('jabatan', 'Bupati', { shouldValidate: true })
      }
      if (form.getValues('nip')) {
        form.setValue('nip', '')
      }
    }
  }, [open, watchedAccountType, form])

  function generateSecurePassword() {
    const pwd = createSecureRandomPassword()
    form.setValue('password', pwd, { shouldValidate: true })
    navigator.clipboard.writeText(pwd)
    setCopiedPassword(true)
    toast.info('Kata sandi acak disalin ke clipboard.')
    setTimeout(() => setCopiedPassword(false), 3000)
  }

  async function onSubmit(data: UserAccountFormValues) {
    setIsSubmitting(true)
    try {
      if (isEdit && currentRow) {
        if (data.account_type === 'direct') {
          await userService.updateUserAccount(currentRow.id, {
            name: data.name,
            email: data.email,
            jabatan: data.jabatan,
            phone: data.phone || undefined,
            role: data.role || 'Executive',
            status: data.status,
            password: data.password ? data.password : undefined,
          })
          toast.success(
            `Akun pemimpin daerah "${data.name || currentRow.name}" berhasil diperbarui.`
          )
        } else {
          await userService.updateUserAccount(currentRow.id, {
            role: data.role,
            status: data.status,
            password: data.password ? data.password : undefined,
          })
          toast.success(`Akun user "${currentRow.name}" berhasil diperbarui.`)
        }
      } else if (data.account_type === 'direct') {
        const createdUser = await userService.createUserAccount({
          account_type: 'direct',
          name: data.name,
          email: data.email,
          phone: data.phone || undefined,
          jabatan: data.jabatan,
          role: 'Executive',
          password: data.password!,
          status: data.status,
        })
        toast.success(`Akun "${createdUser.name}" berhasil dibuat.`)
      } else {
        await userService.createUserAccount({
          account_type: 'pegawai',
          pegawai_id: data.pegawai_id!,
          role: data.role,
          password: data.password!,
          status: data.status,
        })
        toast.success(
          `Akun login untuk "${selectedPegawai?.name || 'Pegawai'}" berhasil dibuat.`
        )
      }

      queryClient.invalidateQueries({ queryKey: ['user-accounts'] })
      queryClient.invalidateQueries({ queryKey: ['pegawai'] })
      queryClient.invalidateQueries({ queryKey: ['users'] })
      queryClient.invalidateQueries({ queryKey: ['dashboard'] })
      onOpenChange(false)
    } catch (error) {
      if (isAxiosError(error) && error.response?.data) {
        const errorData = error.response.data as {
          message?: string
          errors?: Record<string, string[]>
        }
        const firstFieldError = errorData.errors
          ? Object.values(errorData.errors)[0]?.[0]
          : undefined
        toast.error(
          firstFieldError ||
            errorData.message ||
            'Terjadi kesalahan saat menyimpan akun user.'
        )
      } else {
        toast.error('Terjadi kesalahan saat menyimpan akun user.')
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  return {
    form,
    isEdit,
    isSubmitting,
    copiedPassword,
    watchedAccountType,
    watchedOpdId,
    watchedPassword,
    isLoadingOpds,
    isLoadingRoles,
    isLoadingPegawai,
    roles,
    opdOptions,
    pegawaiOptions,
    availablePegawaiList,
    selectedPegawai,
    generateSecurePassword,
    onSubmit,
  }
}
