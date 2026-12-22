import { useState } from 'react'
import { isAxiosError } from 'axios'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Plus } from 'lucide-react'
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
import { ConfirmDialog } from '@/components/confirm-dialog'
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
import { RisikoNihilStatusCard } from '../shared/risiko-nihil-status-card'
import { kejadianRisikoApi } from './api'
import { KejadianDialog } from './kejadian-dialog'
import { KejadianTable } from './kejadian-table'
import type { KejadianRisikoInput, KejadianRisikoRow } from './types'

export function KejadianRisikoPage() {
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

  const [selectedIncident, setSelectedIncident] =
    useState<KejadianRisikoRow | null>(null)
  const [isDialogOpen, setIsDialogOpen] = useState(false)
  const [sourceFilter, setSourceFilter] = useState('')
  const [search, setSearch] = useState('')
  const [pageState, setPageState] = useState({ context: '', page: 1 })
  const [deleteTarget, setDeleteTarget] = useState<KejadianRisikoRow | null>(
    null
  )

  const opdId = monitoring.effectiveOpdId
  const periodeId = monitoring.evaluation?.id
  const context = `${opdId || ''}:${periodeId || ''}`
  const page = pageState.context === context ? pageState.page : 1
  const setPage = (value: number) => setPageState({ context, page: value })

  const listQuery = useQuery({
    queryKey: [
      'kejadian-risiko-list',
      opdId,
      periodeId,
      monitoring.activePeriode?.id,
      page,
      search,
      sourceFilter,
    ],
    queryFn: () =>
      kejadianRisikoApi.list({
        opdId,
        periodeId: periodeId!,
        page,
        perPage: 20,
        search,
        source: sourceFilter,
      }),
    enabled: Boolean(opdId && periodeId),
  })

  const optionsQuery = useQuery({
    queryKey: ['kejadian-risiko-options', opdId, periodeId],
    queryFn: () => kejadianRisikoApi.getRiskOptions(opdId, periodeId!),
    enabled: Boolean(opdId && periodeId),
  })

  const invalidateRelated = async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ['kejadian-risiko-list'] }),
      queryClient.invalidateQueries({ queryKey: ['laporan'] }),
      queryClient.invalidateQueries({ queryKey: ['progres-opd'] }),
      queryClient.invalidateQueries({ queryKey: ['laporan-iku'] }),
    ])
  }

  const storeMutation = useMutation({
    mutationFn: (data: KejadianRisikoInput) => kejadianRisikoApi.store(data),
    onSuccess: async () => {
      toast.success('Catatan kejadian risiko berhasil disimpan.')
      setIsDialogOpen(false)
      setSelectedIncident(null)
      await invalidateRelated()
    },
    onError: (error: unknown) => {
      const message = isAxiosError<{ message?: string }>(error)
        ? error.response?.data?.message ||
          'Gagal menyimpan catatan kejadian risiko.'
        : 'Gagal menyimpan catatan kejadian risiko.'
      toast.error(message)
    },
  })

  const updateMutation = useMutation({
    mutationFn: ({
      id,
      data,
    }: {
      id: string
      data: Partial<KejadianRisikoInput>
    }) => kejadianRisikoApi.update(id, data),
    onSuccess: async () => {
      toast.success('Catatan kejadian risiko berhasil diperbarui.')
      setIsDialogOpen(false)
      setSelectedIncident(null)
      await invalidateRelated()
    },
    onError: (error: unknown) => {
      const message = isAxiosError<{ message?: string }>(error)
        ? error.response?.data?.message ||
          'Gagal memperbarui catatan kejadian risiko.'
        : 'Gagal memperbarui catatan kejadian risiko.'
      toast.error(message)
    },
  })

  const deleteMutation = useMutation({
    mutationFn: (id: string) => kejadianRisikoApi.destroy(id),
    onSuccess: async () => {
      toast.success('Catatan kejadian risiko berhasil dihapus.')
      await invalidateRelated()
    },
    onError: (error: unknown) => {
      const message = isAxiosError<{ message?: string }>(error)
        ? error.response?.data?.message ||
          'Gagal menghapus catatan kejadian risiko.'
        : 'Gagal menghapus catatan kejadian risiko.'
      toast.error(message)
    },
  })

  const confirmNihilMutation = useMutation({
    mutationFn: (nextNihil: boolean) =>
      kejadianRisikoApi.confirmNihil({
        opd_id: opdId,
        periode_penilaian_id: periodeId!,
        is_nihil: nextNihil,
      }),
    onSuccess: async (data) => {
      toast.success(
        data.is_nihil
          ? 'Status nihil kejadian risiko berhasil dikonfirmasi.'
          : 'Konfirmasi status nihil kejadian risiko berhasil dibatalkan.'
      )
      await invalidateRelated()
    },
    onError: (error: unknown) => {
      const message = isAxiosError<{ message?: string }>(error)
        ? error.response?.data?.message || 'Gagal mengubah status nihil.'
        : 'Gagal mengubah status nihil.'
      toast.error(message)
    },
  })

  const canCreate = Boolean(
    monitoring.permissions?.create_form_10 &&
    hasPermission('kejadian_risiko.create')
  )
  const canEdit = Boolean(
    monitoring.permissions?.edit_form_10 &&
    hasPermission('kejadian_risiko.edit')
  )
  const canDelete = Boolean(
    monitoring.permissions?.delete_form_10 &&
    hasPermission('kejadian_risiko.delete')
  )
  const canConfirmNihil = Boolean(
    (monitoring.permissions?.create_form_10 ||
      monitoring.permissions?.edit_form_10) &&
    (hasPermission('kejadian_risiko.edit') ||
      hasPermission('kejadian_risiko.create'))
  )

  const items = listQuery.data?.data || []
  const isNihil = listQuery.data?.is_nihil || false
  const nihilInfo = listQuery.data?.nihil_info || null
  const meta = listQuery.data?.meta
  const allRiskOptions = optionsQuery.data?.all || []

  const handleOpenAddDialog = () => {
    setSelectedIncident(null)
    setIsDialogOpen(true)
  }

  const handleOpenEditDialog = (incident: KejadianRisikoRow) => {
    setSelectedIncident(incident)
    setIsDialogOpen(true)
  }

  const handleConfirmDelete = async () => {
    if (!deleteTarget) return
    try {
      await deleteMutation.mutateAsync(deleteTarget.id)
      setDeleteTarget(null)
    } catch {
      // Toast error handled by deleteMutation.onError
    }
  }

  const handleDialogSubmit = (data: KejadianRisikoInput) => {
    if (selectedIncident) {
      updateMutation.mutate({ id: selectedIncident.id, data })
    } else {
      storeMutation.mutate(data)
    }
  }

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
          title='Pencatatan Kejadian Risiko & Realisasi RTP'
          subtitle='Catat peristiwa risiko konkret yang terjadi pada tahun evaluasi berdasarkan risiko teridentifikasi (3B dan 3C), serta pantau realisasi Rencana Tindak Pengendalian (Form 10).'
          isOpdRole={monitoring.isOpdRole}
          opds={monitoring.opds}
          effectiveOpdId={opdId}
          onSelectOpd={monitoring.setSelectedOpdId}
          activePeriode={monitoring.activePeriode}
        />

        <MonitoringStatusBanner monitoring={monitoring} />

        {/* 1. Status Nihil Confirmation Card */}
        <RisikoNihilStatusCard
          title='Pernyataan Status Kejadian Risiko Tahun Evaluasi'
          isNihil={isNihil}
          nihilInfo={nihilInfo}
          hasItems={items.length > 0}
          canEdit={canConfirmNihil}
          isLoading={confirmNihilMutation.isPending}
          confirmedMessage='Perangkat Daerah telah mengonfirmasi bahwa tidak ada kejadian risiko nyata yang terjadi sepanjang tahun evaluasi.'
          unconfirmedEmptyMessage='Jika selama tahun evaluasi tidak terdapat insiden risiko yang terjadi, OPD dapat mengonfirmasi status nihil untuk melengkapi Form 10.'
          unconfirmedHasItemsMessage='Perangkat Daerah telah mencatat kejadian risiko nyata pada tabel di bawah.'
          onToggleNihil={(nextNihil) => confirmNihilMutation.mutate(nextNihil)}
        />

        {/* 2. Action Toolbar & Filter */}
        <div className='flex flex-wrap items-center justify-between gap-3'>
          <div className='flex flex-1 flex-wrap items-center gap-2'>
            <Input
              aria-label='Cari kejadian risiko'
              className='w-full sm:max-w-xs'
              placeholder='Cari sebab, dampak, kode risiko...'
              value={search}
              onChange={(e) => {
                setSearch(e.target.value)
                setPage(1)
              }}
            />
            <Select
              value={sourceFilter || 'all'}
              onValueChange={(val) => {
                setSourceFilter(val === 'all' ? '' : val)
                setPage(1)
              }}
            >
              <SelectTrigger className='w-full sm:w-[220px]'>
                <SelectValue placeholder='Semua Sumber Risiko' />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value='all'>Semua Sumber Risiko</SelectItem>
                <SelectItem value='3b'>3B - Strategis OPD</SelectItem>
                <SelectItem value='3c'>3C - Operasional OPD</SelectItem>
              </SelectContent>
            </Select>
          </div>

          {canCreate && (
            <Button
              size='sm'
              className='gap-1.5'
              onClick={handleOpenAddDialog}
              disabled={isNihil}
              title={
                isNihil
                  ? 'Batalkan status nihil terlebih dahulu jika ingin menambahkan kejadian'
                  : 'Tambah Catatan Kejadian'
              }
            >
              <Plus className='h-4 w-4' />
              <span>Tambah Kejadian Risiko</span>
            </Button>
          )}
        </div>

        {/* 3. Incidents Table */}
        {listQuery.isLoading ? (
          <p role='status' className='text-sm text-muted-foreground'>
            Memuat data catatan kejadian risiko...
          </p>
        ) : listQuery.isError ? (
          <div role='alert' className='space-y-2 rounded-lg border p-4'>
            <p className='text-sm text-destructive'>
              Data catatan kejadian risiko tidak dapat dimuat.
            </p>
            <Button
              variant='outline'
              size='sm'
              onClick={() => void listQuery.refetch()}
            >
              Coba lagi
            </Button>
          </div>
        ) : (
          <div className='space-y-4'>
            <KejadianTable
              items={items}
              canEdit={canEdit}
              canDelete={canDelete}
              onEdit={handleOpenEditDialog}
              onDelete={setDeleteTarget}
              page={page}
              perPage={20}
            />

            {meta && meta.last_page > 1 && (
              <div className='flex items-center justify-between text-xs text-muted-foreground'>
                <span>
                  Menampilkan {items.length} dari {meta.total} catatan kejadian
                </span>
                <div className='flex items-center gap-2'>
                  <Button
                    variant='outline'
                    size='sm'
                    disabled={page <= 1}
                    onClick={() => setPage(page - 1)}
                  >
                    Sebelumnya
                  </Button>
                  <span>
                    Halaman {page} dari {meta.last_page}
                  </span>
                  <Button
                    variant='outline'
                    size='sm'
                    disabled={page >= meta.last_page}
                    onClick={() => setPage(page + 1)}
                  >
                    Selanjutnya
                  </Button>
                </div>
              </div>
            )}
          </div>
        )}

        {/* 4. Add / Edit Dialog */}
        <KejadianDialog
          isOpen={isDialogOpen}
          onClose={() => {
            setIsDialogOpen(false)
            setSelectedIncident(null)
          }}
          initialData={selectedIncident}
          riskOptions={allRiskOptions}
          onSubmit={handleDialogSubmit}
          isLoading={storeMutation.isPending || updateMutation.isPending}
          opdId={opdId}
          periodeId={periodeId!}
          tahun={monitoring.evaluation?.tahun_penilaian}
        />

        <ConfirmDialog
          open={Boolean(deleteTarget)}
          onOpenChange={(open) => {
            if (!open && !deleteMutation.isPending) setDeleteTarget(null)
          }}
          title='Hapus Catatan Kejadian Risiko'
          desc={
            <>
              Apakah Anda yakin ingin menghapus catatan kejadian untuk risiko{' '}
              <strong className='text-foreground'>
                "{deleteTarget?.kode_risiko}"
              </strong>
              ?
            </>
          }
          confirmText='Hapus Kejadian'
          cancelBtnText='Batal'
          destructive
          isLoading={deleteMutation.isPending}
          handleConfirm={handleConfirmDelete}
        />
      </RisikoMain>
    </>
  )
}
