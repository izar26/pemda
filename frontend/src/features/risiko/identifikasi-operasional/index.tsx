import { useMemo, useState } from 'react'
import { AlertCircle } from 'lucide-react'
import { Header } from '@/components/layout/header'
import { NavbarStatus } from '@/components/layout/navbar-status'
import { RisikoMain } from '../shared/risiko-main'
import { Search } from '@/components/search'
import { ThemeSwitch } from '@/components/theme-switch'
import { ConfigDrawer } from '@/components/config-drawer'
import { ProfileDropdown } from '@/components/profile-dropdown'
import { Skeleton } from '@/components/ui/skeleton'
import { usePermissions } from '@/hooks/use-permissions'
import {
  RisikoWizardHeader,
  RisikoWorkflowBanners,
} from '../shared/risiko-wizard-header'
import { useRisikoWizardProgress } from '../shared/risiko-wizard-store'
import type {
  IdentifikasiRisikoOpdOperasionalItem,
  KonteksOperasionalItemJenis,
  KonteksOperasionalItemNode,
} from '@/types/risiko'
import { OperasionalItemDialog } from '../konteks-operasional/components/operasional-item-dialog'
import { IdentifikasiOperasionalIdentityCard } from './components/identifikasi-operasional-identity-card'
import { IdentifikasiOperasionalTreeTable } from './components/identifikasi-operasional-tree-table'
import { IdentifikasiOperasionalItemDialog } from './components/identifikasi-operasional-item-dialog'
import { IdentifikasiOperasionalFooterNav } from './components/identifikasi-operasional-footer-nav'

export function IdentifikasiOperasionalPage() {
  const { hasPermission } = usePermissions()

  const {
    user,
    isOpdRole,
    opds,
    effectiveOpdId,
    activePeriode,
    dokumen3B,
    dokumen3C,
    meta3C,
    steps,
    completedCount,
    totalSteps,
    progressPercentage,
    isLoading,
    readiness,
    hasAuditor,
    isLocked,
    refetchWizardProgress,
  } = useRisikoWizardProgress()

  const is3CApproved = Boolean(readiness?.is_3c_approved)

  const canEdit =
    (hasPermission('identifikasi_risiko_opd_operasional.create') ||
      hasPermission('identifikasi_risiko_opd_operasional.edit')) &&
    hasAuditor &&
    !isLocked &&
    !is3CApproved

  // Modal dialog states
  const [isDialogOpen, setIsDialogOpen] = useState(false)
  const [itemToEdit, setItemToEdit] = useState<IdentifikasiRisikoOpdOperasionalItem | null>(null)
  const [defaultTargetId, setDefaultTargetId] = useState<string | null>(null)
  const [isSubmitDialogOpen, setIsSubmitDialogOpen] = useState(false)

  // Konteks hierarchy dialog states (Program -> Kegiatan -> Sub-Kegiatan synced to Form 2C)
  const [konteksDialogOpen, setKonteksDialogOpen] = useState(false)
  const [editingKonteksItem, setEditingKonteksItem] = useState<KonteksOperasionalItemNode | null>(null)
  const [parentKonteksItem, setParentKonteksItem] = useState<KonteksOperasionalItemNode | null>(null)
  const [targetKonteksJenis, setTargetKonteksJenis] = useState<KonteksOperasionalItemJenis>('program')

  const resolvedOpdName = useMemo(() => {
    if (isOpdRole) {
      return user?.opd?.nama || dokumen3C?.opd?.nama || 'Perangkat Daerah Anda'
    }
    const found = opds.find((o) => String(o.id) === String(effectiveOpdId))
    return found?.nama || dokumen3C?.opd?.nama || 'Pilih Perangkat Daerah'
  }, [isOpdRole, user, dokumen3C, opds, effectiveOpdId])

  function handleOpenAdd(targetNodeId?: string) {
    setItemToEdit(null)
    setDefaultTargetId(targetNodeId || null)
    setIsDialogOpen(true)
  }

  function handleOpenEdit(item: IdentifikasiRisikoOpdOperasionalItem) {
    setItemToEdit(item)
    setDefaultTargetId(null)
    setIsDialogOpen(true)
  }

  function handleAddKonteksNode(jenis: KonteksOperasionalItemJenis, parent: KonteksOperasionalItemNode | null = null) {
    setEditingKonteksItem(null)
    setParentKonteksItem(parent)
    setTargetKonteksJenis(jenis)
    setKonteksDialogOpen(true)
  }

  function handleEditKonteksNode(item: KonteksOperasionalItemNode) {
    setEditingKonteksItem(item)
    setParentKonteksItem(null)
    setTargetKonteksJenis(item.jenis)
    setKonteksDialogOpen(true)
  }

  return (
    <>
      <Header fixed>
        <Search className='me-auto' />
        <NavbarStatus />
        <ThemeSwitch />
        <ConfigDrawer />
        <ProfileDropdown />
      </Header>

      <RisikoMain>
        {/* WIZARD HEADER & TIMELINE STEPPER */}
        <RisikoWizardHeader
          pageTitle='Identifikasi Risiko Operasional Perangkat Daerah'
          formCode='3C'
          stepNumber={4}
          currentStepId='3c'
          steps={steps}
          completedCount={completedCount}
          totalSteps={totalSteps}
          progressPercentage={progressPercentage}
          readiness={readiness}
          effectiveOpdId={effectiveOpdId}
          activePeriodeId={activePeriode?.id}
          onSubmissionSuccess={refetchWizardProgress}
          isSubmitDialogOpen={isSubmitDialogOpen}
          setIsSubmitDialogOpen={setIsSubmitDialogOpen}
        />

        {/* WORKFLOW BANNERS (LOCK / AUDITOR / REVISION / APPROVAL) */}
        <RisikoWorkflowBanners readiness={readiness} />

        {/* LOADING STATE */}
        {isLoading && (
          <div className='space-y-4'>
            <Skeleton className='h-32 w-full rounded-xl' />
            <Skeleton className='h-96 w-full rounded-xl' />
          </div>
        )}

        {/* MAIN FORM CONTENT */}
        {!isLoading && (
          <div className='min-w-0 space-y-4 sm:space-y-5'>
            {/* 1. IDENTITY CARD */}
            <IdentifikasiOperasionalIdentityCard
              dokumen={dokumen3C}
              urusan={dokumen3C?.urusan_pemerintahan ?? meta3C?.urusan_from_3b ?? dokumen3B?.urusan_pemerintahan ?? null}
              opdName={resolvedOpdName}
              opdId={effectiveOpdId}
              periodeId={activePeriode?.id}
              tahunPenilaian={activePeriode?.tahun_penilaian}
              rentangTahun={
                activePeriode
                  ? `${activePeriode.tahun_mulai} - ${activePeriode.tahun_akhir}`
                  : undefined
              }
              canEdit={canEdit}
              onSaved={refetchWizardProgress}
            />

            {/* 2. DYNAMIC TREE & RISIKO FORM 3C */}
            {dokumen3C?.id ? (
              <IdentifikasiOperasionalTreeTable
                dokumenId={dokumen3C.id}
                programs={meta3C?.programs_from_2c || []}
                items={dokumen3C.items || []}
                canEdit={canEdit}
                canEditRca={
                  canEdit &&
                  !readiness?.is_rca_approved &&
                  (readiness?.unlocked_forms?.includes('rca') ?? true)
                }
                penyebabOptions={meta3C?.penyebab_risiko_options || []}
                onAddKonteksNode={handleAddKonteksNode}
                onEditKonteksNode={handleEditKonteksNode}
                onAddRisk={handleOpenAdd}
                onEditRisk={handleOpenEdit}
                onRefresh={refetchWizardProgress}
              />
            ) : (
              <div className='p-6 rounded-lg border bg-muted/20 text-center space-y-2'>
                <AlertCircle className='h-6 w-6 text-primary mx-auto' />
                <h4 className='text-xs sm:text-sm font-bold text-foreground'>
                  Menyiapkan Identitas Form
                </h4>
                <p className='text-xs text-muted-foreground max-w-md mx-auto'>
                  Pastikan urusan pemerintahan sudah dipilih pada Form 3B.
                </p>
              </div>
            )}

            {/* 3. FOOTER NAVIGATION */}
            <IdentifikasiOperasionalFooterNav
              canEdit={canEdit}
              hasAuditor={hasAuditor}
              is3CApproved={is3CApproved}
              isLocked={isLocked}
              hasItems={(dokumen3C?.items?.length || 0) > 0}
            />
          </div>
        )}

        {/* ITEM DIALOG (TAMBAH / EDIT RISIKO) */}
        {dokumen3C?.id && (
          <IdentifikasiOperasionalItemDialog
            open={isDialogOpen}
            onOpenChange={setIsDialogOpen}
            dokumenId={dokumen3C.id}
            meta={meta3C}
            itemToEdit={itemToEdit}
            defaultTargetId={defaultTargetId}
            onSuccess={refetchWizardProgress}
          />
        )}

        {/* DIALOG PROGRAM / KEGIATAN / SUB-KEGIATAN (TERSINKRON KE FORM 2C) */}
        {dokumen3C?.id && (
          <OperasionalItemDialog
            open={konteksDialogOpen}
            onOpenChange={setKonteksDialogOpen}
            konteksId={meta3C?.konteks_2c_id || ''}
            dokumen3cId={dokumen3C.id}
            editingItem={editingKonteksItem}
            parentItem={parentKonteksItem}
            targetJenis={targetKonteksJenis}
            programsList={meta3C?.programs_from_2c || []}
            onSuccess={refetchWizardProgress}
          />
        )}
      </RisikoMain>
    </>
  )
}
export default IdentifikasiOperasionalPage
