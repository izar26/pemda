import { Download, Loader2, RefreshCw } from 'lucide-react'
import { PageHeader } from '@/components/layout/page-header'
import { Button } from '@/components/ui/button'

interface ProgresOpdHeaderProps {
  canExport: boolean
  isLoadingData: boolean
  isExporting: boolean
  onRefresh: () => void
  onExportExcel: () => void
}

export function ProgresOpdHeader({
  canExport,
  isLoadingData,
  isExporting,
  onRefresh,
  onExportExcel,
}: ProgresOpdHeaderProps) {
  return (
    <PageHeader className='flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 print:hidden'>
      <div className='space-y-1 min-w-0 flex-1'>
        <h2 className='text-2xl font-bold tracking-tight text-foreground'>
          Progres Pengerjaan OPD
        </h2>
        <p className='text-xs text-muted-foreground'>
          Pemantauan persentase kelengkapan 11 formulir Pengelolaan Risiko (2B–FRA) dan 4 tahapan approval (Kepala OPD → Evaluator → Pengawas → Approved) seluruh OPD.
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
          <Button
            size='sm'
            className='h-9 text-xs gap-1.5 font-medium shadow-sm bg-emerald-600 hover:bg-emerald-700 text-white'
            onClick={onExportExcel}
            disabled={isLoadingData || isExporting}
            title='Unduh rekap matriks Progres Pengerjaan OPD (.xlsx)'
          >
            {isExporting ? (
              <Loader2 className='h-3.5 w-3.5 animate-spin' />
            ) : (
              <Download className='h-3.5 w-3.5' />
            )}
            {isExporting ? 'Menyiapkan...' : 'Unduh Excel (.xlsx)'}
          </Button>
        )}
      </div>
    </PageHeader>
  )
}
