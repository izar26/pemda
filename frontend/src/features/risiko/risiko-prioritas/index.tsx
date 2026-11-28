import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { isAxiosError } from 'axios'
import { Plus } from 'lucide-react'
import { toast } from 'sonner'
import { Header } from '@/components/layout/header'
import { Main } from '@/components/layout/main'
import { NavbarStatus } from '@/components/layout/navbar-status'
import { Search } from '@/components/search'
import { ThemeSwitch } from '@/components/theme-switch'
import { ConfigDrawer } from '@/components/config-drawer'
import { ProfileDropdown } from '@/components/profile-dropdown'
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
import { usePermissions } from '@/hooks/use-permissions'
import {
  RisikoWizardHeader,
  RisikoWorkflowBanners,
} from '../shared/risiko-wizard-header'
import { useRisikoWizardProgress } from '../shared/risiko-wizard-store'
import { WizardFooterNav } from '../shared/wizard-footer-nav'
import { tindakApi, type PrioritasCandidateRow, type TindakRow } from '../tindak-pengendalian/api'
import { RiskCards } from '../tindak-pengendalian/risk-cards'

export function RisikoPrioritasPage() {
  const wizard = useRisikoWizardProgress()
  const { hasPermission } = usePermissions()
  const queryClient = useQueryClient()
  const [source, setSource] = useState('all')
  const [search, setSearch] = useState('')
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
    ],
    queryFn: () =>
      tindakApi.list(
        opdId,
        periodeId!,
        page,
        search,
        source === 'all' ? '' : source,
        ''
      ),
    enabled: Boolean(opdId && periodeId && wizard.readiness?.is_4_complete),
  })

  const candidatesQuery = useQuery({
    queryKey: ['tindak-pengendalian-candidates', opdId, periodeId, candidateSearch],
    queryFn: () => tindakApi.candidates(opdId, periodeId!, candidateSearch),
    enabled: Boolean(candidateOpen && opdId && periodeId && wizard.readiness?.is_4_complete),
  })

  const toggleManual = useMutation({
    mutationFn: ({ source: s, id, isPrioritasManual }: { source: '3b' | '3c'; id: string; isPrioritasManual: boolean }) =>
      tindakApi.setPrioritasManual(s, id, isPrioritasManual),
    onSuccess: async (_data, vars) => {
      toast.success(
        vars.isPrioritasManual
          ? 'Risiko ditambahkan ke Daftar Risiko Prioritas.'
          : 'Risiko dikeluarkan dari Daftar Risiko Prioritas.'
      )
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['tindak-pengendalian'] }),
        queryClient.invalidateQueries({ queryKey: ['tindak-pengendalian-candidates'] }),
        queryClient.invalidateQueries({ queryKey: ['analisis-risiko'] }),
        queryClient.invalidateQueries({ queryKey: ['peta-risiko'] }),
        queryClient.invalidateQueries({ queryKey: ['komunikasi-pengendalian'] }),
        queryClient.invalidateQueries({ queryKey: ['pemantauan-pengendalian'] }),
        wizard.refetchWizardProgress(),
      ])
    },
    onError: (error: unknown) => {
      toast.error(
        isAxiosError<{ message?: string }>(error)
          ? error.response?.data?.message || 'Gagal memperbarui status prioritas.'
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

  const canToggleRow = (row: Pick<TindakRow | PrioritasCandidateRow, 'source'>) =>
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
      <Main className='mx-auto min-w-0 max-w-7xl space-y-4 px-3 py-4 sm:space-y-6 sm:px-6 sm:py-6'>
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
          <DialogContent className='sm:max-w-2xl max-h-[85dvh] flex flex-col p-0 gap-0 overflow-hidden'>
            <DialogHeader className='px-4 sm:px-6 py-4 border-b shrink-0'>
              <DialogTitle className='text-sm sm:text-base font-bold'>
                Tambah / Kelola Risiko Prioritas Manual (Skala &le; 9)
              </DialogTitle>
              <DialogDescription className='text-xs'>
                Pilih risiko dari Form 4 dengan skala residual &le; 9 untuk dimasukkan ke dalam Form 5, Form 6, Form 8, dan Form 9.
              </DialogDescription>
            </DialogHeader>
            <div className='px-4 sm:px-6 pt-3 pb-2 border-b'>
              <Input
                value={candidateSearch}
                onChange={(e) => setCandidateSearch(e.target.value)}
                placeholder='Cari kode atau pernyataan risiko...'
                className='h-8 text-xs'
              />
            </div>
            <div className='flex-1 overflow-y-auto px-4 sm:px-6 py-3 space-y-2.5'>
              {candidatesQuery.isLoading ? (
                <p className='text-xs text-muted-foreground py-6 text-center'>Memuat kandidat risiko Form 4...</p>
              ) : (candidatesQuery.data || []).length === 0 ? (
                <p className='text-xs text-muted-foreground py-6 text-center'>Tidak ada risiko berskala residual &le; 9 yang memenuhi syarat.</p>
              ) : (
                (candidatesQuery.data || []).map((cand) => (
                  <div
                    key={`${cand.source}-${cand.id}`}
                    className='flex items-start justify-between gap-3 rounded-lg border bg-card p-3 text-xs'
                  >
                    <div className='space-y-1 min-w-0'>
                      <div className='flex flex-wrap items-center gap-1.5'>
                        <Badge variant='outline'>{cand.source.toUpperCase()}</Badge>
                        <span className='font-mono font-semibold'>{cand.kode_risiko}</span>
                        <Badge variant='secondary'>Skala {cand.skala_residual}</Badge>
                        {cand.rca_sumber_risiko && (
                          <Badge variant='outline'>Sumber: {cand.rca_sumber_risiko}</Badge>
                        )}
                      </div>
                      <p className='font-medium text-foreground'>{cand.pernyataan_risiko}</p>
                      {cand.akar_penyebab && (
                        <p className='text-muted-foreground text-[11px]'>Akar Masalah: {cand.akar_penyebab}</p>
                      )}
                    </div>
                    <Button
                      type='button'
                      size='sm'
                      variant={cand.is_prioritas_manual ? 'destructive' : 'default'}
                      disabled={toggleManual.isPending || !canToggleRow(cand)}
                      className='shrink-0 text-xs h-8'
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
            <DialogFooter className='px-4 sm:px-6 py-3 border-t bg-muted/10 shrink-0'>
              <Button type='button' variant='outline' size='sm' onClick={() => setCandidateOpen(false)}>
                Tutup
              </Button>
            </DialogFooter>
          </DialogContent>
        </Dialog>
      </Main>
    </>
  )
}
