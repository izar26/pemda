import { useState } from 'react'
import { isAxiosError } from 'axios'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { usePermissions } from '@/hooks/use-permissions'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { ConfigDrawer } from '@/components/config-drawer'
import { Header } from '@/components/layout/header'
import { NavbarStatus } from '@/components/layout/navbar-status'
import { ProfileDropdown } from '@/components/profile-dropdown'
import { Search } from '@/components/search'
import { ThemeSwitch } from '@/components/theme-switch'
import {
  MonitoringPageHeader,
  MonitoringStatusBanner,
} from '@/features/pemantauan/shared/monitoring-status-banner'
import { useMonitoringContext } from '@/features/pemantauan/shared/use-monitoring-context'
import { RisikoMain } from '../shared/risiko-main'
import { pemantauanApi, type PemantauanInput, type PemantauanRow } from './api'
import { PemantauanCards } from './pemantauan-cards'
import { PemantauanDialog } from './pemantauan-dialog'

export function PemantauanPengendalianPage() {
  const monitoring = useMonitoringContext()
  return (
    <MonitoringContent
      key={[
        monitoring.effectiveOpdId,
        monitoring.activePeriode?.id,
        monitoring.evaluation?.id,
      ].join('/')}
      monitoring={monitoring}
    />
  )
}
function MonitoringContent({
  monitoring,
}: {
  monitoring: ReturnType<typeof useMonitoringContext>
}) {
  const { hasPermission } = usePermissions()
  const queryClient = useQueryClient()
  const [selected, setSelected] = useState<PemantauanRow | null>(null)
  const [source, setSource] = useState('')
  const [status, setStatus] = useState('')
  const [search, setSearch] = useState('')
  const [pageState, setPageState] = useState({ context: '', page: 1 })

  const opdId = monitoring.effectiveOpdId
  const periodeId = monitoring.evaluation?.id
  const context = `${opdId || ''}:${periodeId || ''}`
  const page = pageState.context === context ? pageState.page : 1
  const setPage = (value: number) => setPageState({ context, page: value })

  const result = useQuery({
    queryKey: [
      'pemantauan-pengendalian',
      opdId,
      periodeId,
      monitoring.activePeriode?.id,
      page,
      search,
      source,
      status,
    ],
    queryFn: () =>
      pemantauanApi.list(opdId, periodeId!, page, search, source, status),
    enabled: Boolean(opdId && periodeId),
  })

  const save = useMutation({
    mutationFn: ({
      row,
      data,
    }: {
      row: PemantauanRow
      data: PemantauanInput
    }) => pemantauanApi.save(row, data),
    onSuccess: async () => {
      toast.success('Rancangan pemantauan pengendalian tersimpan.')
      setSelected(null)
      await Promise.all([
        queryClient.invalidateQueries({
          queryKey: ['pemantauan-pengendalian'],
        }),
        queryClient.invalidateQueries({ queryKey: ['laporan'] }),
        queryClient.invalidateQueries({ queryKey: ['progres-opd'] }),
      ])
    },
    onError: (error: unknown) => {
      toast.error(
        isAxiosError<{ message?: string }>(error)
          ? error.response?.data?.message || 'Gagal menyimpan pemantauan.'
          : 'Gagal menyimpan pemantauan.'
      )
    },
  })

  const canEdit = () =>
    Boolean(
      monitoring.permissions?.edit_form_9 &&
      hasPermission('pemantauan_pengendalian.edit')
    )

  return (
    <>
      <Header fixed>
        <Search className='me-auto' />
        <NavbarStatus />
        <ThemeSwitch />
        <ConfigDrawer />
        <ProfileDropdown />
      </Header>
      <RisikoMain>
        <MonitoringPageHeader
          title='Pemantauan Pengendalian Intern'
          subtitle='Susun rancangan bentuk pemantauan, penanggung jawab (Irban APIP), serta jadwal pemantauan triwulanan atas pengendalian intern (Form 9).'
          isOpdRole={monitoring.isOpdRole}
          opds={monitoring.opds}
          effectiveOpdId={opdId}
          onSelectOpd={monitoring.setSelectedOpdId}
          activePeriode={monitoring.activePeriode}
        />

        <MonitoringStatusBanner monitoring={monitoring} />

        <div className='flex flex-wrap gap-2 rounded-lg border bg-card p-3'>
          <Input
            aria-label='Cari risiko'
            className='min-w-48 flex-1'
            placeholder='Cari kode atau pernyataan risiko'
            value={search}
            onChange={(e) => {
              setSearch(e.target.value)
              setPage(1)
            }}
          />
          <Select
            value={source || 'all'}
            onValueChange={(val) => {
              setSource(val === 'all' ? '' : val)
              setPage(1)
            }}
          >
            <SelectTrigger className='w-full sm:w-[180px]'>
              <SelectValue placeholder='Semua sumber' />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value='all'>Semua sumber</SelectItem>
              <SelectItem value='3b'>Strategis OPD</SelectItem>
              <SelectItem value='3c'>Operasional OPD</SelectItem>
            </SelectContent>
          </Select>

          <Select
            value={status || 'all'}
            onValueChange={(val) => {
              setStatus(val === 'all' ? '' : val)
              setPage(1)
            }}
          >
            <SelectTrigger className='w-full sm:w-[180px]'>
              <SelectValue placeholder='Semua status' />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value='all'>Semua status</SelectItem>
              <SelectItem value='complete'>Lengkap</SelectItem>
              <SelectItem value='incomplete'>Belum lengkap</SelectItem>
            </SelectContent>
          </Select>
        </div>

        {result.isLoading ? (
          <p role='status'>Memuat data pemantauan pengendalian...</p>
        ) : result.isError ? (
          <div role='alert' className='space-y-2 rounded-lg border p-4'>
            <p>Data pemantauan pengendalian tidak dapat dimuat.</p>
            <Button variant='outline' onClick={() => void result.refetch()}>
              Coba lagi
            </Button>
          </div>
        ) : (
          <PemantauanCards
            items={result.data?.data || []}
            onOpen={setSelected}
            canEdit={canEdit}
          />
        )}

        {result.data && (
          <div className='flex items-center justify-between text-xs'>
            <span>
              {result.data.meta.total} risiko · Halaman{' '}
              {result.data.meta.current_page} dari {result.data.meta.last_page}
            </span>
            <div className='flex gap-2'>
              <Button
                variant='outline'
                size='sm'
                disabled={page <= 1}
                onClick={() => setPage(page - 1)}
              >
                Sebelumnya
              </Button>
              <Button
                variant='outline'
                size='sm'
                disabled={page >= result.data.meta.last_page}
                onClick={() => setPage(page + 1)}
              >
                Berikutnya
              </Button>
            </div>
          </div>
        )}
      </RisikoMain>

      {selected && (
        <PemantauanDialog
          row={selected}
          canEdit={canEdit()}
          saving={save.isPending}
          onClose={() => setSelected(null)}
          onSave={(data) => save.mutate({ row: selected, data })}
        />
      )}
    </>
  )
}
