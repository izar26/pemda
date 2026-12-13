import { useEffect, useMemo, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { usePeriodeStatus } from '@/hooks/use-periode-status'
import { laporanIkuService } from '@/services/laporan-iku-service'
import type {
  KeterjadianRisikoValue,
  LaporanIkuData,
  LaporanIkuItemRow,
} from '@/types/laporan-iku'
import type {
  LaporanIkuStatusFilter,
  LaporanIkuViewMode,
} from '../components/laporan-iku-toolbar'
import {
  applySelectedRiskOptionToRow,
  computeFilterCounts,
  computeLiveSummary,
  computeRowCapaian,
  filterLaporanIkuRows,
} from './laporan-iku-calculations'
import { useLaporanIkuScope } from './use-laporan-iku-scope'

export function useLaporanIku() {
  const queryClient = useQueryClient()
  const scope = useLaporanIkuScope()
  const [isSaving, setIsSaving] = useState(false)
  const [isExporting, setIsExporting] = useState(false)

  const queryKey = useMemo(
    () => [
      'laporan-iku',
      scope.effectiveOpdId,
      scope.resolvedTahun,
      scope.triwulan,
    ],
    [scope.effectiveOpdId, scope.resolvedTahun, scope.triwulan]
  )

  const {
    data: serverData,
    isLoading: isLoadingData,
    refetch,
  } = useQuery({
    queryKey,
    queryFn: () =>
      laporanIkuService.getLaporan({
        opd_id: scope.effectiveOpdId || undefined,
        tahun: scope.resolvedTahun || undefined,
        triwulan: scope.triwulan,
      }),
    enabled: Boolean(scope.effectiveOpdId),
    staleTime: 60 * 1000,
  })

  const [draftPenanggungJawab, setDraftPenanggungJawab] = useState('')
  const [draftRows, setDraftRows] = useState<LaporanIkuItemRow[]>([])
  const [isDirty, setIsDirty] = useState(false)
  const [viewMode, setViewMode] = useState<LaporanIkuViewMode>('compact')
  const [searchQuery, setSearchQuery] = useState('')
  const [statusFilter, setStatusFilter] =
    useState<LaporanIkuStatusFilter>('all')
  const [activeDetailId, setActiveDetailId] = useState<string | null>(null)
  const [prevServerData, setPrevServerData] =
    useState<typeof serverData>(undefined)

  if (serverData !== prevServerData) {
    setPrevServerData(serverData)
    if (!serverData) {
      setDraftPenanggungJawab('')
      setDraftRows([])
      setIsDirty(false)
      setActiveDetailId(null)
    } else {
      setDraftPenanggungJawab(serverData.penanggung_jawab || '')
      setDraftRows(serverData.items || [])
      setIsDirty(false)
    }
  }

  const { isExpired: isActivePeriodeExpired } = usePeriodeStatus(
    scope.activePeriode
  )
  const isSelectedExpired =
    serverData?.periode?.is_kadaluarsa ??
    (scope.activeTahun &&
    scope.resolvedTahun &&
    scope.resolvedTahun !== scope.activeTahun
      ? true
      : isActivePeriodeExpired)
  const canEdit =
    !scope.isAllOpd &&
    Boolean(serverData?.permissions?.can_edit) &&
    !isSelectedExpired
  const canExport = Boolean(serverData?.permissions?.can_export ?? true)

  useEffect(() => {
    if (!canEdit || !isDirty) return
    const onBeforeUnload = (event: BeforeUnloadEvent) => {
      event.preventDefault()
      event.returnValue = ''
    }
    window.addEventListener('beforeunload', onBeforeUnload)
    return () => window.removeEventListener('beforeunload', onBeforeUnload)
  }, [canEdit, isDirty])

  const filterCounts = useMemo(
    () => computeFilterCounts(draftRows),
    [draftRows]
  )

  const filteredRows = useMemo(
    () => filterLaporanIkuRows(draftRows, searchQuery, statusFilter),
    [draftRows, searchQuery, statusFilter]
  )

  const liveSummary = useMemo(
    () => computeLiveSummary(draftRows),
    [draftRows]
  )

  const detailScopeRows = useMemo(() => {
    if (
      activeDetailId &&
      filteredRows.some((r) => r.indikator_penilaian_id === activeDetailId)
    ) {
      return filteredRows
    }
    return draftRows
  }, [activeDetailId, filteredRows, draftRows])

  const activeDetailIndex = useMemo(() => {
    if (!activeDetailId) return -1
    return detailScopeRows.findIndex(
      (r) => r.indikator_penilaian_id === activeDetailId
    )
  }, [activeDetailId, detailScopeRows])

  const activeDetailRow =
    activeDetailIndex >= 0 ? detailScopeRows[activeDetailIndex] : null

  function openDetail(indikatorId: string) {
    setActiveDetailId(indikatorId)
  }

  function closeDetail() {
    setActiveDetailId(null)
  }

  function goPrevDetail() {
    if (activeDetailIndex > 0) {
      setActiveDetailId(
        detailScopeRows[activeDetailIndex - 1].indikator_penilaian_id
      )
    }
  }

  function goNextDetail() {
    if (
      activeDetailIndex >= 0 &&
      activeDetailIndex < detailScopeRows.length - 1
    ) {
      setActiveDetailId(
        detailScopeRows[activeDetailIndex + 1].indikator_penilaian_id
      )
    }
  }

  function resetFilters() {
    setSearchQuery('')
    setStatusFilter('all')
  }

  function handleResetChanges() {
    if (!serverData) return
    setDraftPenanggungJawab(serverData.penanggung_jawab || '')
    setDraftRows(serverData.items || [])
    setIsDirty(false)
    toast.info('Perubahan dikembalikan ke data tersimpan terakhir.')
  }

  function requestSelectOpdId(nextOpdId: string) {
    if (nextOpdId === scope.effectiveOpdId) return
    if (canEdit && isDirty) {
      scope.setPendingSwitch({ type: 'opd', value: nextOpdId })
      return
    }
    setActiveDetailId(null)
    scope.setSelectedOpdId(nextOpdId)
  }

  function requestSelectTriwulan(nextTriwulan: number) {
    if (nextTriwulan === scope.triwulan) return
    if (canEdit && isDirty) {
      scope.setPendingSwitch({ type: 'triwulan', value: nextTriwulan })
      return
    }
    setActiveDetailId(null)
    scope.setTriwulan(nextTriwulan)
  }

  function requestSelectTahun(nextTahun: number) {
    if (nextTahun === scope.resolvedTahun) return
    if (canEdit && isDirty) {
      scope.setPendingSwitch({ type: 'tahun', value: nextTahun })
      return
    }
    setActiveDetailId(null)
    scope.setSelectedTahun(nextTahun)
  }

  function cancelPendingSwitch() {
    scope.setPendingSwitch(null)
  }

  function confirmSwitchDiscard() {
    if (!scope.pendingSwitch) return
    const target = scope.pendingSwitch
    scope.setPendingSwitch(null)
    setIsDirty(false)
    setActiveDetailId(null)
    scope.applyContextSwitch(target)
  }

  function updateRowField<K extends keyof LaporanIkuItemRow>(
    indikatorId: string,
    field: K,
    value: LaporanIkuItemRow[K]
  ) {
    setDraftRows((prev) =>
      prev.map((row) => {
        if (row.indikator_penilaian_id !== indikatorId) return row
        const updated = { ...row, [field]: value }

        if (field === 'realisasi') {
          const calc = computeRowCapaian(
            row.target,
            typeof value === 'string' ? value : null,
            row.capaian_persen,
            row.has_capaian,
            null
          )
          updated.capaian_persen = calc.capaian_persen
          updated.has_capaian = calc.has_capaian
          updated.status_capaian = calc.status_capaian
        }

        if (field === 'keterjadian_risiko') {
          updated.keterjadian_source = null
        }

        return updated
      })
    )
    setIsDirty(true)
  }

  function handleSelectRisk(indikatorId: string, riskKey: string) {
    const riskOptions = serverData?.risk_options || []
    const matched = riskOptions.find((opt) => opt.key === riskKey)

    setDraftRows((prev) =>
      prev.map((row) =>
        row.indikator_penilaian_id === indikatorId
          ? applySelectedRiskOptionToRow(row, matched)
          : row
      )
    )
    setIsDirty(true)
  }

  function handleChangeKeterjadian(
    indikatorId: string,
    value: KeterjadianRisikoValue | ''
  ) {
    updateRowField(
      indikatorId,
      'keterjadian_risiko',
      value === '' ? null : value
    )
  }

  async function handleSave(): Promise<boolean> {
    if (!scope.effectiveOpdId || !canEdit) return false
    setIsSaving(true)
    try {
      const response = await laporanIkuService.saveLaporan({
        opd_id: scope.effectiveOpdId,
        tahun: scope.resolvedTahun,
        triwulan: scope.triwulan,
        penanggung_jawab: draftPenanggungJawab.trim() || null,
        items: draftRows.map((row) => ({
          indikator_penilaian_id: row.indikator_penilaian_id,
          realisasi: row.realisasi?.trim() || null,
          capaian_persen: row.has_capaian ? row.capaian_persen : null,
          status_capaian:
            row.status_capaian === 'Tercapai' ||
            row.status_capaian === 'Belum Tercapai'
              ? row.status_capaian
              : null,
          hambatan: row.hambatan?.trim() || null,
          risk_source_type: row.risk_source_type,
          risk_item_id: row.risk_item_id,
          risiko_teridentifikasi: row.risiko_teridentifikasi?.trim() || null,
          keterjadian_risiko: row.keterjadian_risiko,
          uraian_keterjadian: row.uraian_keterjadian?.trim() || null,
          dampak_iku: row.dampak_iku?.trim() || null,
          pengendalian_dilaksanakan:
            row.pengendalian_dilaksanakan?.trim() || null,
          rencana_tindak_lanjut: row.rencana_tindak_lanjut?.trim() || null,
          pic_batas_waktu: row.pic_batas_waktu?.trim() || null,
        })),
      })

      queryClient.setQueryData<LaporanIkuData>(queryKey, response.data)
      await queryClient.invalidateQueries({ queryKey: ['laporan-iku'] })
      setIsDirty(false)
      toast.success(response.message || 'Laporan IKU berhasil disimpan.')
      return true
    } catch (error: unknown) {
      if (isAxiosError(error) && error.response?.data?.message) {
        toast.error(error.response.data.message)
      } else {
        toast.error('Gagal menyimpan data Laporan IKU.')
      }
      return false
    } finally {
      setIsSaving(false)
    }
  }

  async function confirmSwitchSaveAndContinue() {
    if (!scope.pendingSwitch) return
    const target = scope.pendingSwitch
    const saved = await handleSave()
    if (!saved) return
    scope.setPendingSwitch(null)
    setActiveDetailId(null)
    scope.applyContextSwitch(target)
  }

  function handleRefresh() {
    refetch()
  }

  async function handleExportExcel() {
    if (!scope.effectiveOpdId) {
      toast.error('Silakan pilih Perangkat Daerah terlebih dahulu.')
      return
    }
    setIsExporting(true)
    try {
      await laporanIkuService.exportExcel(
        {
          opd_id: scope.effectiveOpdId,
          tahun: scope.resolvedTahun,
          triwulan: scope.triwulan,
        },
        `Laporan_IKU_${scope.selectedOpdName.replace(/\s+/g, '_')}_TW${scope.triwulan}`
      )
    } catch (error: unknown) {
      if (isAxiosError(error) && error.response?.status === 403) {
        toast.error('Anda tidak memiliki izin untuk mengekspor Laporan IKU.')
      }
    } finally {
      setIsExporting(false)
    }
  }

  return {
    isOpdLocked: scope.isOpdLocked,
    isScopedAuditor: scope.isScopedAuditor,
    isAllOpd: scope.isAllOpd || Boolean(serverData?.is_all_opd),
    effectiveOpdId: scope.effectiveOpdId,
    setSelectedOpdId: requestSelectOpdId,
    selectedOpdName: scope.selectedOpdName,
    opdOptions: scope.opdOptions,
    actualOpdCount: scope.actualOpdCount,
    isLoadingOpds: scope.isLoadingOpds,
    triwulan: scope.triwulan,
    setTriwulan: requestSelectTriwulan,
    activeTahun: scope.activeTahun,
    resolvedTahun: scope.resolvedTahun ?? serverData?.periode?.tahun,
    setSelectedTahun: requestSelectTahun,
    periodeOptions: scope.resolvePeriodeOptions(serverData?.available_periodes),
    isLoadingPeriodes: scope.isLoadingPeriodes,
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
    detailTotalRows: detailScopeRows.length,
    openDetail,
    closeDetail,
    goPrevDetail,
    goNextDetail,
    pendingSwitch: scope.pendingSwitch,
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
  }
}
