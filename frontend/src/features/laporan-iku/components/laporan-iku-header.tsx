import { Download, Loader2, Printer, RefreshCw, Save } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { PageHeader } from '@/components/layout/page-header'

interface LaporanIkuHeaderProps {
  canEdit: boolean
  canExport: boolean
  isDirty: boolean
  isLoadingData: boolean
  isSaving: boolean
  isExporting: boolean
  onRefresh: () => void
  onSave: () => void
  onPrint: () => void
  onExportExcel: () => void
}

export function LaporanIkuHeader({
  canEdit,
  canExport,
  isDirty,
  isLoadingData,
  isSaving,
  isExporting,
  onRefresh,
  onSave,
  onPrint,
  onExportExcel,
}: LaporanIkuHeaderProps) {
  return (
    <PageHeader
      sticky={false}
      className='flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 pb-1 border-b border-border/60 print:hidden'
    >
      <div className='space-y-1 min-w-0 flex-1'>
        <div className='flex items-center gap-2 flex-wrap'>
          <h2 className='text-2xl font-bold tracking-tight text-foreground'>
            Laporan IKU
          </h2>
          <Badge
            variant={canEdit ? 'default' : 'secondary'}
            className='text-[10px] font-semibold'
          >
            {canEdit ? 'Mode Pengisian & Laporan' : 'Mode Lihat (Read-Only)'}
          </Badge>
          {canEdit && isDirty && (
            <Badge
              variant='outline'
              className='text-[10px] border-amber-500/40 bg-amber-500/10 text-amber-700 dark:text-amber-300'
            >
              Perubahan Belum Disimpan
            </Badge>
          )}
        </div>
        <p className='text-xs text-muted-foreground'>
          Laporan Hasil Pemantauan Manajemen Risiko dan capaian Indikator Kinerja Utama (IKU) Perangkat Daerah per Triwulan.
        </p>
      </div>

      <div className='flex items-center gap-2 shrink-0 flex-wrap'>
        <Button
          variant='outline'
          size='sm'
          className='h-9 text-xs'
          onClick={onRefresh}
          disabled={isLoadingData || isSaving}
        >
          <RefreshCw
            className={`h-3.5 w-3.5 mr-1.5 ${isLoadingData ? 'animate-spin' : ''}`}
          />
          Segarkan
        </Button>

        <Button
          variant='outline'
          size='sm'
          className='h-9 text-xs gap-1.5'
          onClick={onPrint}
          disabled={isLoadingData}
        >
          <Printer className='h-3.5 w-3.5' />
          Cetak
        </Button>

        {canExport && (
          <Button
            variant='outline'
            size='sm'
            className='h-9 text-xs gap-1.5 border-emerald-600/30 text-emerald-700 hover:bg-emerald-500/10 dark:text-emerald-300'
            onClick={onExportExcel}
            disabled={isExporting || isLoadingData}
          >
            {isExporting ? (
              <Loader2 className='h-3.5 w-3.5 animate-spin' />
            ) : (
              <Download className='h-3.5 w-3.5' />
            )}
            Unduh Excel (.xlsx)
          </Button>
        )}

        {canEdit && (
          <Button
            size='sm'
            className='h-9 text-xs gap-1.5 font-medium shadow-sm'
            onClick={onSave}
            disabled={isSaving || isLoadingData}
          >
            {isSaving ? (
              <Loader2 className='h-3.5 w-3.5 animate-spin' />
            ) : (
              <Save className='h-3.5 w-3.5' />
            )}
            Simpan Laporan
          </Button>
        )}
      </div>
    </PageHeader>
  )
}
