import { Separator } from '@/components/ui/separator'
import { NavbarClock } from './navbar-clock'
import { OpdBadge } from './opd-badge'
import { TahunPenilaianBadge } from './tahun-penilaian-badge'

export function NavbarStatus() {
  return (
    <div className='flex min-w-0 items-center gap-1.5 sm:gap-2 shrink-0'>
      <OpdBadge />
      <TahunPenilaianBadge />
      <Separator orientation='vertical' className='h-5 hidden xl:block' />
      <NavbarClock />
      <Separator orientation='vertical' className='h-5 hidden xl:block' />
    </div>
  )
}

export { NavbarClock, TahunPenilaianBadge }
