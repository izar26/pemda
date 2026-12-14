import { Building2 } from 'lucide-react'
import { useAuthStore } from '@/stores/auth-store'
import { Separator } from '@/components/ui/separator'
import {
  Tooltip,
  TooltipContent,
  TooltipTrigger,
} from '@/components/ui/tooltip'

export function OpdBadge() {
  const opd = useAuthStore((state) => state.auth.user?.opd ?? null)

  if (!opd) return null

  const kode = opd.kode?.trim() ?? ''
  const label = (kode || opd.nama).toUpperCase()
  const fullLabel = kode ? `${kode} - ${opd.nama}` : opd.nama

  return (
    <div className='flex items-center gap-2 sm:gap-2.5'>
      <Tooltip>
        <TooltipTrigger asChild>
          <span
            tabIndex={0}
            aria-label={fullLabel}
            className='inline-flex h-8 max-w-24 2xl:max-w-32 items-center gap-1.5 rounded-md border border-border/40 bg-muted/20 px-2.5 text-xs font-semibold text-muted-foreground select-none cursor-default whitespace-nowrap focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-ring'
          >
            <Building2 className='h-3.5 w-3.5 shrink-0 text-primary' />
            <span className='truncate'>{label}</span>
          </span>
        </TooltipTrigger>
        <TooltipContent side='bottom'>{fullLabel}</TooltipContent>
      </Tooltip>
      <Separator orientation='vertical' className='h-5 hidden md:block' />
    </div>
  )
}
