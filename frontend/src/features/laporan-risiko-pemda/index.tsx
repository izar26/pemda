import { Loader2 } from 'lucide-react'
import { ConfigDrawer } from '@/components/config-drawer'
import { Header } from '@/components/layout/header'
import { Main } from '@/components/layout/main'
import { NavbarStatus } from '@/components/layout/navbar-status'
import { PeriodeStatusBanner } from '@/components/periode-status-banner'
import { ProfileDropdown } from '@/components/profile-dropdown'
import { Search } from '@/components/search'
import { ThemeSwitch } from '@/components/theme-switch'
import { LaporanRisikoPemdaFilterBar } from './components/laporan-risiko-pemda-filter-bar'
import { LaporanRisikoPemdaHeader } from './components/laporan-risiko-pemda-header'
import { LaporanRisikoPemdaKpiCards } from './components/laporan-risiko-pemda-kpi-cards'
import { LaporanRisikoPemdaTable } from './components/laporan-risiko-pemda-table'
import { useLaporanRisikoPemda } from './hooks/use-laporan-risiko-pemda'

export function LaporanRisikoSeluruhOpdFeature() {
  const {
    report,
    isLoadingData,
    isLoadingOpds,
    isExporting,
    selectedTahun,
    setSelectedTahun,
    activeTahun,
    periodeOptions,
    isLoadingPeriodes,
    selectedOpdId,
    setSelectedOpdId,
    opdOptions,
    auditStatus,
    setAuditStatus,
    kategoriRisiko,
    setKategoriRisiko,
    searchInput,
    setSearchInput,
    hasActiveFilters,
    handleResetFilters,
    handleRefresh,
    handlePrint,
    handleExportExcel,
  } = useLaporanRisikoPemda()

  return (
    <>
      <Header fixed className='print:hidden'>
        <Search className='me-auto' />
        <NavbarStatus />
        <ThemeSwitch />
        <ConfigDrawer />
        <ProfileDropdown />
      </Header>

      <Main
        fluid
        className='flex flex-1 flex-col gap-5 sm:gap-6 print:p-0 print:m-0'
      >
        <LaporanRisikoPemdaHeader
          canExport={Boolean(report?.permissions.can_export)}
          isLoadingData={isLoadingData}
          isExporting={isExporting}
          onRefresh={() => void handleRefresh()}
          onPrint={handlePrint}
          onExportExcel={() => void handleExportExcel()}
        />

        <PeriodeStatusBanner className='print:hidden' />

        <LaporanRisikoPemdaFilterBar
          selectedTahun={selectedTahun}
          activeTahun={activeTahun}
          onSelectTahun={setSelectedTahun}
          periodeOptions={periodeOptions}
          isLoadingPeriodes={isLoadingPeriodes}
          selectedOpdId={selectedOpdId}
          onSelectOpdId={setSelectedOpdId}
          opdOptions={opdOptions}
          isLoadingOpds={isLoadingOpds}
          auditStatus={auditStatus}
          onChangeAuditStatus={setAuditStatus}
          kategoriRisiko={kategoriRisiko}
          onChangeKategoriRisiko={setKategoriRisiko}
          kategoriOptions={report?.meta.kategori_options ?? []}
          searchInput={searchInput}
          onChangeSearchInput={setSearchInput}
          hasActiveFilters={hasActiveFilters}
          onResetFilters={handleResetFilters}
        />

        {report && <LaporanRisikoPemdaKpiCards summary={report.summary} />}

        {isLoadingData && !report ? (
          <div className='flex flex-col items-center justify-center py-20 text-muted-foreground gap-3'>
            <Loader2 className='h-8 w-8 animate-spin text-primary' />
            <p className='text-xs font-medium'>
              Memuat konsolidasi Risiko Strategis seluruh OPD...
            </p>
          </div>
        ) : report ? (
          <LaporanRisikoPemdaTable data={report} />
        ) : (
          <div className='rounded-xl border border-dashed border-border/80 bg-muted/20 p-12 text-center text-xs text-muted-foreground'>
            Data laporan belum tersedia untuk periode ini.
          </div>
        )}
      </Main>
    </>
  )
}
