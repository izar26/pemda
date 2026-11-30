import type { UseFormReturn } from 'react-hook-form'
import { Check, KeyRound, Sparkles } from 'lucide-react'
import { PasswordInput } from '@/components/password-input'
import { Button } from '@/components/ui/button'
import {
  FormControl,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from '@/components/ui/form'
import { cn } from '@/lib/utils'
import {
  getPasswordCriteria,
  type UserAccountFormValues,
} from './user-account-schema'

interface PasswordStrengthFieldProps {
  form: UseFormReturn<UserAccountFormValues>
  isEdit: boolean
  isSubmitting: boolean
  watchedPassword: string
  copiedPassword: boolean
  onGeneratePassword: () => void
}

export function PasswordStrengthField({
  form,
  isEdit,
  isSubmitting,
  watchedPassword,
  copiedPassword,
  onGeneratePassword,
}: PasswordStrengthFieldProps) {
  const criteria = getPasswordCriteria(watchedPassword)
  const validCount = criteria.filter((c) => c.valid).length
  const isAllValid = validCount === criteria.length

  return (
    <div className='space-y-1.5'>
      <div className='flex items-center justify-between'>
        <FormLabel className='text-xs font-semibold flex items-center gap-1.5'>
          <KeyRound className='h-3.5 w-3.5 text-muted-foreground' />
          {isEdit ? 'Ubah Kata Sandi (Opsional)' : 'Kata Sandi'}{' '}
          {!isEdit && <span className='text-destructive'>*</span>}
        </FormLabel>
        <Button
          type='button'
          variant='ghost'
          size='sm'
          onClick={onGeneratePassword}
          className='text-[11px] h-6 text-primary hover:text-primary gap-1 px-1.5'
        >
          <Sparkles className='h-3 w-3' />
          {copiedPassword ? 'Tersalin!' : 'Acak Kata Sandi'}
        </Button>
      </div>

      <FormField
        control={form.control}
        name='password'
        render={({ field }) => (
          <FormItem>
            <FormControl>
              <PasswordInput
                placeholder={
                  isEdit
                    ? 'Biarkan kosong bila tidak ingin mengganti sandi'
                    : 'Masukkan kata sandi login...'
                }
                disabled={isSubmitting}
                {...field}
              />
            </FormControl>
            <FormMessage className='text-xs' />
          </FormItem>
        )}
      />

      {watchedPassword.length > 0 && (
        <div className='mt-2 p-2.5 rounded-lg border bg-muted/20 text-xs space-y-1.5'>
          <div className='flex items-center justify-between font-medium text-[11px] text-muted-foreground mb-1'>
            <span>Standar Keamanan Kata Sandi:</span>
            <span
              className={cn(
                'font-semibold',
                isAllValid ? 'text-emerald-600' : 'text-amber-600'
              )}
            >
              {validCount} dari {criteria.length} Terpenuhi
            </span>
          </div>
          <div className='grid grid-cols-2 gap-1.5'>
            {criteria.map((c) => (
              <div
                key={c.id}
                className={cn(
                  'flex items-center gap-1.5 text-[11px] transition-colors',
                  c.valid
                    ? 'text-emerald-600 dark:text-emerald-400 font-medium'
                    : 'text-muted-foreground'
                )}
              >
                <div
                  className={cn(
                    'h-3.5 w-3.5 rounded-full flex items-center justify-center shrink-0 text-[9px]',
                    c.valid
                      ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300'
                      : 'bg-muted text-muted-foreground'
                  )}
                >
                  {c.valid ? <Check className='h-2.5 w-2.5' /> : '•'}
                </div>
                <span>{c.label}</span>
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  )
}
