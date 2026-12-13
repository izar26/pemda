import { Loader2 } from 'lucide-react'
import { ConfigDrawer } from '@/components/config-drawer'
import { Header } from '@/components/layout/header'
import { Main } from '@/components/layout/main'
import { NavbarStatus } from '@/components/layout/navbar-status'
import { PeriodeStatusBanner } from '@/components/periode-status-banner'
import { ProfileDropdown } from '@/components/profile-dropdown'
import { Search } from '@/components/search'
import { ThemeSwitch } from '@/components/theme-switch'
import { ProgresOpdDetailSheet } from './components/progres-opd-detail-sheet'
import { ProgresOpdFilterBar } from './components/progres-opd-filter-bar'
import { ProgresOpdHeader } from './components/progres-opd-header'
import { ProgresOpdKpiCards } from './components/progres-opd-kpi-cards'
import { ProgresOpdTable } from './components/progres-opd-table'
import { useProgresOpd } from './hooks/use-progres-opd'

export function ProgresOpdFeature() {
  const {
    report,
    isLoadingData,
    isExporting,
    selectedTahun,
    setSelectedTahun,
    activeTahun,
    periodeOptions,
    isLoadingPeriodes,
    selectedKategori,
    setSelectedKategori,
    progressStage,
    setProgressStage,
    sortBy,
    setSortBy,
    searchInput,
    setSearchInput,
    hasActiveFilters,
    activeOpdDetail,
    openOpdDetail,
    closeOpdDetail,
    handleResetFilters,
    handleRefresh,
    handleExportExcel,
  } = useProgresOpd()

  return (
    <>
      <Header fixed className='print:hidden'>
        <Search className='me-auto' />
        <NavbarStatus />
        <ThemeSwitch />
        <ConfigDrawer />
        <ProfileDropdown />
      </Header>

      <Main fluid className='flex flex-1 flex-col gap-5 sm:gap-6'>
        <ProgresOpdHeader
          canExport={Boolean(report?.permissions.can_export)}
          isLoadingData={isLoadingData}
          isExporting={isExporting}
          onRefresh={() => void handleRefresh()}
          onExportExcel={() => void handleExportExcel()}
        />

        <PeriodeStatusBanner className='print:hidden' />

        {report && <ProgresOpdKpiCards summary={report.summary} />}

        <ProgresOpdFilterBar
          selectedTahun={selectedTahun}
          activeTahun={activeTahun}
          onSelectTahun={setSelectedTahun}
          periodeOptions={periodeOptions}
          isLoadingPeriodes={isLoadingPeriodes}
          selectedKategori={selectedKategori}
          onChangeKategori={setSelectedKategori}
          kategoriOptions={report?.meta.kategori_options ?? []}
          progressStage={progressStage}
          onChangeProgressStage={setProgressStage}
          sortBy={sortBy}
          onChangeSortBy={setSortBy}
          searchInput={searchInput}
          onChangeSearchInput={setSearchInput}
          hasActiveFilters={hasActiveFilters}
          onResetFilters={handleResetFilters}
        />

        {isLoadingData && !report ? (
          <div className='flex flex-col items-center justify-center py-20 text-muted-foreground gap-3'>
            <Loader2 className='h-8 w-8 animate-spin text-primary' />
            <p className='text-xs font-medium'>
              Menghitung progres pengerjaan 11 form SPIP seluruh OPD...
            </p>
          </div>
        ) : report ? (
          <ProgresOpdTable
            items={report.items}
            onSelectOpd={openOpdDetail}
          />
        ) : (
          <div className='rounded-xl border border-dashed border-border/80 bg-muted/20 p-12 text-center text-xs text-muted-foreground'>
            Data progres pengerjaan OPD belum tersedia untuk periode ini.
          </div>
        )}

        <ProgresOpdDetailSheet
          item={activeOpdDetail}
          onClose={closeOpdDetail}
        />
      </Main>
    </>
  )
}
