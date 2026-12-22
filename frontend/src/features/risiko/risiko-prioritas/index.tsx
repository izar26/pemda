import { useState } from 'react'
import { isAxiosError } from 'axios'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Plus } from 'lucide-react'
import { toast } from 'sonner'
import { usePermissions } from '@/hooks/use-permissions'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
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
import { RisikoMain } from '../shared/risiko-main'
import {
  RisikoWizardHeader,
  RisikoWorkflowBanners,
} from '../shared/risiko-wizard-header'
import { useRisikoWizardProgress } from '../shared/risiko-wizard-store'
import { WizardFooterNav } from '../shared/wizard-footer-nav'
import {
  tindakApi,
  type PrioritasCandidateRow,
  type TindakRow,
} from '../tindak-pengendalian/api'
import { RiskCards } from '../tindak-pengendalian/risk-cards'

export function RisikoPrioritasPage() {
  const wizard = useRisikoWizardProgress()
  const { hasPermission } = usePermissions()
  const queryClient = useQueryClient()
  const [source, setSource] = useState('all')
  const [search, setSearch] = useState('')
  const [category, setCategory] = useState('')
  const [priority, setPriority] = useState('all')
  const [contextSearch, setContextSearch] = useState('')
  const filters = {
    category: category.trim() || undefined,
    priority: priority === 'all' ? undefined : priority,
    program: source === '3c' ? contextSearch.trim() || undefined : undefined,
    sasaran: source === '3b' ? contextSearch.trim() || undefined : undefined,
  }
  const [pageState, setPageState] = useState({ context: '', page: 1 })
  const [candidateOpen, setCandidateOpen] = useState(false)
  const [candidateSearch, setCandidateSearch] = useState('')

  const opdId = wizard.effectiveOpdId
  const periodeId = wizard.activePeriode?.id
  const context = `${opdId || ''}:${periodeId || ''}`
  const page = pageState.context === context ? pageState.page : 1
  const setPage = (value: number) => setPageState({ context, page: value })

  const result = useQuery({
    queryKey: [
      'tindak-pengendalian',
      opdId,
      periodeId,
      page,
      search,
      source === 'all' ? '' : source,
      '',
      filters,
    ],
    queryFn: () =>
      tindakApi.list(
        opdId,
        periodeId!,
        page,
        search,
        source === 'all' ? '' : source,
        '',
        filters
      ),
    enabled: Boolean(opdId && periodeId && wizard.readiness?.is_4_complete),
  })

  const candidatesQuery = useQuery({
    queryKey: [
      'tindak-pengendalian-candidates',
      opdId,
      periodeId,
      candidateSearch,
    ],
    queryFn: () => tindakApi.candidates(opdId, periodeId!, candidateSearch),
    enabled: Boolean(
      candidateOpen && opdId && periodeId && wizard.readiness?.is_4_complete
    ),
  })

  const toggleManual = useMutation({
    mutationFn: ({
      source: s,
      id,
      isPrioritasManual,
    }: {
      source: '3b' | '3c'
      id: string
      isPrioritasManual: boolean
    }) => tindakApi.setPrioritasManual(s, id, isPrioritasManual),
    onSuccess: async (_data, vars) => {
      toast.success(
        vars.isPrioritasManual
          ? 'Risiko ditambahkan ke Daftar Risiko Prioritas.'
          : 'Risiko dikeluarkan dari Daftar Risiko Prioritas.'
      )
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['tindak-pengendalian'] }),
        queryClient.invalidateQueries({
          queryKey: ['tindak-pengendalian-candidates'],
        }),
        queryClient.invalidateQueries({ queryKey: ['analisis-risiko'] }),
        queryClient.invalidateQueries({ queryKey: ['peta-risiko'] }),
        queryClient.invalidateQueries({
          queryKey: ['komunikasi-pengendalian'],
        }),
        queryClient.invalidateQueries({
          queryKey: ['pemantauan-pengendalian'],
        }),
        wizard.refetchWizardProgress(),
      ])
    },
    onError: (error: unknown) => {
      toast.error(
        isAxiosError<{ message?: string }>(error)
          ? error.response?.data?.message ||
              'Gagal memperbarui status prioritas.'
          : 'Gagal memperbarui status prioritas.'
      )
    },
  })

  const submission = wizard.readiness?.submission
  const hasBeenSubmitted = Boolean(
    submission && (submission.submitted_at || submission.status !== 'draft')
  )
  const belongsToSubmission =
    !hasBeenSubmitted ||
    Boolean(submission?.items?.some((item) => item.form_code === '5'))

  const canManageManual = Boolean(
    belongsToSubmission &&
    wizard.hasAuditor &&
    wizard.readiness?.is_4_complete &&
    !wizard.isLocked &&
    !wizard.readiness?.is_5_approved &&
    !wizard.readiness?.is_6_approved &&
    (hasPermission('identifikasi_risiko_opd.edit') ||
      hasPermission('identifikasi_risiko_opd_operasional.edit'))
  )

  const canToggleRow = (
    row: Pick<TindakRow | PrioritasCandidateRow, 'source'>
  ) =>
    Boolean(
      canManageManual &&
      hasPermission(
        row.source === '3b'
          ? 'identifikasi_risiko_opd.edit'
          : 'identifikasi_risiko_opd_operasional.edit'
      )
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
        <RisikoWizardHeader
          pageTitle='Daftar Risiko Prioritas (Form 5)'
          formCode='5'
          stepNumber={7}
          currentStepId='5'
          steps={wizard.steps}
          completedCount={wizard.completedCount}
          totalSteps={wizard.totalSteps}
          progressPercentage={wizard.progressPercentage}
          readiness={wizard.readiness}
          effectiveOpdId={opdId}
          activePeriodeId={periodeId}
          onSubmissionSuccess={wizard.refetchWizardProgress}
        />
        <RisikoWorkflowBanners readiness={wizard.readiness} />
        {!belongsToSubmission && (
          <p className='rounded-lg border bg-muted/40 p-3 text-sm'>
            Formulir ini tidak termasuk dalam pengajuan yang telah dikirim dan
            hanya dapat dilihat.
          </p>
        )}
        <p className='text-sm text-muted-foreground'>
          Daftar ini berasal dari Form 4 yang lengkap dengan evaluasi perlu
          perlakuan risiko.
        </p>

        {!wizard.readiness?.is_4_complete ? (
          <p className='rounded-lg border p-4 text-sm'>
            Lengkapi Form 4 sebelum membuka daftar risiko prioritas.
          </p>
        ) : (
          <>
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
                value={source}
                onValueChange={(val) => {
                  setSource(val)
                  setContextSearch('')
                  setPage(1)
                }}
              >
                <SelectTrigger className='w-full sm:w-[200px]'>
                  <SelectValue placeholder='Semua sumber' />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value='all'>Semua sumber</SelectItem>
                  <SelectItem value='3b'>Strategis OPD</SelectItem>
                  <SelectItem value='3c'>Operasional OPD</SelectItem>
                </SelectContent>
              </Select>
              {source !== 'all' && (
                <Input
                  aria-label={source === '3b' ? 'Cari sasaran' : 'Cari program'}
                  placeholder={
                    source === '3b' ? 'Cari sasaran' : 'Cari program'
                  }
                  className='min-w-40 flex-1'
                  maxLength={200}
                  value={contextSearch}
                  onChange={(e) => {
                    setContextSearch(e.target.value)
                    setPage(1)
                  }}
                />
              )}
              <Input
                aria-label='Cari kategori'
                placeholder='Cari kategori'
                className='min-w-36 flex-1'
                maxLength={200}
                value={category}
                onChange={(e) => {
                  setCategory(e.target.value)
                  setPage(1)
                }}
              />
              <Select
                value={priority}
                onValueChange={(v) => {
                  setPriority(v)
                  setPage(1)
                }}
              >
                <SelectTrigger
                  aria-label='Status prioritas'
                  className='w-full sm:w-48'
                >
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value='all'>Semua prioritas</SelectItem>
                  <SelectItem value='automatic'>
                    Otomatis (di atas 9)
                  </SelectItem>
                  <SelectItem value='manual'>Prioritas manual</SelectItem>
                </SelectContent>
              </Select>
              {canManageManual && (
                <Button
                  type='button'
                  size='sm'
                  variant='outline'
                  className='gap-1.5'
                  onClick={() => setCandidateOpen(true)}
                >
                  <Plus className='h-4 w-4' />
                  Pilih Risiko Prioritas (Skala &le; 9)
                </Button>
              )}
            </div>

            {result.isLoading ? (
              <p role='status'>Memuat risiko prioritas...</p>
            ) : result.isError ? (
              <div role='alert'>
                <p>Daftar risiko tidak dapat dimuat.</p>
                <Button variant='outline' onClick={() => void result.refetch()}>
                  Coba lagi
                </Button>
              </div>
            ) : (
              <RiskCards
                items={result.data?.data || []}
                form='5'
                onOpen={() => {}}
                canEdit={() => false}
                canToggleManual={canToggleRow}
                onRemoveManual={(row) =>
                  toggleManual.mutate({
                    source: row.source,
                    id: row.id,
                    isPrioritasManual: false,
                  })
                }
              />
            )}

            {result.data && (
              <div className='flex items-center justify-between text-xs'>
                <span>
                  {result.data.meta.total} risiko · Halaman{' '}
                  {result.data.meta.current_page} dari{' '}
                  {result.data.meta.last_page}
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
          </>
        )}

        <WizardFooterNav
          currentStepId='5'
          isNextDisabled={!wizard.readiness?.is_4_complete}
        />

        <Dialog open={candidateOpen} onOpenChange={setCandidateOpen}>
          <DialogContent className='flex max-h-[85dvh] flex-col gap-0 overflow-hidden p-0 sm:max-w-2xl'>
            <DialogHeader className='shrink-0 border-b px-4 py-4 sm:px-6'>
              <DialogTitle className='text-sm font-bold sm:text-base'>
                Tambah / Kelola Risiko Prioritas Manual (Skala &le; 9)
              </DialogTitle>
              <DialogDescription className='text-xs'>
                Pilih risiko dari Form 4 dengan skala residual &le; 9 untuk
                dimasukkan ke dalam Form 5, Form 6, Form 8, dan Form 9.
              </DialogDescription>
            </DialogHeader>
            <div className='border-b px-4 pt-3 pb-2 sm:px-6'>
              <Input
                value={candidateSearch}
                onChange={(e) => setCandidateSearch(e.target.value)}
                placeholder='Cari kode atau pernyataan risiko...'
                className='h-8 text-xs'
              />
            </div>
            <div className='flex-1 space-y-2.5 overflow-y-auto px-4 py-3 sm:px-6'>
              {candidatesQuery.isLoading ? (
                <p className='py-6 text-center text-xs text-muted-foreground'>
                  Memuat kandidat risiko Form 4...
                </p>
              ) : (candidatesQuery.data || []).length === 0 ? (
                <p className='py-6 text-center text-xs text-muted-foreground'>
                  Tidak ada risiko berskala residual &le; 9 yang memenuhi
                  syarat.
                </p>
              ) : (
                (candidatesQuery.data || []).map((cand) => (
                  <div
                    key={`${cand.source}-${cand.id}`}
                    className='flex items-start justify-between gap-3 rounded-lg border bg-card p-3 text-xs'
                  >
                    <div className='min-w-0 space-y-1'>
                      <div className='flex flex-wrap items-center gap-1.5'>
                        <Badge variant='outline'>
                          {cand.source.toUpperCase()}
                        </Badge>
                        <span className='font-mono font-semibold'>
                          {cand.kode_risiko}
                        </span>
                        <Badge variant='secondary'>
                          Skala {cand.skala_residual}
                        </Badge>
                        {cand.rca_sumber_risiko && (
                          <Badge variant='outline'>
                            Sumber: {cand.rca_sumber_risiko}
                          </Badge>
                        )}
                      </div>
                      <p className='font-medium text-foreground'>
                        {cand.pernyataan_risiko}
                      </p>
                      {cand.akar_penyebab && (
                        <p className='text-[11px] text-muted-foreground'>
                          Akar Masalah: {cand.akar_penyebab}
                        </p>
                      )}
                    </div>
                    <Button
                      type='button'
                      size='sm'
                      variant={
                        cand.is_prioritas_manual ? 'destructive' : 'default'
                      }
                      disabled={toggleManual.isPending || !canToggleRow(cand)}
                      className='h-8 shrink-0 text-xs'
                      onClick={() =>
                        toggleManual.mutate({
                          source: cand.source,
                          id: cand.id,
                          isPrioritasManual: !cand.is_prioritas_manual,
                        })
                      }
                    >
                      {cand.is_prioritas_manual ? 'Keluarkan' : 'Tambahkan'}
                    </Button>
                  </div>
                ))
              )}
            </div>
            <DialogFooter className='shrink-0 border-t bg-muted/10 px-4 py-3 sm:px-6'>
              <Button
                type='button'
                variant='outline'
                size='sm'
                onClick={() => setCandidateOpen(false)}
              >
                Tutup
              </Button>
            </DialogFooter>
          </DialogContent>
        </Dialog>
      </RisikoMain>
    </>
  )
}
