import { useQuery } from '@tanstack/react-query'
import { useLocation } from '@tanstack/react-router'
import { opdService } from '@/services/opd-service'
import { pengajuanRisikoService } from '@/services/pengajuan-risiko-service'
import { perencanaanService } from '@/services/perencanaan-service'
import { risikoService } from '@/services/risiko-service'
import { create } from 'zustand'
import { useAuthStore } from '@/stores/auth-store'
import {
  ACTIVE_PERIODE_QUERY_KEY,
  resolvePeriodeTimePhase,
} from '@/hooks/use-periode-status'

export type RisikoWizardStepId =
  | '2b'
  | '2c'
  | '3b'
  | '3c'
  | 'rca'
  | '4'
  | '5'
  | '6'
  | '7'
  | '8'
  | 'fra'

export type LaporanFormStepId = RisikoWizardStepId | '9' | '10'

export interface RisikoWizardStepConfig<TId extends string = RisikoWizardStepId> {
  stepNumber: number
  id: TId
  code: string
  title: string
  shortTitle: string
  subtitle: string
  url: string
  requiredPermission?: string
  isImplemented: boolean
}

/**
 * 11 Active Workflow Wizard Step Definitions (Pengelolaan Risiko):
 * Form 2B -> Form 2C -> Form 3B -> Form 3C -> Form RCA ->
 * Form 4 -> Form 5 -> Form 6 -> Form 7 -> Form 8 -> Form FRA.
 */
export const RISIKO_WIZARD_STEPS: RisikoWizardStepConfig<RisikoWizardStepId>[] = [
  {
    stepNumber: 1,
    id: '2b',
    code: '2B',
    title: 'Konteks Strategis (2B)',
    shortTitle: 'Konteks Strategis',
    subtitle: 'Penetapan Sumber Data, Tujuan, Sasaran & IKU Renstra OPD',
    url: '/risiko/konteks-strategis',
    requiredPermission: 'konteks_risiko.view',
    isImplemented: true,
  },
  {
    stepNumber: 2,
    id: '2c',
    code: '2C',
    title: 'Konteks Operasional (2C)',
    shortTitle: 'Konteks Operasional',
    subtitle: 'Penetapan Program, Kegiatan, Sub-Kegiatan, Indikator & Target',
    url: '/risiko/konteks-operasional',
    requiredPermission: 'konteks_operasional.view',
    isImplemented: true,
  },
  {
    stepNumber: 3,
    id: '3b',
    code: '3B',
    title: 'Identifikasi Risiko OPD (3B)',
    shortTitle: 'Identifikasi OPD',
    subtitle: 'Identifikasi Pernyataan Risiko Strategis Perangkat Daerah',
    url: '/risiko/identifikasi-opd',
    requiredPermission: 'identifikasi_risiko_opd.view',
    isImplemented: true,
  },
  {
    stepNumber: 4,
    id: '3c',
    code: '3C',
    title: 'Identifikasi Risiko Operasional (3C)',
    shortTitle: 'Identifikasi Operasional',
    subtitle: 'Identifikasi Pernyataan Risiko Operasional Perangkat Daerah',
    url: '/risiko/identifikasi-operasional',
    requiredPermission: 'identifikasi_risiko_opd_operasional.view',
    isImplemented: true,
  },
  {
    stepNumber: 5,
    id: 'rca',
    code: 'RCA',
    title: 'Root Cause Analysis (RCA)',
    shortTitle: 'Analisis RCA',
    subtitle:
      'Analisis Mendalam Akar Masalah (5-Whys) untuk Risiko 3B & 3C',
    url: '/risiko/rca',
    requiredPermission: 'rca.view',
    isImplemented: true,
  },
  {
    stepNumber: 6,
    id: '4',
    code: '4',
    title: 'Analisis dan Evaluasi Risiko (4)',
    shortTitle: 'Analisis Risiko',
    subtitle: 'Penilaian risiko inheren dan residual',
    url: '/risiko/analisis-risiko',
    requiredPermission: 'identifikasi_risiko_opd.view',
    isImplemented: true,
  },
  {
    stepNumber: 7,
    id: '5',
    code: '5',
    title: 'Daftar Risiko Prioritas (5)',
    shortTitle: 'Risiko Prioritas',
    subtitle: 'Risiko residual yang memerlukan perlakuan',
    url: '/risiko/risiko-prioritas',
    isImplemented: true,
  },
  {
    stepNumber: 8,
    id: '6',
    code: '6',
    title: 'Rencana Tindak Pengendalian (6)',
    shortTitle: 'Tindak Pengendalian',
    subtitle: 'Celah pengendalian dan rencana tindak risiko prioritas',
    url: '/risiko/tindak-pengendalian',
    isImplemented: true,
  },
  {
    stepNumber: 9,
    id: '7',
    code: '7',
    title: 'Peta Risiko (7)',
    shortTitle: 'Peta Risiko',
    subtitle: 'Visualisasi Matriks 5x5 Inherent, Residual & Treated Risk',
    url: '/risiko/peta-risiko',
    isImplemented: true,
  },
  {
    stepNumber: 10,
    id: '8',
    code: '8',
    title: 'Pengkomunikasian Pengendalian (8)',
    shortTitle: 'Komunikasi',
    subtitle: 'Sarana, Media & Jadwal Komunikasi Pengendalian yang Dibangun',
    url: '/risiko/komunikasi-pengendalian',
    isImplemented: true,
  },
  {
    stepNumber: 11,
    id: 'fra',
    code: 'FRA',
    title: 'Penilaian Risiko Kecurangan (FRA)',
    shortTitle: 'Risiko FRA',
    subtitle: 'Identifikasi, Skenario, Analisis & Mitigasi Risiko Kecurangan',
    url: '/risiko/fra',
    requiredPermission: 'identifikasi_risiko_opd.view',
    isImplemented: true,
  },
]

const POST_APPROVAL_LAPORAN_FORMS: RisikoWizardStepConfig<LaporanFormStepId>[] = [
  {
    stepNumber: 12,
    id: '9',
    code: '9',
    title: 'Pemantauan Pengendalian (9)',
    shortTitle: 'Pemantauan',
    subtitle: 'Rancangan Metode & Jadwal Pemantauan Pengendalian Intern',
    url: '/pemantauan/pengendalian',
    requiredPermission: 'pemantauan_pengendalian.view',
    isImplemented: true,
  },
  {
    stepNumber: 13,
    id: '10',
    code: '10',
    title: 'Pencatatan Kejadian Risiko (10)',
    shortTitle: 'Kejadian Risiko',
    subtitle: 'Pencatatan Kejadian Nyata Risiko Tahun Berjalan & Realisasi RTP',
    url: '/pemantauan/kejadian-risiko',
    requiredPermission: 'kejadian_risiko.view',
    isImplemented: true,
  },
]

/**
 * Complete 13 forms available in Laporan Risiko OPD (11 workflow forms + Form 9 & 10 post-approval).
 */
export const LAPORAN_FORM_STEPS: RisikoWizardStepConfig<LaporanFormStepId>[] = [
  ...RISIKO_WIZARD_STEPS.slice(0, 10),
  ...POST_APPROVAL_LAPORAN_FORMS,
  { ...RISIKO_WIZARD_STEPS[10], stepNumber: 13 },
].map((step, idx) => ({ ...step, stepNumber: idx + 1 }))

interface RisikoWizardStoreState {
  selectedOpdId: string
  setSelectedOpdId: (opdId: string) => void
}

export const useRisikoWizardStore = create<RisikoWizardStoreState>((set) => ({
  selectedOpdId: '',
  setSelectedOpdId: (opdId: string) => set({ selectedOpdId: opdId }),
}))

export type WizardStepStatus = 'completed' | 'available' | 'locked'

export interface ResolvedWizardStep extends RisikoWizardStepConfig {
  status: WizardStepStatus
  isCompleted: boolean
  isUnlocked: boolean
  isInRevision?: boolean
}

/**
 * Shared hook used by both the Wizard pages and the App Sidebar to resolve
 * active OPD, active Periode, and step completion/lock states.
 */
export function useRisikoWizardProgress(enabled = true) {
  const user = useAuthStore((state) => state.auth.user)
  const { selectedOpdId, setSelectedOpdId } = useRisikoWizardStore()
  const pathname = useLocation({ select: (loc) => loc.pathname })

  const userRoles = Array.isArray(user?.roles)
    ? user.roles
    : user?.role
      ? [user.role]
      : []

  const isOpdRole = Boolean(
    (userRoles.includes('Operator OPD') || userRoles.includes('OPD')) &&
    !userRoles.includes('Superadmin') &&
    !userRoles.includes('Administrator') &&
    !userRoles.includes('Admin Office')
  )

  const isScopedAuditor = Boolean(
    (userRoles.includes('Evaluator / Reviewer') || userRoles.includes('Auditor')) &&
    !userRoles.some((r) =>
      ['Superadmin', 'Administrator', 'Admin Office', 'Koordinator Pengawas', 'Inspektorat'].includes(r)
    )
  )

  // Fetch active evaluation period
  const { data: activePeriode, isLoading: isLoadingPeriode } = useQuery({
    queryKey: ACTIVE_PERIODE_QUERY_KEY,
    queryFn: () => perencanaanService.getActivePeriode(),
    enabled: Boolean(user) && enabled,
    staleTime: 30_000,
  })

  // Fetch OPD list for Admin / Superadmin / Auditor selector
  const { data: opdResponse, isLoading: isLoadingOpds } = useQuery({
    queryKey: ['opds-list-active', isScopedAuditor],
    queryFn: () =>
      opdService.getOpds({
        all: true,
        ...(isScopedAuditor ? { assigned_only: true } : {}),
      }),
    enabled: Boolean(user) && !isOpdRole && enabled,
    staleTime: 60_000,
  })

  const opds = opdResponse || []

  const defaultAdminOpdId = (() => {
    // If selectedOpdId is valid in the loaded OPD list, keep it
    if (
      selectedOpdId &&
      opds.some((o) => String(o.id) === String(selectedOpdId))
    ) {
      return selectedOpdId
    }
    // If the user has an assigned OPD that exists in the list, prefer it
    if (
      user?.opd_id &&
      opds.some((o) => String(o.id) === String(user.opd_id))
    ) {
      return String(user.opd_id)
    }
    // For non-auditors, prefer prominent OPD with data (e.g. DPUTR, Dinkes, Diskominfo) before first index
    if (!isScopedAuditor) {
      const prioritizedOpd = opds.find((o) =>
        ['DPUTR', 'Dinkes', 'Diskominfo', 'Disdik'].includes(o.kode)
      )
      if (prioritizedOpd) return String(prioritizedOpd.id)
    }
    return opds[0]?.id ? String(opds[0].id) : ''
  })()

  const effectiveOpdId = isOpdRole
    ? String(user?.opd_id || '')
    : defaultAdminOpdId

  // Fetch Form 2B + OPD Meta (includes Form 2C summary counts)
  const {
    data: currentKonteksResponse,
    isLoading: isLoadingKonteks,
    isFetching: isFetchingKonteks,
    refetch: refetchWizardProgress,
  } = useQuery({
    queryKey: ['risiko-konteks-current', effectiveOpdId, activePeriode?.id],
    queryFn: () =>
      risikoService.getCurrentKonteksWithMeta({
        opd_id: effectiveOpdId,
        periode_penilaian_id: activePeriode?.id,
      }),
    enabled:
      Boolean(user) &&
      Boolean(effectiveOpdId) &&
      Boolean(activePeriode?.id) &&
      enabled,
  })

  // Fetch Form 3B (Identifikasi Risiko Strategis OPD)
  const {
    data: identifikasi3BResponse,
    isLoading: isLoading3B,
    refetch: refetch3B,
  } = useQuery({
    queryKey: ['risiko-3b-current', effectiveOpdId, activePeriode?.id],
    queryFn: () =>
      risikoService.getCurrentIdentifikasiOpd({
        opd_id: effectiveOpdId,
        periode_penilaian_id: activePeriode?.id,
      }),
    enabled:
      Boolean(user) &&
      Boolean(effectiveOpdId) &&
      Boolean(activePeriode?.id) &&
      enabled,
  })

  // Fetch Form 3C (Identifikasi Risiko Operasional OPD)
  const {
    data: identifikasi3CResponse,
    isLoading: isLoading3C,
    refetch: refetch3C,
  } = useQuery({
    queryKey: ['risiko-3c-current', effectiveOpdId, activePeriode?.id],
    queryFn: () =>
      risikoService.getCurrentIdentifikasiOperasional({
        opd_id: effectiveOpdId,
        periode_penilaian_id: activePeriode?.id,
      }),
    enabled:
      Boolean(user) &&
      Boolean(effectiveOpdId) &&
      Boolean(activePeriode?.id) &&
      enabled,
  })

  // Fetch submission & auditor readiness
  const {
    data: readiness,
    isLoading: isLoadingReadiness,
    refetch: refetchReadiness,
  } = useQuery({
    queryKey: ['risiko-pengajuan-readiness', effectiveOpdId, activePeriode?.id],
    queryFn: () =>
      pengajuanRisikoService.getReadiness({
        opd_id: effectiveOpdId,
        periode_penilaian_id: activePeriode?.id,
      }),
    enabled:
      Boolean(user) &&
      Boolean(effectiveOpdId) &&
      Boolean(activePeriode?.id) &&
      enabled,
    staleTime: 0,
  })

  const konteks2B = currentKonteksResponse?.data ?? null
  const opdMeta = currentKonteksResponse?.meta
  const dokumen3B = identifikasi3BResponse?.data ?? null
  const meta3B = identifikasi3BResponse?.meta ?? null
  const dokumen3C = identifikasi3CResponse?.data ?? null
  const meta3C = identifikasi3CResponse?.meta ?? null

  const readFormCompleteness = (code: string): boolean | undefined => {
    const entry = readiness?.form_completeness?.[code]
    if (typeof entry === 'boolean') return entry
    if (entry && typeof entry === 'object' && 'is_complete' in entry) {
      return Boolean(entry.is_complete)
    }
    return undefined
  }

  const isStep2BCompleted = Boolean(
    readFormCompleteness('2b') ??
    readiness?.is_2b_complete ??
    (konteks2B &&
      konteks2B.sumber_data_id &&
      konteks2B.tujuan_penilaian_id &&
      (konteks2B.sasarans?.length || 0) > 0 &&
      (konteks2B.indikators?.length || 0) > 0)
  )

  const isStep2CCompleted = Boolean(
    readFormCompleteness('2c') ??
    readiness?.is_2c_complete ??
    (isStep2BCompleted &&
      (opdMeta?.operasional_summary?.programs_count || 0) > 0)
  )

  const isStep3BCompleted = Boolean(
    readFormCompleteness('3b') ??
    readiness?.is_3b_complete ??
    (isStep2CCompleted &&
      dokumen3B &&
      dokumen3B.master_urusan_pemerintahan_id &&
      (dokumen3B.items?.length || 0) > 0)
  )

  const isStep3CCompleted = Boolean(
    readFormCompleteness('3c') ??
    readiness?.is_3c_complete ??
    (isStep3BCompleted && dokumen3C && (dokumen3C.items?.length || 0) > 0)
  )

  const isStepRCACompleted = Boolean(
    readFormCompleteness('rca') ??
    readiness?.is_rca_complete ??
    (isStep3CCompleted &&
      dokumen3B?.items &&
      dokumen3B.items.length > 0 &&
      dokumen3B.items.every((it) => it.has_rca) &&
      dokumen3C?.items &&
      dokumen3C.items.length > 0 &&
      dokumen3C.items.every((it) => it.has_rca))
  )

  const isDraftSubmission = !readiness || readiness.status === 'draft'
  const backendUnlockedForms = readiness?.unlocked_forms
  const steps: ResolvedWizardStep[] = RISIKO_WIZARD_STEPS.reduce<ResolvedWizardStep[]>(
    (acc, step, index) => {
      const isInRevision = Boolean(
        readiness &&
          readiness.status !== 'draft' &&
          readiness.editable_forms?.includes(step.id)
      )

      let isCompleted: boolean
      if (step.id === '2b') {
        isCompleted = isStep2BCompleted
      } else if (step.id === '2c') {
        isCompleted = isStep2CCompleted
      } else if (step.id === '3b') {
        isCompleted = isStep3BCompleted
      } else if (step.id === '3c') {
        isCompleted = isStep3CCompleted
      } else if (step.id === 'rca') {
        isCompleted = isStepRCACompleted
      } else {
        const formCode = step.id.toLowerCase()
        isCompleted = Boolean(
          readFormCompleteness(formCode) ??
          (readiness as Record<string, unknown> | undefined)?.[
            `is_${formCode}_complete`
          ]
        )
      }

      const prevAllCompleted =
        Boolean(activePeriode) && acc.every((prevStep) => prevStep.isCompleted)

      // Strict sequential prefix locking in draft mode; post-submit stays navigable for review/revision
      const isUnlocked = !activePeriode
        ? false
        : !isDraftSubmission
          ? true
          : backendUnlockedForms
            ? backendUnlockedForms.includes(step.id)
            : index === 0
              ? true
              : prevAllCompleted

      acc.push({
        ...step,
        isCompleted,
        isUnlocked,
        isInRevision,
        status: !isUnlocked ? 'locked' : isCompleted ? 'completed' : 'available',
      })

      return acc
    },
    []
  )

  const activeRouteStep = RISIKO_WIZARD_STEPS.find((s) =>
    pathname.startsWith(s.url)
  )
  const activePeriodePhase = resolvePeriodeTimePhase(activePeriode)
  const isPeriodeExpired = Boolean(
    readiness?.is_periode_kadaluarsa ??
      (activePeriode && activePeriodePhase === 'kadaluarsa')
  )
  const isPeriodeTolerance = Boolean(
    readiness?.is_masa_toleransi ??
      (activePeriode && activePeriodePhase === 'toleransi')
  )
  const editableForms = readiness?.editable_forms ?? []
  const isCurrentFormLocked = isPeriodeExpired
    ? true
    : readiness
      ? isDraftSubmission
        ? false
        : activeRouteStep
          ? !editableForms.includes(activeRouteStep.id)
          : readiness.is_locked
      : false

  const completedCount = steps.filter((s) => s.isCompleted).length
  const totalSteps = steps.length
  const progressPercentage =
    totalSteps > 0 ? Math.round((completedCount / totalSteps) * 100) : 0

  return {
    user,
    isOpdRole,
    isScopedAuditor,
    opds,
    effectiveOpdId,
    setSelectedOpdId,
    activePeriode,
    konteks2B,
    opdMeta,
    dokumen3B,
    meta3B,
    dokumen3C,
    meta3C,
    steps,
    completedCount,
    totalSteps,
    progressPercentage,
    isStep2BCompleted,
    isStep2CCompleted,
    isStep3BCompleted,
    isStep3CCompleted,
    isStepRCACompleted,
    readiness,
    isLoadingReadiness,
    refetchReadiness,
    refetch3B,
    refetch3C,
    hasAuditor: Boolean(readiness?.has_auditor),
    isLocked: isCurrentFormLocked,
    isPeriodeExpired,
    isPeriodeTolerance,
    submissionStatus: readiness ? readiness.status : 'draft',
    isLoading:
      isLoadingPeriode ||
      (!isOpdRole && isLoadingOpds) ||
      isLoadingKonteks ||
      isLoading3B ||
      isLoading3C ||
      isLoadingReadiness,
    isFetching: isFetchingKonteks,
    refetchWizardProgress: async () => {
      await Promise.all([
        refetchWizardProgress(),
        refetch3B(),
        refetch3C(),
        refetchReadiness(),
      ])
    },
  }
}
