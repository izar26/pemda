import { Link } from '@tanstack/react-router'
import { CheckCircle2, Clock, Lock } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { PageHeader } from '@/components/layout/page-header'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import type { PeriodePenilaianItem } from '@/types/perencanaan'
import type { SubmissionStatus } from '@/services/pengajuan/types'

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
              {activePeriode.nama_periode || activePeriode.tahun_penilaian}
            </Badge>
          )}
        </div>
        <p className='text-xs text-muted-foreground'>{subtitle}</p>
      </div>

      {!isOpdRole && opds.length > 0 && (
        <div className='w-full sm:w-72 shrink-0'>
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

interface MonitoringStatusBannerProps {
  activePeriode?: PeriodePenilaianItem | null
  submissionStatus: SubmissionStatus | string
  isApprovedByPengawas: boolean
  isPeriodeExpired: boolean
  isPeriodeTolerance: boolean
  isLoading: boolean
}

export function MonitoringStatusBanner({
  activePeriode,
  submissionStatus,
  isApprovedByPengawas,
  isPeriodeExpired,
  isPeriodeTolerance,
  isLoading,
}: MonitoringStatusBannerProps) {
  if (isLoading) {
    return null
  }

  if (!activePeriode) {
    return (
      <div className='flex items-start gap-3 rounded-lg border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200'>
        <Lock className='mt-0.5 h-4 w-4 shrink-0' />
        <div>
          <p className='font-semibold'>Periode Penilaian Belum Aktif</p>
          <p className='mt-0.5 text-amber-800/90 dark:text-amber-300'>
            Aktifkan periode penilaian terlebih dahulu sebelum mengakses data pemantauan & pengendalian.
          </p>
        </div>
      </div>
    )
  }

  if (isPeriodeExpired) {
    return (
      <div className='flex items-start gap-3 rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-xs text-destructive'>
        <Clock className='mt-0.5 h-4 w-4 shrink-0' />
        <div>
          <p className='font-semibold'>
            Periode Penilaian Telah Berakhir (Mode Read-Only)
          </p>
          <p className='mt-0.5 opacity-90'>
            Batas waktu periode penilaian telah lewat. Data pemantauan & kejadian risiko terkunci hingga ada perpanjangan toleransi dari admin.
          </p>
        </div>
      </div>
    )
  }

  if (!isApprovedByPengawas) {
    const statusLabel = STATUS_LABELS[submissionStatus] || submissionStatus
    return (
      <div className='flex flex-col justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50 p-3.5 text-xs text-amber-950 sm:flex-row sm:items-center dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100'>
        <div className='flex items-start gap-3'>
          <Lock className='mt-0.5 h-4 w-4 shrink-0 text-amber-600 dark:text-amber-400' />
          <div className='space-y-0.5'>
            <p className='font-semibold'>
              Terkunci — Menunggu Pengesahan Final Pengawas (Status: {statusLabel})
            </p>
            <p className='text-amber-800/90 dark:text-amber-300'>
              Form pada menu Pemantauan & Pengendalian baru dapat diisi setelah seluruh 11 langkah Pengelolaan Risiko selesai dan disahkan Final (Approved) oleh Pengawas.
            </p>
          </div>
        </div>
        <Button
          asChild
          variant='outline'
          size='sm'
          className='shrink-0 border-amber-400 bg-white/80 text-amber-950 hover:bg-white dark:border-amber-700 dark:bg-amber-900/40 dark:text-amber-100'
        >
          <Link to='/risiko/konteks-strategis'>Buka Pengelolaan Risiko</Link>
        </Button>
      </div>
    )
  }

  return (
    <div className='flex items-start gap-3 rounded-lg border border-emerald-300 bg-emerald-50/70 p-3 text-xs text-emerald-950 dark:border-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-100'>
      <CheckCircle2 className='mt-0.5 h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400' />
      <div>
        <p className='font-semibold'>
          Terbuka untuk Pengisian Langsung — Pengelolaan Risiko Telah Disahkan Pengawas
          {isPeriodeTolerance ? ' (Masa Toleransi Perpanjangan)' : ''}
        </p>
        <p className='mt-0.5 text-emerald-800/90 dark:text-emerald-300'>
          Tidak ada proses persetujuan berjenjang pada menu ini. Data yang Anda isi tersimpan langsung dan otomatis masuk ke Laporan Risiko OPD.
        </p>
      </div>
    </div>
  )
}
