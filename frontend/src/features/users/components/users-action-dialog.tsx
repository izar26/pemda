'use client'

import { Crown, Loader2, UserCheck, UserPlus } from 'lucide-react'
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
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group'
import type { User } from '../data/schema'
import { AccountIdentitySection } from './account-dialog/account-identity-section'
import { PasswordStrengthField } from './account-dialog/password-strength-field'
import { useUserAccountForm } from './account-dialog/use-user-account-form'

interface UsersActionDialogProps {
  currentRow?: User | null
  open: boolean
  onOpenChange: (open: boolean) => void
}

export function UsersActionDialog({
  currentRow,
  open,
  onOpenChange,
}: UsersActionDialogProps) {
  const {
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
  } = useUserAccountForm({ currentRow, open, onOpenChange })

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className='sm:max-w-lg max-h-[88vh] flex flex-col p-0 gap-0 overflow-hidden shadow-2xl'>
        <DialogHeader className='px-6 pt-5 pb-4 border-b bg-muted/10 shrink-0 text-start'>
          <div className='flex items-center gap-3'>
            <div className='flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary'>
              {watchedAccountType === 'direct' ? (
                <Crown className='h-5 w-5 text-amber-500' />
              ) : isEdit ? (
                <UserCheck className='h-5 w-5' />
              ) : (
                <UserPlus className='h-5 w-5' />
              )}
            </div>
            <div>
              <DialogTitle className='text-lg font-bold text-foreground'>
                {isEdit
                  ? watchedAccountType === 'direct'
                    ? `Edit Akun Pemimpin Daerah: ${currentRow?.name}`
                    : `Edit Akun User: ${currentRow?.name}`
                  : watchedAccountType === 'direct'
                    ? 'Tambah Akun Pemimpin Daerah'
                    : 'Tambah Akun Pegawai'}
              </DialogTitle>
              <DialogDescription className='text-xs text-muted-foreground mt-0.5'>
                {watchedAccountType === 'direct'
                  ? isEdit
                    ? 'Perbarui data pimpinan daerah (Bupati / Sekda), kata sandi, atau status akun.'
                    : 'Form akun untuk Bupati, Wakil Bupati, Sekda tingkat Pemerintah Daerah.'
                  : isEdit
                    ? 'Perbarui peran akses (RBAC), kata sandi, atau status aktif akun.'
                    : 'Pilih OPD dan pegawai untuk memberikan akses akun login.'}
              </DialogDescription>
            </div>
          </div>
        </DialogHeader>

        <div className='flex-1 overflow-y-auto px-6 py-4 min-h-0'>
          <Form {...form}>
            <form
              id='users-dialog-form'
              onSubmit={form.handleSubmit(onSubmit)}
              className='space-y-4'
            >
              <AccountIdentitySection
                form={form}
                isEdit={isEdit}
                isSubmitting={isSubmitting}
                watchedAccountType={watchedAccountType}
                watchedOpdId={watchedOpdId}
                isLoadingOpds={isLoadingOpds}
                isLoadingPegawai={isLoadingPegawai}
                isLoadingRoles={isLoadingRoles}
                opdOptions={opdOptions}
                pegawaiOptions={pegawaiOptions}
                availablePegawaiCount={availablePegawaiList.length}
                selectedPegawai={selectedPegawai}
                roles={roles}
              />

              <PasswordStrengthField
                form={form}
                isEdit={isEdit}
                isSubmitting={isSubmitting}
                watchedPassword={watchedPassword}
                copiedPassword={copiedPassword}
                onGeneratePassword={generateSecurePassword}
              />

              <FormField
                control={form.control}
                name='status'
                render={({ field }) => (
                  <FormItem className='space-y-2 pt-1'>
                    <FormLabel className='text-xs font-semibold'>
                      Status Akun <span className='text-destructive'>*</span>
                    </FormLabel>
                    <FormControl>
                      <RadioGroup
                        onValueChange={field.onChange}
                        value={field.value}
                        className='grid grid-cols-2 gap-3'
                      >
                        <FormItem className='flex items-center space-x-2.5 space-y-0 rounded-lg border p-3 text-xs font-medium cursor-pointer transition-colors [&:has([data-state=checked])]:border-emerald-500 [&:has([data-state=checked])]:bg-emerald-500/5'>
                          <FormControl>
                            <RadioGroupItem value='active' />
                          </FormControl>
                          <FormLabel className='font-semibold cursor-pointer text-xs text-emerald-700 dark:text-emerald-400'>
                            Aktif (Dapat Login)
                          </FormLabel>
                        </FormItem>

                        <FormItem className='flex items-center space-x-2.5 space-y-0 rounded-lg border p-3 text-xs font-medium cursor-pointer transition-colors [&:has([data-state=checked])]:border-primary [&:has([data-state=checked])]:bg-primary/5'>
                          <FormControl>
                            <RadioGroupItem value='inactive' />
                          </FormControl>
                          <FormLabel className='font-semibold cursor-pointer text-xs text-muted-foreground'>
                            Nonaktif (Akses Diblokir)
                          </FormLabel>
                        </FormItem>
                      </RadioGroup>
                    </FormControl>
                    <FormMessage className='text-xs' />
                  </FormItem>
                )}
              />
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
            size='sm'
            form='users-dialog-form'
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
              'Buat Akun User'
            )}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
