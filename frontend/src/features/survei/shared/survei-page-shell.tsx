import type { ReactNode } from 'react'
import { AlertTriangle, Loader2 } from 'lucide-react'
import { ConfigDrawer } from '@/components/config-drawer'
import { Header } from '@/components/layout/header'
import { Main } from '@/components/layout/main'
import { NavbarStatus } from '@/components/layout/navbar-status'
import { PageHeader } from '@/components/layout/page-header'
import { PeriodeStatusBanner } from '@/components/periode-status-banner'
import { ProfileDropdown } from '@/components/profile-dropdown'
import { Search } from '@/components/search'
import { ThemeSwitch } from '@/components/theme-switch'
import { Badge } from '@/components/ui/badge'
import { useSurveiContext } from './use-survei-context'
import { SurveiContextBar } from './survei-context-bar'

interface SurveiPageShellProps {
  formCode: string
  title: string
  description: string
  actions?: ReactNode
  extraContextField?: ReactNode
  children: ReactNode
}

export function SurveiPageShell({
  formCode,
  title,
  description,
  actions,
  extraContextField,
  children,
}: SurveiPageShellProps) {
  const {
    activePeriode,
    isLoadingPeriode,
    isLoadingOpds,
    effectiveOpdId,
    isAssignmentScoped,
    isScopedPengawas,
  } = useSurveiContext()

  return (
    <>
      <Header fixed>
        <Search className='me-auto' />
        <NavbarStatus />
        <ThemeSwitch />
        <ConfigDrawer />
        <ProfileDropdown />
      </Header>

      <Main className='flex flex-1 flex-col gap-5 pb-12 sm:gap-6'>
        <PageHeader>
          <div className='flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between'>
            <div className='space-y-1'>
              <div className='flex flex-wrap items-center gap-2'>
                <Badge className='bg-primary/10 text-primary hover:bg-primary/15'>
                  Form {formCode}
                </Badge>
                <h1 className='text-lg font-bold tracking-tight'>{title}</h1>
              </div>
              <p className='max-w-3xl text-xs text-muted-foreground'>
                {description}
              </p>
            </div>
            {actions ? <div className='flex items-center gap-2'>{actions}</div> : null}
          </div>
        </PageHeader>

        <PeriodeStatusBanner />

        {isLoadingPeriode || isLoadingOpds ? (
          <div className='flex items-center justify-center gap-2 rounded-xl border bg-card p-12 text-sm text-muted-foreground'>
            <Loader2 className='h-4 w-4 animate-spin' />
            Memuat periode penilaian...
          </div>
        ) : !activePeriode ? (
          <div className='flex items-start gap-3 rounded-xl border border-destructive/40 bg-destructive/10 p-5 text-destructive'>
            <AlertTriangle className='mt-0.5 h-5 w-5 shrink-0' />
            <div className='space-y-1 text-xs'>
              <p className='text-sm font-bold'>
                Formulir belum dapat diisi: belum ada periode penilaian aktif
              </p>
              <p className='leading-relaxed text-destructive/90'>
                Formulir Survei hanya dapat diisi apabila terdapat Periode
                Penilaian berstatus aktif. Silakan hubungi Administrator atau
                Bapperida untuk mengaktifkan periode pada menu Perencanaan
                Kinerja &rarr; Periode Penilaian.
              </p>
            </div>
          </div>
        ) : !effectiveOpdId ? (
          <div className='flex items-start gap-3 rounded-xl border border-amber-500/40 bg-amber-500/10 p-5 text-amber-900 dark:text-amber-200'>
            <AlertTriangle className='mt-0.5 h-5 w-5 shrink-0' />
            <div className='space-y-1 text-xs'>
              <p className='text-sm font-bold'>
                {isAssignmentScoped
                  ? isScopedPengawas
                    ? 'Belum ada penugasan OPD tim'
                    : 'Belum ada penugasan OPD binaan'
                  : 'Perangkat daerah belum tersedia'}
              </p>
              <p className='leading-relaxed'>
                {isAssignmentScoped
                  ? 'Anda belum memiliki penugasan perangkat daerah pada periode ini. Hubungi Administrator untuk mengatur penugasan.'
                  : 'Akun Anda belum terhubung ke perangkat daerah (OPD). Hubungi Administrator untuk melengkapi data akun.'}
              </p>
            </div>
          </div>
        ) : (
          <>
            <SurveiContextBar extraField={extraContextField} />
            {children}
          </>
        )}
      </Main>
    </>
  )
}
