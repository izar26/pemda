import { AlertTriangle, Loader2, RefreshCw, RotateCcw, Save } from 'lucide-react'
import { ConfigDrawer } from '@/components/config-drawer'
import { Header } from '@/components/layout/header'
import { Main } from '@/components/layout/main'
import { NavbarStatus } from '@/components/layout/navbar-status'
import { PeriodeStatusBanner } from '@/components/periode-status-banner'
import { ProfileDropdown } from '@/components/profile-dropdown'
import { Search } from '@/components/search'
import { ThemeSwitch } from '@/components/theme-switch'
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { LaporanIkuDetailSheet } from './components/laporan-iku-detail-sheet'
import { LaporanIkuFilterBar } from './components/laporan-iku-filter-bar'
import { LaporanIkuHeader } from './components/laporan-iku-header'
import { LaporanIkuKpiCards } from './components/laporan-iku-kpi-cards'
import { LaporanIkuTable } from './components/laporan-iku-table'
import { LaporanIkuToolbar } from './components/laporan-iku-toolbar'
import { useLaporanIku } from './hooks/use-laporan-iku'

export function LaporanIkuFeature() {
  const {
    isOpdLocked,
    isScopedAuditor,
    isAllOpd,
    effectiveOpdId,
    setSelectedOpdId,
    selectedOpdName,
    opdOptions,
    actualOpdCount,
    isLoadingOpds,
    triwulan,
    setTriwulan,
    activeTahun,
    resolvedTahun,
    setSelectedTahun,
    periodeOptions,
    isLoadingPeriodes,
    serverData,
    isLoadingData,
    canEdit,
    canExport,
    draftPenanggungJawab,
    draftRows,
    filteredRows,
    filterCounts,
    viewMode,
    setViewMode,
    searchQuery,
    setSearchQuery,
    statusFilter,
    setStatusFilter,
    resetFilters,
    activeDetailId,
    activeDetailRow,
    activeDetailIndex,
    detailTotalRows,
    openDetail,
    closeDetail,
    goPrevDetail,
    goNextDetail,
    pendingSwitch,
    confirmSwitchDiscard,
    confirmSwitchSaveAndContinue,
    cancelPendingSwitch,
    handleResetChanges,
    liveSummary,
    isDirty,
    isSaving,
    isExporting,
    updateRowField,
    handleSelectRisk,
    handleChangeKeterjadian,
    handleSave,
    handleRefresh,
    handleExportExcel,
  } = useLaporanIku()

  return (
    <>
      <Header fixed className='print:hidden'>
        <Search className='me-auto' />
        <NavbarStatus />
        <ThemeSwitch />
        <ConfigDrawer />
        <ProfileDropdown />
      </Header>

      <Main fluid className='flex flex-1 flex-col gap-5 sm:gap-6 print:p-0 print:m-0'>
        <LaporanIkuHeader
          canEdit={canEdit}
          canExport={canExport}
          isDirty={isDirty}
          isLoadingData={isLoadingData}
          isSaving={isSaving}
          isExporting={isExporting}
          onRefresh={handleRefresh}
          onSave={() => void handleSave()}
          onExportExcel={handleExportExcel}
        />

        <PeriodeStatusBanner className='print:hidden' />

        <LaporanIkuFilterBar
          effectiveOpdId={effectiveOpdId}
          onSelectOpdId={setSelectedOpdId}
          opdOptions={opdOptions}
          actualOpdCount={actualOpdCount}
          isLoadingOpds={isLoadingOpds}
          isOpdLocked={isOpdLocked}
          isScopedAuditor={isScopedAuditor}
          triwulan={triwulan}
          onSelectTriwulan={setTriwulan}
          penanggungJawab={draftPenanggungJawab}
          penanggungJawabNip={serverData?.penanggung_jawab_nip}
          activeTahun={activeTahun}
          selectedTahun={resolvedTahun}
          onSelectTahun={setSelectedTahun}
          periodeOptions={periodeOptions}
          isLoadingPeriodes={isLoadingPeriodes}
        />

        {isLoadingData ? (
          <div className='p-16 text-center space-y-3'>
            <RefreshCw className='h-8 w-8 animate-spin mx-auto text-primary' />
            <p className='text-xs font-medium text-muted-foreground'>
              Memuat Laporan IKU untuk {selectedOpdName}...
            </p>
          </div>
        ) : isScopedAuditor && !isLoadingOpds && opdOptions.length === 0 ? (
          <div className='p-12 text-center border rounded-lg bg-card text-card-foreground shadow-xs my-4 space-y-2'>
            <p className='text-sm font-semibold text-foreground'>
              Belum Ada Penugasan OPD Binaan
            </p>
            <p className='text-xs text-muted-foreground max-w-md mx-auto'>
              Akun Evaluator Anda belum memiliki penugasan Perangkat Daerah (OPD) aktif dari Inspektorat.
              Silakan hubungi administrator Inspektorat untuk menambahkan penugasan pembinaan OPD Anda.
            </p>
          </div>
        ) : (
          <div className='space-y-4 pb-16 print:pb-0'>
            <LaporanIkuKpiCards summary={liveSummary} />

            {draftRows.length > 0 && (
              <LaporanIkuToolbar
                searchQuery={searchQuery}
                onSearchChange={setSearchQuery}
                statusFilter={statusFilter}
                onStatusFilterChange={setStatusFilter}
                viewMode={viewMode}
                onViewModeChange={setViewMode}
                counts={filterCounts}
              />
            )}

            <LaporanIkuTable
              opdNama={serverData?.opd?.nama || selectedOpdName}
              isAllOpd={isAllOpd}
              periodeNama={
                serverData?.periode
                  ? `${serverData.periode.nama} (${serverData.periode.tahun})`
                  : String(resolvedTahun || '-')
              }
              triwulanLabel={
                serverData?.triwulan_label || `Triwulan ${triwulan}`
              }
              penanggungJawab={draftPenanggungJawab}
              penanggungJawabNip={serverData?.penanggung_jawab_nip}
              hasForm2B={Boolean(serverData?.has_form_2b)}
              canEdit={canEdit}
              viewMode={viewMode}
              rows={filteredRows}
              allRows={draftRows}
              activeDetailId={activeDetailId}
              riskOptions={serverData?.risk_options || []}
              onOpenDetail={openDetail}
              onResetFilters={resetFilters}
              onUpdateField={updateRowField}
              onSelectRisk={handleSelectRisk}
              onChangeKeterjadian={handleChangeKeterjadian}
            />
          </div>
        )}

        {/* Sticky Floating Save Bar when dirty */}
        {canEdit && isDirty && (
          <div className='sticky bottom-4 z-30 print:hidden mx-auto w-full max-w-2xl rounded-xl border border-amber-500/40 bg-background/95 px-4 py-3 shadow-lg backdrop-blur-md flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3'>
            <div className='flex items-center gap-2.5 text-xs'>
              <AlertTriangle className='h-4 w-4 text-amber-500 shrink-0' />
              <div>
                <p className='font-semibold text-foreground'>
                  Perubahan Belum Disimpan
                </p>
                <p className='text-[11px] text-muted-foreground'>
                  Simpan perubahan agar data triwulan {triwulan} tercatat.
                </p>
              </div>
            </div>
            <div className='flex items-center gap-2 shrink-0 justify-end'>
              <Button
                type='button'
                variant='outline'
                size='sm'
                className='h-8 text-xs gap-1.5'
                disabled={isSaving}
                onClick={handleResetChanges}
              >
                <RotateCcw className='h-3.5 w-3.5' />
                Batalkan
              </Button>
              <Button
                type='button'
                size='sm'
                className='h-8 text-xs gap-1.5 font-semibold'
                disabled={isSaving}
                onClick={() => void handleSave()}
              >
                {isSaving ? (
                  <Loader2 className='h-3.5 w-3.5 animate-spin' />
                ) : (
                  <Save className='h-3.5 w-3.5' />
                )}
                Simpan Perubahan
              </Button>
            </div>
          </div>
        )}
      </Main>

      <LaporanIkuDetailSheet
        open={Boolean(activeDetailRow)}
        row={activeDetailRow}
        rowPosition={activeDetailIndex >= 0 ? activeDetailIndex + 1 : 0}
        totalRows={detailTotalRows}
        hasPrev={activeDetailIndex > 0}
        hasNext={
          activeDetailIndex >= 0 && activeDetailIndex < detailTotalRows - 1
        }
        canEdit={canEdit}
        isDirty={isDirty}
        isSaving={isSaving}
        riskOptions={serverData?.risk_options || []}
        onClose={closeDetail}
        onPrev={goPrevDetail}
        onNext={goNextDetail}
        onSave={() => void handleSave()}
        onUpdateField={updateRowField}
        onSelectRisk={handleSelectRisk}
        onChangeKeterjadian={handleChangeKeterjadian}
      />

      <AlertDialog
        open={Boolean(pendingSwitch)}
        onOpenChange={(open) => !open && cancelPendingSwitch()}
      >
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Perubahan Belum Disimpan</AlertDialogTitle>
            <AlertDialogDescription>
              Anda memiliki pengisian yang belum disimpan pada{' '}
              {pendingSwitch?.type === 'triwulan'
                ? `Triwulan ${triwulan}`
                : pendingSwitch?.type === 'tahun'
                  ? `Tahun ${resolvedTahun ?? ''}`
                  : selectedOpdName}
              . Simpan perubahan terlebih dahulu sebelum berpindah?
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter className='gap-2 sm:gap-2'>
            <AlertDialogCancel onClick={cancelPendingSwitch} disabled={isSaving}>
              Batal
            </AlertDialogCancel>
            <Button
              type='button'
              variant='destructive'
              disabled={isSaving}
              onClick={confirmSwitchDiscard}
            >
              Abaikan &amp; Pindah
            </Button>
            <AlertDialogAction
              disabled={isSaving}
              onClick={(e) => {
                e.preventDefault()
                void confirmSwitchSaveAndContinue()
              }}
            >
              {isSaving ? 'Menyimpan...' : 'Simpan & Pindah'}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  )
}

export default LaporanIkuFeature
