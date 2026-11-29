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

  useEffect(() => {
    if (!serverData) {
      setDraftPenanggungJawab('')
      setDraftRows([])
      setIsDirty(false)
      return
    }
    setDraftPenanggungJawab(serverData.penanggung_jawab || '')
    setDraftRows(serverData.items || [])
    setIsDirty(false)
  }, [serverData])

  const canEdit = Boolean(serverData?.permissions?.can_edit)
  const canExport = Boolean(serverData?.permissions?.can_export ?? true)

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

  function handleChangePenanggungJawab(val: string) {
    setDraftPenanggungJawab(val)
    setIsDirty(true)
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

        if (!matched) {
          return {
            ...row,
            risk_source_type: null,
            risk_item_id: null,
            risiko_teridentifikasi: null,
          }
        }

        return {
          ...row,
          risk_source_type: matched.source_type,
          risk_item_id: matched.risk_item_id,
          risiko_teridentifikasi: matched.label,
          dampak_iku: matched.default_dampak ?? row.dampak_iku,
          pengendalian_dilaksanakan:
            matched.default_pengendalian ?? row.pengendalian_dilaksanakan,
          rencana_tindak_lanjut:
            matched.default_rencana_tindak_lanjut ?? row.rencana_tindak_lanjut,
          pic_batas_waktu: matched.default_pic_batas_waktu ?? row.pic_batas_waktu,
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

  async function handleSave() {
    if (!effectiveOpdId || !canEdit) return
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
    } catch (error: unknown) {
      if (isAxiosError(error) && error.response?.data?.message) {
        toast.error(error.response.data.message)
      } else {
        toast.error('Gagal menyimpan data Laporan IKU.')
      }
    } finally {
      setIsSaving(false)
    }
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
  }
}
