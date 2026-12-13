import { useEffect, useMemo, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { toast } from 'sonner'
import { usePeriodeOptions } from '@/hooks/use-periode-status'
import { laporanRisikoPemdaService } from '@/services/laporan-risiko-pemda-service'
import { opdService } from '@/services/opd-service'
import type {
  LaporanRisikoPemdaAuditFilter,
  LaporanRisikoPemdaQueryParams,
} from '@/types/laporan-risiko-pemda'

export function useLaporanRisikoPemda() {
  const [selectedTahun, setSelectedTahun] = useState<number | undefined>(
    undefined
  )
  const [selectedOpdId, setSelectedOpdId] = useState<string>('all')
  const [auditStatus, setAuditStatus] =
    useState<LaporanRisikoPemdaAuditFilter>('all')
  const [kategoriRisiko, setKategoriRisiko] = useState<string>('all')
  const [searchInput, setSearchInput] = useState<string>('')
  const [debouncedSearch, setDebouncedSearch] = useState<string>('')
  const [isExporting, setIsExporting] = useState(false)

  useEffect(() => {
    const timer = window.setTimeout(() => {
      setDebouncedSearch(searchInput.trim())
    }, 300)
    return () => window.clearTimeout(timer)
  }, [searchInput])

  const queryParams = useMemo<LaporanRisikoPemdaQueryParams>(() => {
    const params: LaporanRisikoPemdaQueryParams = {}
    if (selectedTahun !== undefined) {
      params.tahun = selectedTahun
    }
    if (selectedOpdId !== 'all' && selectedOpdId !== '') {
      params.opd_id = selectedOpdId
    }
    if (auditStatus === 'approved') {
      params.audit_status = 'approved'
    }
    if (kategoriRisiko !== 'all' && kategoriRisiko !== '') {
      params.kategori_risiko = kategoriRisiko
    }
    if (debouncedSearch !== '') {
      params.search = debouncedSearch
    }
    return params
  }, [selectedTahun, selectedOpdId, auditStatus, kategoriRisiko, debouncedSearch])

  const { data: opdListResp, isLoading: isLoadingOpds } = useQuery({
    queryKey: ['opds', 'all-for-laporan-risiko-pemda'],
    queryFn: () => opdService.getOpds({ all: true }),
    staleTime: 5 * 60 * 1000,
  })

  const opdOptions = useMemo(() => {
    const base = [{ value: 'all', label: 'Semua Perangkat Daerah (OPD)' }]
    if (!Array.isArray(opdListResp)) return base
    return [
      ...base,
      ...opdListResp.map((opd) => ({
        value: String(opd.id),
        label: opd.nama,
      })),
    ]
  }, [opdListResp])

  const {
    data: report,
    isLoading: isLoadingData,
    isFetching,
    refetch,
  } = useQuery({
    queryKey: ['laporan-risiko-pemda', queryParams],
    queryFn: () => laporanRisikoPemdaService.getReport(queryParams),
    staleTime: 30 * 1000,
  })

  const { periodeOptions, isLoading: isLoadingPeriodes } = usePeriodeOptions(
    report?.meta.available_periodes
  )
  const activeTahun =
    periodeOptions.find((p) => p.status === 'aktif')?.tahun_penilaian ??
    report?.meta.periode.tahun_penilaian
  const resolvedTahun = selectedTahun ?? report?.meta.periode.tahun_penilaian

  const hasActiveFilters = Boolean(
    selectedOpdId !== 'all' ||
      auditStatus !== 'all' ||
      kategoriRisiko !== 'all' ||
      searchInput.trim() !== ''
  )

  const handleResetFilters = () => {
    setSelectedOpdId('all')
    setAuditStatus('all')
    setKategoriRisiko('all')
    setSearchInput('')
    setDebouncedSearch('')
  }

  const handleRefresh = async () => {
    await refetch()
    toast.success('Data Laporan Risiko Seluruh OPD berhasil disegarkan.')
  }

  const handlePrint = () => {
    window.print()
  }

  const handleExportExcel = async () => {
    if (isExporting) return
    setIsExporting(true)
    try {
      const tahunSuffix = resolvedTahun ?? 'Pemda'
      await laporanRisikoPemdaService.exportExcel(
        queryParams,
        `Laporan_Risiko_Seluruh_OPD_${tahunSuffix}`
      )
    } finally {
      setIsExporting(false)
    }
  }

  return {
    report,
    isLoadingData: isLoadingData || isFetching,
    isLoadingOpds,
    isExporting,
    selectedTahun: resolvedTahun,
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
  }
}
