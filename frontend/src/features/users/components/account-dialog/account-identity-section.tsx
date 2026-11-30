import type { UseFormReturn } from 'react-hook-form'
import { Award, Building2, Crown, Shield, Users } from 'lucide-react'
import { SearchableSelect, type SearchableSelectOption } from '@/components/searchable-select'
import { Badge } from '@/components/ui/badge'
import {
  FormControl,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from '@/components/ui/form'
import { Input } from '@/components/ui/input'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { cn } from '@/lib/utils'
import type { Role } from '@/types/rbac'
import type { User } from '../../data/schema'
import { PegawaiSummaryCard } from './pegawai-summary-card'
import type { UserAccountFormValues } from './user-account-schema'

interface AccountIdentitySectionProps {
  form: UseFormReturn<UserAccountFormValues>
  isEdit: boolean
  isSubmitting: boolean
  watchedAccountType: 'pegawai' | 'direct'
  watchedOpdId?: string
  isLoadingOpds: boolean
  isLoadingPegawai: boolean
  isLoadingRoles: boolean
  opdOptions: SearchableSelectOption[]
  pegawaiOptions: SearchableSelectOption[]
  availablePegawaiCount: number
  selectedPegawai: User | null
  roles: Role[]
}

export function AccountIdentitySection({
  form,
  isEdit,
  isSubmitting,
  watchedAccountType,
  watchedOpdId,
  isLoadingOpds,
  isLoadingPegawai,
  isLoadingRoles,
  opdOptions,
  pegawaiOptions,
  availablePegawaiCount,
  selectedPegawai,
  roles,
}: AccountIdentitySectionProps) {
  return (
    <>
      {!isEdit && (
        <div className='p-1 bg-muted/60 rounded-lg grid grid-cols-2 gap-1 border text-xs'>
          <button
            type='button'
            onClick={() => {
              form.setValue('account_type', 'pegawai')
              if (form.getValues('role') === 'Executive') {
                form.setValue('role', '')
              }
              form.setValue('jabatan', '')
              form.clearErrors()
            }}
            className={cn(
              'flex items-center justify-center gap-2 py-1.5 px-3 rounded-md font-medium transition-all text-xs cursor-pointer',
              watchedAccountType === 'pegawai'
                ? 'bg-background text-foreground shadow-2xs font-semibold'
                : 'text-muted-foreground hover:text-foreground'
            )}
          >
            <Users className='h-3.5 w-3.5' />
            <span>Pegawai OPD</span>
          </button>
          <button
            type='button'
            onClick={() => {
              form.setValue('account_type', 'direct')
              form.setValue('role', 'Executive', { shouldValidate: true })
              if (
                !['Bupati', 'Sekda'].includes(form.getValues('jabatan') || '')
              ) {
                form.setValue('jabatan', 'Bupati', { shouldValidate: true })
              }
              form.setValue('nip', '')
              form.clearErrors()
            }}
            className={cn(
              'flex items-center justify-center gap-2 py-1.5 px-3 rounded-md font-medium transition-all text-xs cursor-pointer',
              watchedAccountType === 'direct'
                ? 'bg-background text-foreground shadow-2xs font-semibold'
                : 'text-muted-foreground hover:text-foreground'
            )}
          >
            <Crown className='h-3.5 w-3.5 text-primary' />
            <span>Pimpinan Daerah</span>
          </button>
        </div>
      )}

      {!isEdit && watchedAccountType === 'pegawai' && (
        <>
          <FormField
            control={form.control}
            name='opd_id'
            render={({ field }) => (
              <FormItem>
                <FormLabel className='text-xs font-semibold flex items-center gap-1.5'>
                  <Building2 className='h-3.5 w-3.5 text-muted-foreground' />
                  Perangkat Daerah (OPD){' '}
                  <span className='text-destructive'>*</span>
                </FormLabel>
                <FormControl>
                  <SearchableSelect
                    disabled={isSubmitting || isLoadingOpds}
                    value={field.value}
                    onValueChange={(val) => {
                      field.onChange(val)
                      form.setValue('pegawai_id', '', {
                        shouldValidate: false,
                      })
                    }}
                    options={opdOptions}
                    placeholder={
                      isLoadingOpds
                        ? 'Memuat daftar OPD...'
                        : 'Pilih perangkat daerah...'
                    }
                    searchPlaceholder='Cari nama atau kode OPD...'
                    emptyMessage='Tidak ada perangkat daerah yang cocok.'
                  />
                </FormControl>
                <FormMessage className='text-xs' />
              </FormItem>
            )}
          />

          <FormField
            control={form.control}
            name='pegawai_id'
            render={({ field }) => (
              <FormItem>
                <FormLabel className='text-xs font-semibold flex items-center gap-1.5'>
                  <Users className='h-3.5 w-3.5 text-muted-foreground' />
                  Pilih Pegawai <span className='text-destructive'>*</span>
                </FormLabel>
                <FormControl>
                  <SearchableSelect
                    disabled={isSubmitting || !watchedOpdId || isLoadingPegawai}
                    value={field.value}
                    onValueChange={field.onChange}
                    options={pegawaiOptions}
                    placeholder={
                      !watchedOpdId
                        ? 'Pilih OPD terlebih dahulu...'
                        : isLoadingPegawai
                          ? 'Memuat daftar pegawai...'
                          : availablePegawaiCount === 0
                            ? 'Semua pegawai di OPD ini sudah memiliki akun'
                            : 'Pilih pegawai...'
                    }
                    searchPlaceholder='Cari nama atau NIP pegawai...'
                    emptyMessage='Tidak ada pegawai tanpa akun pada OPD ini.'
                  />
                </FormControl>
                <FormMessage className='text-xs' />
              </FormItem>
            )}
          />
        </>
      )}

      {watchedAccountType === 'direct' && (
        <div className='space-y-3.5'>
          <FormField
            control={form.control}
            name='name'
            render={({ field }) => (
              <FormItem>
                <FormLabel className='text-xs font-semibold'>
                  Nama Lengkap <span className='text-destructive'>*</span>
                </FormLabel>
                <FormControl>
                  <Input
                    placeholder='Nama lengkap pimpinan...'
                    disabled={isSubmitting}
                    {...field}
                  />
                </FormControl>
                <FormMessage className='text-xs' />
              </FormItem>
            )}
          />

          <div className='grid grid-cols-1 sm:grid-cols-2 gap-3'>
            <FormField
              control={form.control}
              name='email'
              render={({ field }) => (
                <FormItem>
                  <FormLabel className='text-xs font-semibold'>
                    Email <span className='text-destructive'>*</span>
                  </FormLabel>
                  <FormControl>
                    <Input
                      type='email'
                      placeholder='email@pemda.go.id'
                      disabled={isSubmitting}
                      {...field}
                    />
                  </FormControl>
                  <FormMessage className='text-xs' />
                </FormItem>
              )}
            />

            <FormField
              control={form.control}
              name='jabatan'
              render={({ field }) => (
                <FormItem>
                  <FormLabel className='text-xs font-semibold'>
                    Jabatan <span className='text-destructive'>*</span>
                  </FormLabel>
                  <Select
                    disabled={isSubmitting}
                    onValueChange={field.onChange}
                    value={field.value}
                  >
                    <FormControl>
                      <SelectTrigger className='w-full'>
                        <SelectValue placeholder='Pilih Jabatan (Bupati / Sekda)...' />
                      </SelectTrigger>
                    </FormControl>
                    <SelectContent>
                      <SelectItem value='Bupati'>
                        <div className='flex items-center gap-2'>
                          <Crown className='h-3.5 w-3.5 text-amber-500' />
                          <span>Bupati</span>
                        </div>
                      </SelectItem>
                      <SelectItem value='Sekda'>
                        <div className='flex items-center gap-2'>
                          <Award className='h-3.5 w-3.5 text-blue-500' />
                          <span>Sekda</span>
                        </div>
                      </SelectItem>
                    </SelectContent>
                  </Select>
                  <FormMessage className='text-xs' />
                </FormItem>
              )}
            />
          </div>

          <FormField
            control={form.control}
            name='phone'
            render={({ field }) => (
              <FormItem>
                <FormLabel className='text-xs font-semibold'>
                  No. Telepon{' '}
                  <span className='text-muted-foreground font-normal'>
                    (Opsional)
                  </span>
                </FormLabel>
                <FormControl>
                  <Input
                    placeholder='08xxxxxxxxxx'
                    disabled={isSubmitting}
                    {...field}
                  />
                </FormControl>
                <FormMessage className='text-xs' />
              </FormItem>
            )}
          />
        </div>
      )}

      {selectedPegawai && <PegawaiSummaryCard pegawai={selectedPegawai} />}

      <FormField
        control={form.control}
        name='role'
        render={({ field }) => (
          <FormItem>
            <FormLabel className='text-xs font-semibold flex items-center justify-between'>
              <div className='flex items-center gap-1.5'>
                <Shield className='h-3.5 w-3.5 text-muted-foreground' />
                <span>Peran (Role)</span>{' '}
                <span className='text-destructive'>*</span>
              </div>
              {watchedAccountType === 'direct' && (
                <Badge
                  variant='outline'
                  className='text-[10px] font-mono py-0 px-1.5 border-primary/30 bg-primary/10 text-primary'
                >
                  Terkunci: Executive
                </Badge>
              )}
            </FormLabel>
            <Select
              disabled={
                isSubmitting ||
                isLoadingRoles ||
                watchedAccountType === 'direct'
              }
              onValueChange={field.onChange}
              value={watchedAccountType === 'direct' ? 'Executive' : field.value}
            >
              <FormControl>
                <SelectTrigger className='w-full'>
                  <SelectValue placeholder='Pilih peran hak akses...' />
                </SelectTrigger>
              </FormControl>
              <SelectContent>
                {(Array.isArray(roles) ? roles : []).map((r) => (
                  <SelectItem key={r.id} value={r.name}>
                    <div className='flex items-center gap-2'>
                      <span>{r.name}</span>
                      {r.is_system && (
                        <span className='text-[10px] text-blue-600 bg-blue-50 dark:bg-blue-950 px-1 py-0.2 rounded'>
                          Sistem
                        </span>
                      )}
                    </div>
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            {watchedAccountType === 'direct' && !isEdit && (
              <p className='text-[11px] text-muted-foreground'>
                Peran otomatis dikunci ke <strong>Executive</strong> untuk akun
                pimpinan daerah.
              </p>
            )}
            <FormMessage className='text-xs' />
          </FormItem>
        )}
      />
    </>
  )
}
