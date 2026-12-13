import { useEffect, useMemo, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { toast } from 'sonner'
import { usePeriodeOptions } from '@/hooks/use-periode-status'
import { progresOpdService } from '@/services/progres-opd-service'
import type {
  ProgresOpdItem,
  ProgresOpdQueryParams,
  ProgresOpdSortOption,
  ProgresOpdStageFilter,
} from '@/types/progres-opd'

export function useProgresOpd() {
  const [selectedTahun, setSelectedTahun] = useState<number | undefined>(
    undefined
  )
  const [selectedKategori, setSelectedKategori] = useState<string>('all')
  const [progressStage, setProgressStage] =
    useState<ProgresOpdStageFilter>('all')
  const [sortBy, setSortBy] = useState<ProgresOpdSortOption>('opd_order')
  const [searchInput, setSearchInput] = useState<string>('')
  const [debouncedSearch, setDebouncedSearch] = useState<string>('')
  const [isExporting, setIsExporting] = useState(false)
  const [activeOpdId, setActiveOpdId] = useState<string | null>(null)

  useEffect(() => {
    const timer = window.setTimeout(() => {
      setDebouncedSearch(searchInput.trim())
    }, 300)
    return () => window.clearTimeout(timer)
  }, [searchInput])

  const queryParams = useMemo<ProgresOpdQueryParams>(() => {
    const params: ProgresOpdQueryParams = {}
    if (selectedTahun !== undefined) {
      params.tahun = selectedTahun
    }
    if (selectedKategori !== 'all' && selectedKategori !== '') {
      params.kategori = selectedKategori
    }
    if (progressStage !== 'all') {
      params.progress_stage = progressStage
    }
    if (sortBy !== 'opd_order') {
      params.sort_by = sortBy
    }
    if (debouncedSearch !== '') {
      params.search = debouncedSearch
    }
    return params
  }, [selectedTahun, selectedKategori, progressStage, sortBy, debouncedSearch])

  const {
    data: report,
    isLoading: isLoadingData,
    isFetching,
    refetch,
  } = useQuery({
    queryKey: ['progres-opd', queryParams],
    queryFn: () => progresOpdService.getReport(queryParams),
    staleTime: 30 * 1000,
  })

  const { periodeOptions, isLoading: isLoadingPeriodes } = usePeriodeOptions(
    report?.meta.available_periodes
  )
  const activeTahun =
    periodeOptions.find((p) => p.status === 'aktif')?.tahun_penilaian ??
    report?.meta.periode.tahun_penilaian
  const resolvedTahun = selectedTahun ?? report?.meta.periode.tahun_penilaian

  const activeOpdDetail: ProgresOpdItem | null = activeOpdId
    ? (report?.items.find((item) => item.opd_id === activeOpdId) ?? null)
    : null

  const hasActiveFilters = Boolean(
    selectedKategori !== 'all' ||
      progressStage !== 'all' ||
      sortBy !== 'opd_order' ||
      searchInput.trim() !== ''
  )

  const handleResetFilters = () => {
    setSelectedKategori('all')
    setProgressStage('all')
    setSortBy('opd_order')
    setSearchInput('')
    setDebouncedSearch('')
  }

  const handleRefresh = async () => {
    await refetch()
    toast.success('Data Progres Pengerjaan OPD berhasil disegarkan.')
  }

  const handleExportExcel = async () => {
    if (isExporting) return
    setIsExporting(true)
    try {
      const tahunSuffix = resolvedTahun ?? 'Pemda'
      await progresOpdService.exportExcel(
        queryParams,
        `Progres_Pengerjaan_OPD_${tahunSuffix}`
      )
    } finally {
      setIsExporting(false)
    }
  }

  return {
    report,
    isLoadingData: isLoadingData || isFetching,
    isExporting,
    selectedTahun: resolvedTahun,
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
    openOpdDetail: (opdId: string) => setActiveOpdId(opdId),
    closeOpdDetail: () => setActiveOpdId(null),
    handleResetFilters,
    handleRefresh,
    handleExportExcel,
  }
}
