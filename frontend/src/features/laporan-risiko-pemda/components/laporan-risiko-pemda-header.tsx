import { Download, Loader2, Printer, RefreshCw } from 'lucide-react'
import { PageHeader } from '@/components/layout/page-header'
import { Button } from '@/components/ui/button'

interface LaporanRisikoPemdaHeaderProps {
  canExport: boolean
  isLoadingData: boolean
  isExporting: boolean
  onRefresh: () => void
  onPrint: () => void
  onExportExcel: () => void
}

export function LaporanRisikoPemdaHeader({
  canExport,
  isLoadingData,
  isExporting,
  onRefresh,
  onPrint,
  onExportExcel,
}: LaporanRisikoPemdaHeaderProps) {
  return (
    <PageHeader className='flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 print:hidden'>
      <div className='space-y-1 min-w-0 flex-1'>
        <h2 className='text-2xl font-bold tracking-tight text-foreground'>
          Laporan Risiko Seluruh OPD
        </h2>
        <p className='text-xs text-muted-foreground'>
          Konsolidasi Risiko Strategis OPD (Form 3B), Analisis Akar Masalah (RCA), dan Pengendalian/Nilai Residu (Form 4) tingkat Pemerintah Daerah.
        </p>
      </div>

      <div className='flex items-center gap-2 shrink-0 flex-wrap sm:flex-nowrap'>
        <Button
          variant='outline'
          size='sm'
          className='h-9 text-xs'
          onClick={onRefresh}
          disabled={isLoadingData}
        >
          <RefreshCw
            className={`h-3.5 w-3.5 mr-1.5 ${isLoadingData ? 'animate-spin' : ''}`}
          />
          Segarkan
        </Button>

        {canExport && (
          <>
            <Button
              variant='outline'
              size='sm'
              className='h-9 text-xs gap-1.5'
              onClick={onPrint}
              disabled={isLoadingData}
              title='Cetak kertas kerja laporan dalam format A4 Landscape'
            >
              <Printer className='h-3.5 w-3.5' />
              Cetak
            </Button>

            <Button
              size='sm'
              className='h-9 text-xs gap-1.5 font-medium shadow-sm bg-emerald-600 hover:bg-emerald-700 text-white'
              onClick={onExportExcel}
              disabled={isLoadingData || isExporting}
              title='Unduh file Excel Kertas Kerja Risiko Strategis Pemda (.xlsx)'
            >
              {isExporting ? (
                <Loader2 className='h-3.5 w-3.5 animate-spin' />
              ) : (
                <Download className='h-3.5 w-3.5' />
              )}
              {isExporting ? 'Menyiapkan...' : 'Unduh Excel (.xlsx)'}
            </Button>
          </>
        )}
      </div>
    </PageHeader>
  )
}
