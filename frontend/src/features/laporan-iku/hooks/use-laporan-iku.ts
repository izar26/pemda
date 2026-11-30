import { useEffect, useMemo, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { useAuthStore } from '@/stores/auth-store'
import { opdService } from '@/services/opd-service'
import { perencanaanService } from '@/services/perencanaan-service'
import { laporanIkuService } from '@/services/laporan-iku-service'
import type {
  KeterjadianRisikoValue,
  LaporanIkuData,
  LaporanIkuItemRow,
  LaporanIkuSummary,
} from '@/types/laporan-iku'
import type {
  LaporanIkuFilterCounts,
  LaporanIkuStatusFilter,
  LaporanIkuViewMode,
} from '../components/laporan-iku-toolbar'

type PendingContextSwitch =
  | { type: 'opd'; value: string }
  | { type: 'triwulan'; value: number }
  | null

const LEADERSHIP_TITLES = [
  'Bupati',
  'Wakil Bupati',
  'Sekda',
  'Sekretaris Daerah',
  'Pimpinan Daerah',
]

function parseNumericValue(value: string | null | undefined): number | null {
  if (!value) return null
  let clean = value.replace(/[%\s]/g, '').trim()
  if (!clean) return null

  if (clean.includes(',') && clean.includes('.')) {
    const lastComma = clean.lastIndexOf(',')
    const lastDot = clean.lastIndexOf('.')
    if (lastComma > lastDot) {
      clean = clean.replace(/\./g, '').replace(',', '.')
    } else {
      clean = clean.replace(/,/g, '')
    }
  } else if (clean.includes(',')) {
    clean = /^-?\d+,\d{1,2}$/.test(clean)
      ? clean.replace(',', '.')
      : clean.replace(/,/g, '')
  }

  const parsed = Number(clean)
  return Number.isFinite(parsed) ? parsed : null
}

function computeRowCapaian(
  target: string | null,
  realisasi: string | null,
  fallbackPersen: number,
  fallbackHasCapaian: boolean,
  fallbackStatus: string | null
): { capaian_persen: number; has_capaian: boolean; status_capaian: string | null } {
  const targetNum = parseNumericValue(target)
  const realisasiNum = parseNumericValue(realisasi)

  if (targetNum !== null && realisasiNum !== null) {
    const capaian =
      targetNum > 0
        ? Math.round((realisasiNum / targetNum) * 10000) / 100
        : 0
    return {
      capaian_persen: capaian,
      has_capaian: true,
      status_capaian: capaian >= 100 ? 'Tercapai' : 'Belum Tercapai',
    }
  }

  if (realisasi && realisasi.trim() !== '' && fallbackHasCapaian) {
    return {
      capaian_persen: fallbackPersen,
      has_capaian: true,
      status_capaian: fallbackPersen >= 100 ? 'Tercapai' : 'Belum Tercapai',
    }
  }

  return {
    capaian_persen: 0,
    has_capaian: false,
    status_capaian: fallbackStatus,
  }
}

export function useLaporanIku() {
  const queryClient = useQueryClient()
  const user = useAuthStore((s) => s.auth.user)
  const userRoles = useMemo(() => {
    if (Array.isArray(user?.roles)) return user.roles
    if (user?.role) return [user.role]
    return []
  }, [user])

  const isGlobalRole = userRoles.some((r) =>
    [
      'Superadmin',
      'Administrator',
      'Admin Office',
      'Bapperida',
      'Koordinator Pengawas',
      'Inspektorat',
    ].includes(r)
  )

  const isScopedAuditor = Boolean(
    (userRoles.includes('Evaluator / Reviewer') ||
      userRoles.includes('Auditor')) &&
      !isGlobalRole
  )

  const isRegionalLeader = Boolean(
    (user?.jabatan && LEADERSHIP_TITLES.includes(user.jabatan)) ||
      (userRoles.includes('Executive') && !user?.opd_id)
  )

  const isKepalaOpd = Boolean(
    (userRoles.includes('Executive') || userRoles.includes('Kepala OPD')) &&
      Boolean(user?.opd_id) &&
      !isRegionalLeader &&
      !isGlobalRole &&
      !isScopedAuditor
  )

  const isOpdRole = Boolean(
    (userRoles.includes('Operator OPD') || userRoles.includes('OPD')) &&
      !isGlobalRole &&
      !isScopedAuditor
  )

  const isOpdLocked = isKepalaOpd || isOpdRole

  const [selectedOpdId, setSelectedOpdId] = useState<string>(
    user?.opd_id ? String(user.opd_id) : ''
  )
  const [triwulan, setTriwulan] = useState<number>(1)
  const [isSaving, setIsSaving] = useState(false)
  const [isExporting, setIsExporting] = useState(false)

  const { data: activePeriode } = useQuery({
    queryKey: ['periode', 'active'],
    queryFn: () => perencanaanService.getActivePeriode(),
    staleTime: 5 * 60 * 1000,
  })

  const { data: opdListResp, isLoading: isLoadingOpds } = useQuery({
    queryKey: ['opds', 'all-for-laporan-iku', isScopedAuditor],
    queryFn: () =>
      opdService.getOpds({
        all: true,
        ...(isScopedAuditor ? { assigned_only: true } : {}),
      }),
    enabled: !isOpdLocked,
    staleTime: 5 * 60 * 1000,
  })

  const opdOptions = useMemo(() => {
    if (isOpdLocked || !Array.isArray(opdListResp)) return []
    return opdListResp.map((opd) => ({
      value: String(opd.id),
      label: opd.nama,
    }))
  }, [isOpdLocked, opdListResp])

  const effectiveOpdId = isOpdLocked
    ? user?.opd_id
      ? String(user.opd_id)
      : ''
    : (selectedOpdId && opdOptions.some((o) => o.value === selectedOpdId)
        ? selectedOpdId
        : opdOptions[0]?.value) || ''

  const selectedOpdName = isOpdLocked
    ? user?.opd?.nama || 'Perangkat Daerah Anda'
    : opdOptions.find((o) => o.value === effectiveOpdId)?.label ||
      user?.opd?.nama ||
      'Perangkat Daerah'

  const resolvedTahun = activePeriode?.tahun_penilaian

  const queryKey = useMemo(
    () => ['laporan-iku', effectiveOpdId, resolvedTahun, triwulan],
    [effectiveOpdId, resolvedTahun, triwulan]
  )

  const {
    data: serverData,
    isLoading: isLoadingData,
    refetch,
  } = useQuery({
    queryKey,
    queryFn: () =>
      laporanIkuService.getLaporan({
        opd_id: effectiveOpdId || undefined,
        tahun: resolvedTahun || undefined,
        triwulan,
      }),
    enabled: Boolean(effectiveOpdId),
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
  const [pendingSwitch, setPendingSwitch] =
    useState<PendingContextSwitch>(null)
  const [prevServerData, setPrevServerData] = useState<typeof serverData>(undefined)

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

  const canEdit = Boolean(serverData?.permissions?.can_edit)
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

  const filterCounts: LaporanIkuFilterCounts = useMemo(() => {
    let filled = 0
    let unfilled = 0
    let unachieved = 0
    let riskOccurred = 0

    for (const row of draftRows) {
      const hasRealisasi = Boolean(row.realisasi && row.realisasi.trim() !== '')
      if (hasRealisasi) {
        filled++
      } else {
        unfilled++
      }
      if (hasRealisasi && row.status_capaian === 'Belum Tercapai') {
        unachieved++
      }
      if (row.keterjadian_risiko === 'ya') {
        riskOccurred++
      }
    }

    return {
      all: draftRows.length,
      unfilled,
      unachieved,
      risk_occurred: riskOccurred,
      filled,
    }
  }, [draftRows])

  const filteredRows = useMemo(() => {
    const query = searchQuery.trim().toLowerCase()

    return draftRows.filter((row) => {
      if (statusFilter === 'unfilled') {
        if (row.realisasi && row.realisasi.trim() !== '') return false
      } else if (statusFilter === 'unachieved') {
        if (
          !(
            row.realisasi &&
            row.realisasi.trim() !== '' &&
            row.status_capaian === 'Belum Tercapai'
          )
        ) {
          return false
        }
      } else if (statusFilter === 'risk_occurred') {
        if (row.keterjadian_risiko !== 'ya') return false
      }

      if (!query) return true
      return [
        row.indikator,
        row.kode_indikator || '',
        row.sasaran,
        row.risiko_teridentifikasi || '',
      ].some((field) => field.toLowerCase().includes(query))
    })
  }, [draftRows, searchQuery, statusFilter])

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

  function applyContextSwitch(next: NonNullable<PendingContextSwitch>) {
    setActiveDetailId(null)
    if (next.type === 'opd') {
      setSelectedOpdId(next.value)
    } else {
      setTriwulan(next.value)
    }
  }

  function requestSelectOpdId(nextOpdId: string) {
    if (nextOpdId === effectiveOpdId) return
    if (canEdit && isDirty) {
      setPendingSwitch({ type: 'opd', value: nextOpdId })
      return
    }
    setActiveDetailId(null)
    setSelectedOpdId(nextOpdId)
  }

  function requestSelectTriwulan(nextTriwulan: number) {
    if (nextTriwulan === triwulan) return
    if (canEdit && isDirty) {
      setPendingSwitch({ type: 'triwulan', value: nextTriwulan })
      return
    }
    setActiveDetailId(null)
    setTriwulan(nextTriwulan)
  }

  function cancelPendingSwitch() {
    setPendingSwitch(null)
  }

  function confirmSwitchDiscard() {
    if (!pendingSwitch) return
    const target = pendingSwitch
    setPendingSwitch(null)
    setIsDirty(false)
    applyContextSwitch(target)
  }

  const liveSummary: LaporanIkuSummary = useMemo(() => {
    const total = draftRows.length
    const tercapai = draftRows.filter(
      (row) => row.has_capaian && row.capaian_persen >= 100
    ).length
    const terjadi = draftRows.filter(
      (row) => row.keterjadian_risiko === 'ya'
    ).length
    const tidakTerjadi = draftRows.filter(
      (row) => row.keterjadian_risiko === 'tidak'
    ).length

    return {
      total_iku: total,
      iku_tercapai: tercapai,
      risiko_terjadi: terjadi,
      risiko_tidak_terjadi: tidakTerjadi,
    }
  }, [draftRows])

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
      prev.map((row) => {
        if (row.indikator_penilaian_id !== indikatorId) return row

        const clearSynced = <T extends 'dampak_iku' | 'pengendalian_dilaksanakan' | 'rencana_tindak_lanjut' | 'pic_batas_waktu'>(
          field: T
        ) => (row.source_locks?.[field] ? null : row[field])

        if (!matched) {
          return {
            ...row,
            risk_source_type: null,
            risk_item_id: null,
            is_auto_linked_risk: false,
            risiko_teridentifikasi: null,
            keterjadian_risiko: row.source_locks?.keterjadian
              ? null
              : row.keterjadian_risiko,
            keterjadian_source: row.source_locks?.keterjadian
              ? null
              : row.keterjadian_source,
            uraian_keterjadian: row.source_locks?.keterjadian
              ? null
              : row.uraian_keterjadian,
            dampak_iku: clearSynced('dampak_iku'),
            pengendalian_dilaksanakan: clearSynced('pengendalian_dilaksanakan'),
            rencana_tindak_lanjut: clearSynced('rencana_tindak_lanjut'),
            pic_batas_waktu: clearSynced('pic_batas_waktu'),
            source_locks: {
              keterjadian: false,
              dampak_iku: false,
              pengendalian_dilaksanakan: false,
              rencana_tindak_lanjut: false,
              pic_batas_waktu: false,
            },
          }
        }

        const hasForm10Event = Boolean(matched.has_form10_quarter_event)
        const nextKeterjadian = hasForm10Event
          ? 'ya'
          : matched.default_keterjadian === 'tidak' && !row.keterjadian_risiko
            ? 'tidak'
            : row.source_locks?.keterjadian
              ? null
              : row.keterjadian_risiko

        const nextKeterjadianSource = hasForm10Event
          ? ('form_10' as const)
          : matched.default_keterjadian === 'tidak' && !row.keterjadian_risiko
            ? ('form_10_nihil' as const)
            : row.source_locks?.keterjadian
              ? null
              : row.keterjadian_source

        const nextUraianKeterjadian = hasForm10Event
          ? matched.default_uraian_keterjadian ?? null
          : row.source_locks?.keterjadian
            ? null
            : row.uraian_keterjadian

        return {
          ...row,
          risk_source_type: matched.source_type,
          risk_item_id: matched.risk_item_id,
          is_auto_linked_risk: false,
          risiko_teridentifikasi: matched.label,
          keterjadian_risiko: nextKeterjadian,
          keterjadian_source: nextKeterjadianSource,
          uraian_keterjadian: nextUraianKeterjadian,
          dampak_iku: matched.default_dampak ?? clearSynced('dampak_iku'),
          pengendalian_dilaksanakan:
            matched.default_pengendalian ??
            clearSynced('pengendalian_dilaksanakan'),
          rencana_tindak_lanjut:
            matched.default_rencana_tindak_lanjut ??
            clearSynced('rencana_tindak_lanjut'),
          pic_batas_waktu:
            matched.default_pic_batas_waktu ?? clearSynced('pic_batas_waktu'),
          source_locks: {
            keterjadian: hasForm10Event,
            dampak_iku: Boolean(matched.default_dampak),
            pengendalian_dilaksanakan: Boolean(matched.default_pengendalian),
            rencana_tindak_lanjut: Boolean(matched.default_rencana_tindak_lanjut),
            pic_batas_waktu: Boolean(matched.default_pic_batas_waktu),
          },
        }
      })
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
    if (!effectiveOpdId || !canEdit) return false
    setIsSaving(true)
    try {
      const response = await laporanIkuService.saveLaporan({
        opd_id: effectiveOpdId,
        tahun: resolvedTahun,
        triwulan,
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
    if (!pendingSwitch) return
    const target = pendingSwitch
    const saved = await handleSave()
    if (!saved) return
    setPendingSwitch(null)
    applyContextSwitch(target)
  }

  function handleRefresh() {
    refetch()
  }

  function handlePrint() {
    window.print()
  }

  async function handleExportExcel() {
    if (!effectiveOpdId) {
      toast.error('Silakan pilih Perangkat Daerah terlebih dahulu.')
      return
    }
    setIsExporting(true)
    try {
      await laporanIkuService.exportExcel(
        {
          opd_id: effectiveOpdId,
          tahun: resolvedTahun,
          triwulan,
        },
        `Laporan_IKU_${selectedOpdName.replace(/\s+/g, '_')}_TW${triwulan}`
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
    isOpdLocked,
    isScopedAuditor,
    effectiveOpdId,
    setSelectedOpdId: requestSelectOpdId,
    selectedOpdName,
    opdOptions,
    isLoadingOpds,
    triwulan,
    setTriwulan: requestSelectTriwulan,
    resolvedTahun,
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
    handlePrint,
    handleExportExcel,
  }
}
