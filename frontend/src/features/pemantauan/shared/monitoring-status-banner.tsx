import type { PeriodePenilaianItem } from '@/types/perencanaan'
import { Badge } from '@/components/ui/badge'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { PageHeader } from '@/components/layout/page-header'
import type { useMonitoringContext } from './use-monitoring-context'

export interface MonitoringOpdOption {
  id: string | number
  nama: string
}

const STATUS_LABELS: Record<string, string> = {
  draft: 'Draft Pengelolaan Risiko',
  submitted_to_kepala_opd: 'Menunggu Persetujuan Kepala OPD',
  revision_by_kepala_opd: 'Dikembalikan oleh Kepala OPD',
  submitted_to_auditor: 'Menunggu Pemeriksaan Evaluator',
  in_review_auditor: 'Sedang Diperiksa Evaluator',
  revision_by_auditor: 'Perlu Revisi (Catatan Evaluator)',
  revision_to_operator: 'Dikembalikan untuk Revisi Operator',
  submitted_to_pengawas: 'Menunggu Pengesahan Pengawas',
  in_review_pengawas: 'Sedang Ditinjau Pengawas',
  revision_by_pengawas: 'Perlu Revisi (Catatan Pengawas)',
  approved: 'Disahkan Final oleh Pengawas',
}

interface MonitoringPageHeaderProps {
  title: string
  subtitle: string
  isOpdRole: boolean
  opds: MonitoringOpdOption[]
  effectiveOpdId: string
  onSelectOpd: (opdId: string) => void
  activePeriode?: PeriodePenilaianItem | null
}

export function MonitoringPageHeader({
  title,
  subtitle,
  isOpdRole,
  opds,
  effectiveOpdId,
  onSelectOpd,
  activePeriode,
}: MonitoringPageHeaderProps) {
  return (
    <PageHeader className='flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between'>
      <div className='min-w-0 flex-1 space-y-1'>
        <div className='flex flex-wrap items-center gap-2'>
          <h1 className='text-base font-bold tracking-tight sm:text-lg'>
            {title}
          </h1>
          {activePeriode && (
            <Badge variant='outline' className='text-[11px]'>
              Tahun aktif {activePeriode.tahun_penilaian}
            </Badge>
          )}
        </div>
        <p className='text-xs text-muted-foreground'>{subtitle}</p>
      </div>

      {!isOpdRole && opds.length > 0 && (
        <div className='w-full shrink-0 sm:w-72'>
          <Select value={effectiveOpdId} onValueChange={onSelectOpd}>
            <SelectTrigger aria-label='Pilih Perangkat Daerah'>
              <SelectValue placeholder='Pilih Perangkat Daerah' />
            </SelectTrigger>
            <SelectContent>
              {opds.map((opd) => (
                <SelectItem key={opd.id} value={String(opd.id)}>
                  {opd.nama}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
      )}
    </PageHeader>
  )
}

const messages: Record<string, string> = {
  NO_ACTIVE_YEAR: 'Belum ada tahun aktif.',
  NO_EVALUATION_YEAR:
    'Tahun sebelumnya belum tersedia. Pemantauan tidak berlaku.',
  SELECT_OPD: 'Pilih perangkat daerah untuk melihat pemantauan.',
  NO_SUBMISSION: 'Belum ada pengajuan tahun evaluasi.',
  WAITING_APPROVAL: 'Menunggu pengesahan akhir tahun evaluasi.',
  NOT_CONFIGURED: 'Jadwal pemantauan belum diatur.',
  NOT_STARTED: 'Jadwal pemantauan belum dimulai.',
  OPEN: 'Jadwal pemantauan terbuka.',
  EXTENDED: 'Jadwal pemantauan diperpanjang.',
  EXPIRED: 'Jadwal pemantauan telah berakhir.',
}
export function MonitoringStatusBanner({
  monitoring: m,
}: {
  monitoring: ReturnType<typeof useMonitoringContext>
}) {
  if (m.isLoading) return <p>Memuat tahun evaluasi…</p>
  if (m.failed || m.stale)
    return (
      <p role='alert'>
        Konteks pemantauan tidak tersedia atau berubah. Muat ulang halaman.
      </p>
    )
  const c = m.context
  const status = c?.submission.status
  return (
    <section
      role='status'
      className='rounded-lg border bg-muted/40 p-3 text-sm'
    >
      {m.evaluation && (
        <strong>Evaluasi {m.evaluation.tahun_penilaian} · </strong>
      )}
      {messages[c?.status ?? 'NO_ACTIVE_YEAR']}
      {status && <div>{STATUS_LABELS[status] ?? status}</div>}
      {m.evaluation && c?.schedule.start && (
        <div>
          Jadwal pengisian {c.schedule.start} sampai{' '}
          {c.schedule.extended_until ?? c.schedule.end}
        </div>
      )}
    </section>
  )
}
