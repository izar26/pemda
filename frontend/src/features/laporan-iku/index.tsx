import { RefreshCw } from 'lucide-react'
import { ConfigDrawer } from '@/components/config-drawer'
import { Header } from '@/components/layout/header'
import { Main } from '@/components/layout/main'
import { NavbarStatus } from '@/components/layout/navbar-status'
import { ProfileDropdown } from '@/components/profile-dropdown'
import { Search } from '@/components/search'
import { ThemeSwitch } from '@/components/theme-switch'
import { LaporanIkuFilterBar } from './components/laporan-iku-filter-bar'
import { LaporanIkuHeader } from './components/laporan-iku-header'
import { LaporanIkuKpiCards } from './components/laporan-iku-kpi-cards'
import { LaporanIkuTable } from './components/laporan-iku-table'
import { useLaporanIku } from './hooks/use-laporan-iku'

export function LaporanIkuFeature() {
  const {
    isOpdLocked,
    isScopedAuditor,
    effectiveOpdId,
    setSelectedOpdId,
    selectedOpdName,
    opdOptions,
    isLoadingOpds,
    triwulan,
    setTriwulan,
    resolvedTahun,
    serverData,
    isLoadingData,
    canEdit,
    canExport,
    draftPenanggungJawab,
    draftRows,
    liveSummary,
    isDirty,
    isSaving,
    isExporting,
    handleChangePenanggungJawab,
    updateRowField,
    handleSelectRisk,
    handleChangeKeterjadian,
    handleSave,
    handleRefresh,
    handlePrint,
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
          onSave={handleSave}
          onPrint={handlePrint}
          onExportExcel={handleExportExcel}
        />

        <LaporanIkuFilterBar
          effectiveOpdId={effectiveOpdId}
          onSelectOpdId={setSelectedOpdId}
          opdOptions={opdOptions}
          isLoadingOpds={isLoadingOpds}
          isOpdLocked={isOpdLocked}
          isScopedAuditor={isScopedAuditor}
          triwulan={triwulan}
          onSelectTriwulan={setTriwulan}
          periodeNama={serverData?.periode?.nama}
          tahunAktif={serverData?.periode?.tahun ?? resolvedTahun}
          penanggungJawab={draftPenanggungJawab}
          onChangePenanggungJawab={handleChangePenanggungJawab}
          canEdit={canEdit}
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
          <div className='space-y-4 pb-12 print:pb-0'>
            <LaporanIkuKpiCards summary={liveSummary} />

            <LaporanIkuTable
              opdNama={serverData?.opd?.nama || selectedOpdName}
              periodeNama={
                serverData?.periode
                  ? `${serverData.periode.nama} (${serverData.periode.tahun})`
                  : String(resolvedTahun || '-')
              }
              triwulanLabel={
                serverData?.triwulan_label || `Triwulan ${triwulan}`
              }
              penanggungJawab={draftPenanggungJawab}
              hasForm2B={Boolean(serverData?.has_form_2b)}
              canEdit={canEdit}
              rows={draftRows}
              riskOptions={serverData?.risk_options || []}
              onUpdateField={updateRowField}
              onSelectRisk={handleSelectRisk}
              onChangeKeterjadian={handleChangeKeterjadian}
            />
          </div>
        )}
      </Main>
    </>
  )
}

export default LaporanIkuFeature
