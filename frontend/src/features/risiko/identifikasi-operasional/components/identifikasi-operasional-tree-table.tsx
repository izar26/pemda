import { useMemo, useState } from 'react'
import {
  BrainCircuit,
  ChevronDown,
  ChevronRight,
  Edit2,
  FileText,
  FolderOpen,
  FolderTree,
  Plus,
  Search,
  Target,
  Trash2,
} from 'lucide-react'
import { toast } from 'sonner'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { ForceDeleteDialog } from '@/components/force-delete-dialog'
import {
  isValidationBlockerError,
  useForceDeleteModal,
} from '@/lib/force-delete-helpers'
import {
  RiskItemDeleteDialog,
  extractRiskApiErrorMessage,
} from '@/features/risiko/shared/modal/risk-item-delete-dialog'
import { usePermissions } from '@/hooks/use-permissions'
import type {
  IdentifikasiRisikoOpdOperasionalItem,
  KonteksOperasionalItemJenis,
  KonteksOperasionalItemNode,
  RootCauseAnalysis,
} from '@/types/risiko'
import { risikoService } from '@/services/risiko-service'
import { RcaDialog } from '@/features/risiko/rca/components/rca-dialog'
import { resolveRowRca } from '@/features/risiko/shared/resolve-row-rca'

interface IdentifikasiOperasionalTreeTableProps {
  dokumenId: string
  programs: KonteksOperasionalItemNode[]
  items: IdentifikasiRisikoOpdOperasionalItem[]
  canEdit: boolean
  canEditRca?: boolean
  penyebabOptions?: string[]
  onAddKonteksNode: (targetJenis: KonteksOperasionalItemJenis, parent?: KonteksOperasionalItemNode | null) => void
  onEditKonteksNode: (item: KonteksOperasionalItemNode) => void
  onAddRisk: (targetNodeId?: string) => void
  onEditRisk: (item: IdentifikasiRisikoOpdOperasionalItem) => void
  onRefresh: () => void
}

function RiskItemRow({
  item,
  canEdit,
  onEdit,
  onDelete,
  onOpenRca,
}: {
  item: IdentifikasiRisikoOpdOperasionalItem
  canEdit: boolean
  onEdit: (item: IdentifikasiRisikoOpdOperasionalItem) => void
  onDelete: (item: IdentifikasiRisikoOpdOperasionalItem) => void
  onOpenRca: () => void
}) {
  return (
    <div className='rounded-md border bg-card p-3 text-xs space-y-2 shadow-2xs'>
      <div className='flex flex-wrap items-start justify-between gap-2'>
        <div className='flex flex-wrap items-center gap-1.5 min-w-0'>
          <Badge className='text-[10px] font-mono font-bold bg-amber-400 text-slate-900 border border-amber-500'>
            {item.kode_risiko}
          </Badge>
          <Badge variant='secondary' className='text-[10px] font-semibold bg-primary/10 text-primary border-primary/20'>
            {item.kategori_risiko}
          </Badge>
          <Badge variant='outline' className='text-[10px] font-semibold bg-sky-50 dark:bg-sky-950/30 text-sky-700 dark:text-sky-300 border-sky-300'>
            {item.probis || 'Pelaksanaan'}
          </Badge>
          <Badge variant='outline' className='text-[10px] font-bold'>
            {item.sifat_risiko || 'C'}
          </Badge>
        </div>
        <div className='flex items-center gap-1 shrink-0'>
          <Button type='button' variant='ghost' size='sm' onClick={onOpenRca} className='h-7 px-2 text-[11px] gap-1 text-primary'>
            <BrainCircuit className='h-3.5 w-3.5' />
            RCA
          </Button>
          {canEdit && (
            <>
              <Button type='button' variant='ghost' size='sm' onClick={() => onEdit(item)} className='h-7 px-2 text-[11px] gap-1'>
                <Edit2 className='h-3.5 w-3.5' />
                Ubah
              </Button>
              <Button type='button' variant='ghost' size='sm' onClick={() => onDelete(item)} className='h-7 px-2 text-[11px] gap-1 text-destructive hover:text-destructive'>
                <Trash2 className='h-3.5 w-3.5' />
                Hapus
              </Button>
            </>
          )}
        </div>
      </div>

      <p className='font-medium text-foreground leading-snug'>{item.pernyataan_risiko}</p>

      {item.resolved_indikator && (
        <p className='text-[11px] text-muted-foreground'>
          <strong className='text-primary/80'>Indikator:</strong> {item.resolved_indikator}
        </p>
      )}

      <div className='grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2 pt-1 border-t border-border/50 text-[11px]'>
        <div>
          <span className='text-muted-foreground block'>Pemilik Risiko:</span>
          <span className='font-medium text-foreground'>{item.pemilik_risiko || '-'}</span>
        </div>
        <div>
          <span className='text-muted-foreground block'>Uraian Sebab &amp; Sumber:</span>
          <span className='font-medium text-foreground'>
            {item.sumber_risiko ? `[${item.sumber_risiko}] ` : ''}
            {item.uraian_sebab || '-'}
          </span>
        </div>
        <div>
          <span className='text-muted-foreground block'>Uraian Dampak:</span>
          <span className='text-muted-foreground'>{item.uraian_dampak || '-'}</span>
        </div>
        <div>
          <span className='text-muted-foreground block'>Pihak Terkena:</span>
          <span className='font-medium text-foreground'>{item.pihak_terkena || '-'}</span>
        </div>
      </div>
    </div>
  )
}

export function IdentifikasiOperasionalTreeTable({
  dokumenId,
  programs,
  items,
  canEdit,
  canEditRca,
  penyebabOptions = [],
  onAddKonteksNode,
  onEditKonteksNode,
  onAddRisk,
  onEditRisk,
  onRefresh,
}: IdentifikasiOperasionalTreeTableProps) {
  const [search, setSearch] = useState('')
  const [collapsedIds, setCollapsedIds] = useState<Record<string, boolean>>({})
  const [riskToDelete, setRiskToDelete] = useState<IdentifikasiRisikoOpdOperasionalItem | null>(null)
  const [nodeToDelete, setNodeToDelete] = useState<KonteksOperasionalItemNode | null>(null)
  const [isDeleting, setIsDeleting] = useState(false)
  const [activeRca, setActiveRca] = useState<RootCauseAnalysis | null>(null)
  const [isRcaDialogOpen, setIsRcaDialogOpen] = useState(false)
  const { isSuperadmin } = usePermissions()
  const { forceDeleteTarget, openForceDelete, closeForceDelete } = useForceDeleteModal()

  const risksByTarget = useMemo(() => {
    const map = new Map<string, IdentifikasiRisikoOpdOperasionalItem[]>()
    for (const item of items) {
      const key = item.operasional_sub_kegiatan_id || '__unassigned__'
      const current = map.get(key) || []
      current.push(item)
      map.set(key, current)
    }
    return map
  }, [items])

  const treeIds = useMemo(() => {
    const ids = new Set<string>()
    for (const p of programs) {
      ids.add(p.id)
      for (const k of p.children || []) {
        ids.add(k.id)
        for (const s of k.children || []) {
          ids.add(s.id)
        }
      }
    }
    return ids
  }, [programs])

  const unassignedRisks = useMemo(
    () => items.filter((item) => !item.operasional_sub_kegiatan_id || !treeIds.has(item.operasional_sub_kegiatan_id)),
    [items, treeIds]
  )

  const filteredPrograms = useMemo(() => {
    const q = search.trim().toLocaleLowerCase()
    if (!q) return programs

    const riskMatches = (nodeId: string) =>
      (risksByTarget.get(nodeId) || []).some((r) =>
        [r.kode_risiko, r.pernyataan_risiko, r.uraian_sebab, r.pemilik_risiko]
          .filter(Boolean)
          .some((text) => text!.toLocaleLowerCase().includes(q))
      )

    return programs.filter((prog) => {
      const progSelf = `${prog.kode} ${prog.nama}`.toLocaleLowerCase().includes(q) || riskMatches(prog.id)
      const childKegMatches = (prog.children || []).some((keg) => {
        const kegSelf = `${keg.kode} ${keg.nama}`.toLocaleLowerCase().includes(q) || riskMatches(keg.id)
        const childSubMatches = (keg.children || []).some(
          (sub) => `${sub.kode} ${sub.nama}`.toLocaleLowerCase().includes(q) || riskMatches(sub.id)
        )
        return kegSelf || childSubMatches
      })
      return progSelf || childKegMatches
    })
  }, [programs, search, risksByTarget])

  function toggleCollapse(id: string) {
    setCollapsedIds((prev) => ({ ...prev, [id]: !prev[id] }))
  }

  async function handleConfirmDeleteRisk() {
    if (!riskToDelete) return
    try {
      setIsDeleting(true)
      await risikoService.deleteIdentifikasiOperasionalItem(dokumenId, riskToDelete.id)
      toast.success(`Risiko ${riskToDelete.kode_risiko} berhasil dihapus.`)
      setRiskToDelete(null)
      onRefresh()
    } catch (err: unknown) {
      const msg = extractRiskApiErrorMessage(err, 'Gagal menghapus risiko.')
      if (isSuperadmin && isValidationBlockerError(err)) {
        const targetId = riskToDelete.id
        setRiskToDelete(null)
        openForceDelete({
          type: 'identifikasi-operasional-item',
          id: targetId,
          blockerMessage: msg,
          onSuccess: onRefresh,
        })
        return
      }
      toast.error(msg)
    } finally {
      setIsDeleting(false)
    }
  }

  async function handleConfirmDeleteNode() {
    if (!nodeToDelete) return
    try {
      setIsDeleting(true)
      await risikoService.deleteIdentifikasiOperasionalKonteksItem(dokumenId, nodeToDelete.id)
      toast.success(`${nodeToDelete.nama} berhasil dihapus dan disinkronkan ke Form 2C.`)
      setNodeToDelete(null)
      onRefresh()
    } catch (err: unknown) {
      const msg = extractRiskApiErrorMessage(err, 'Gagal menghapus rincian.')
      if (isSuperadmin && isValidationBlockerError(err)) {
        const targetId = nodeToDelete.id
        setNodeToDelete(null)
        openForceDelete({
          type: 'konteks-operasional-item',
          id: targetId,
          blockerMessage: msg,
          onSuccess: onRefresh,
        })
        return
      }
      toast.error(msg)
    } finally {
      setIsDeleting(false)
    }
  }

  async function handleOpenRowRca(risk: IdentifikasiRisikoOpdOperasionalItem) {
    try {
      const rca = await resolveRowRca('3c', risk)
      setActiveRca(rca)
      setIsRcaDialogOpen(true)
    } catch (err: unknown) {
      toast.error(extractRiskApiErrorMessage(err, 'Gagal memuat form analisis RCA untuk risiko ini.'))
    }
  }

  return (
    <div className='min-w-0 space-y-4'>
      {/* Toolbar */}
      <div className='flex flex-col gap-3 rounded-lg border bg-card p-3 sm:p-4 sm:flex-row sm:items-center sm:justify-between'>
        <div className='space-y-0.5'>
          <h3 className='text-sm font-bold text-foreground flex flex-wrap items-center gap-2'>
            <span>Hirarki Program, Kegiatan, Sub-Kegiatan &amp; Risiko Operasional (3C)</span>
            <Badge variant='outline' className='text-xs font-mono font-semibold'>
              {items.length} Risiko
            </Badge>
          </h3>
          <p className='text-xs text-muted-foreground'>
            Program, Kegiatan, dan Sub-Kegiatan dapat ditambah secara dinamis dan otomatis tersinkronisasi dengan Form 2C.
          </p>
        </div>

        <div className='flex flex-wrap items-center gap-2'>
          {canEdit && (
            <>
              <Button
                type='button'
                size='sm'
                variant='outline'
                onClick={() => onAddKonteksNode('program', null)}
                className='text-xs h-8 gap-1.5 font-semibold'
              >
                <FolderTree className='h-3.5 w-3.5 text-primary' />
                Tambah Program
              </Button>
              <Button
                type='button'
                size='sm'
                onClick={() => onAddRisk()}
                className='text-xs h-8 gap-1.5 font-semibold'
              >
                <Plus className='h-3.5 w-3.5' />
                Tambah Risiko Baru
              </Button>
            </>
          )}
        </div>
      </div>

      {/* Search */}
      <div className='relative max-w-md'>
        <Search className='absolute left-3 top-2.5 h-4 w-4 text-muted-foreground' />
        <Input
          aria-label='Cari program, kegiatan, sub-kegiatan, atau risiko'
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          placeholder='Cari program, kegiatan, kode, atau pernyataan risiko...'
          className='pl-9 text-xs h-9'
        />
      </div>

      {/* Program -> Kegiatan -> Sub-Kegiatan -> Risks Tree */}
      {filteredPrograms.length === 0 && unassignedRisks.length === 0 ? (
        <div className='rounded-lg border bg-card p-8 text-center space-y-2 text-xs text-muted-foreground'>
          <FolderOpen className='h-8 w-8 mx-auto text-muted-foreground/50' />
          <p className='font-semibold text-foreground'>Belum ada Program/Kegiatan/Sub-Kegiatan atau Risiko Operasional.</p>
          {canEdit && (
            <Button
              type='button'
              variant='outline'
              size='sm'
              onClick={() => onAddKonteksNode('program', null)}
              className='gap-1.5 text-xs mt-1'
            >
              <Plus className='h-3.5 w-3.5' />
              Tambah Program Pertama
            </Button>
          )}
        </div>
      ) : (
        <div className='space-y-4'>
          {filteredPrograms.map((prog) => {
            const isProgCollapsed = Boolean(collapsedIds[prog.id])
            const progRisks = risksByTarget.get(prog.id) || []
            const progIndikators = prog.indikators || []

            return (
              <div key={prog.id} className='rounded-lg border bg-card overflow-hidden shadow-2xs'>
                {/* Program Header */}
                <div className='bg-primary/5 border-b px-3.5 py-3 flex flex-col gap-2 lg:flex-row lg:items-center lg:justify-between'>
                  <div className='flex items-start gap-2 min-w-0'>
                    <button
                      type='button'
                      onClick={() => toggleCollapse(prog.id)}
                      className='mt-0.5 text-muted-foreground hover:text-foreground shrink-0'
                      aria-label='Toggle Program'
                    >
                      {isProgCollapsed ? <ChevronRight className='h-4 w-4' /> : <ChevronDown className='h-4 w-4' />}
                    </button>
                    <div className='min-w-0 space-y-1'>
                      <div className='flex flex-wrap items-center gap-1.5'>
                        <Badge variant='outline' className='font-mono text-[11px] font-bold border-primary/40 text-primary bg-background'>
                          Program {prog.kode}
                        </Badge>
                        <span className='text-xs sm:text-sm font-bold text-foreground'>{prog.nama}</span>
                      </div>
                      {progIndikators.map((ind, idx) => (
                        <p key={ind.id || `p-ind-${prog.id}-${idx}`} className='text-[11px] text-muted-foreground'>
                          Indikator{progIndikators.length > 1 ? ` ${idx + 1}` : ''}: {ind.indikator} (Target: {ind.target}{ind.satuan ? ` ${ind.satuan}` : ''})
                        </p>
                      ))}
                    </div>
                  </div>

                  {canEdit && (
                    <div className='flex flex-wrap items-center gap-1.5 shrink-0 pl-6 lg:pl-0'>
                      <Button type='button' size='sm' variant='outline' onClick={() => onAddRisk(prog.id)} className='h-7 px-2 text-[11px] gap-1'>
                        <Plus className='h-3 w-3' /> Risiko Program
                      </Button>
                      <Button type='button' size='sm' variant='outline' onClick={() => onAddKonteksNode('kegiatan', prog)} className='h-7 px-2 text-[11px] gap-1'>
                        <Target className='h-3 w-3 text-emerald-600' /> + Kegiatan
                      </Button>
                      <Button type='button' size='sm' variant='ghost' onClick={() => onEditKonteksNode(prog)} className='h-7 px-2 text-[11px]'>
                        Edit
                      </Button>
                      <Button type='button' size='sm' variant='ghost' onClick={() => setNodeToDelete(prog)} className='h-7 px-2 text-[11px] text-destructive hover:text-destructive'>
                        Hapus
                      </Button>
                    </div>
                  )}
                </div>

                {/* Program Body */}
                {!isProgCollapsed && (
                  <div className='p-3.5 space-y-3 bg-muted/10'>
                    {progRisks.length > 0 && (
                      <div className='space-y-2 pl-2 border-l-2 border-primary/30'>
                        {progRisks.map((risk) => (
                          <RiskItemRow
                            key={risk.id}
                            item={risk}
                            canEdit={canEdit}
                            onEdit={onEditRisk}
                            onDelete={setRiskToDelete}
                            onOpenRca={() => void handleOpenRowRca(risk)}
                          />
                        ))}
                      </div>
                    )}

                    {(prog.children || []).length === 0 && progRisks.length === 0 && (
                      <p className='text-xs text-muted-foreground italic px-2'>
                        Belum ada Kegiatan atau Risiko pada Program ini.
                      </p>
                    )}

                    {(prog.children || []).map((keg) => {
                      const isKegCollapsed = Boolean(collapsedIds[keg.id])
                      const kegRisks = risksByTarget.get(keg.id) || []
                      const kegIndikators = keg.indikators || []

                      return (
                        <div key={keg.id} className='rounded-md border bg-background overflow-hidden'>
                          <div className='bg-emerald-500/5 border-b px-3 py-2.5 flex flex-col gap-2 lg:flex-row lg:items-center lg:justify-between'>
                            <div className='flex items-start gap-2 min-w-0'>
                              <button
                                type='button'
                                onClick={() => toggleCollapse(keg.id)}
                                className='mt-0.5 text-muted-foreground hover:text-foreground shrink-0'
                                aria-label='Toggle Kegiatan'
                              >
                                {isKegCollapsed ? <ChevronRight className='h-4 w-4' /> : <ChevronDown className='h-4 w-4' />}
                              </button>
                              <div className='min-w-0 space-y-0.5'>
                                <div className='flex flex-wrap items-center gap-1.5'>
                                  <Badge variant='outline' className='font-mono text-[10px] font-bold border-emerald-500/40 text-emerald-700 dark:text-emerald-400'>
                                    Kegiatan {keg.kode}
                                  </Badge>
                                  <span className='text-xs font-semibold text-foreground'>{keg.nama}</span>
                                </div>
                                {kegIndikators.map((ind, idx) => (
                                  <p key={ind.id || `k-ind-${keg.id}-${idx}`} className='text-[11px] text-muted-foreground'>
                                    Indikator{kegIndikators.length > 1 ? ` ${idx + 1}` : ''}: {ind.indikator} (Target: {ind.target}{ind.satuan ? ` ${ind.satuan}` : ''})
                                  </p>
                                ))}
                              </div>
                            </div>

                            {canEdit && (
                              <div className='flex flex-wrap items-center gap-1.5 shrink-0 pl-6 lg:pl-0'>
                                <Button type='button' size='sm' variant='outline' onClick={() => onAddRisk(keg.id)} className='h-7 px-2 text-[11px] gap-1'>
                                  <Plus className='h-3 w-3' /> Risiko Kegiatan
                                </Button>
                                <Button type='button' size='sm' variant='outline' onClick={() => onAddKonteksNode('sub_kegiatan', keg)} className='h-7 px-2 text-[11px] gap-1'>
                                  <FileText className='h-3 w-3 text-blue-600' /> + Sub-Kegiatan
                                </Button>
                                <Button type='button' size='sm' variant='ghost' onClick={() => onEditKonteksNode(keg)} className='h-7 px-2 text-[11px]'>
                                  Edit
                                </Button>
                                <Button type='button' size='sm' variant='ghost' onClick={() => setNodeToDelete(keg)} className='h-7 px-2 text-[11px] text-destructive hover:text-destructive'>
                                  Hapus
                                </Button>
                              </div>
                            )}
                          </div>

                          {!isKegCollapsed && (
                            <div className='p-3 space-y-2.5'>
                              {kegRisks.length > 0 && (
                                <div className='space-y-2 pl-2 border-l-2 border-emerald-500/30'>
                                  {kegRisks.map((risk) => (
                                    <RiskItemRow
                                      key={risk.id}
                                      item={risk}
                                      canEdit={canEdit}
                                      onEdit={onEditRisk}
                                      onDelete={setRiskToDelete}
                                      onOpenRca={() => void handleOpenRowRca(risk)}
                                    />
                                  ))}
                                </div>
                              )}

                              {(keg.children || []).map((sub) => {
                                const subRisks = risksByTarget.get(sub.id) || []
                                const subIndikators = sub.indikators || []

                                return (
                                  <div key={sub.id} className='rounded border bg-muted/20 p-2.5 space-y-2'>
                                    <div className='flex flex-col gap-1.5 lg:flex-row lg:items-center lg:justify-between'>
                                      <div className='min-w-0 space-y-0.5'>
                                        <div className='flex flex-wrap items-center gap-1.5'>
                                          <Badge variant='outline' className='font-mono text-[10px] border-blue-500/40 text-blue-700 dark:text-blue-400 bg-background'>
                                            Sub-Kegiatan {sub.kode}
                                          </Badge>
                                          <span className='text-xs font-medium text-foreground'>{sub.nama}</span>
                                        </div>
                                        {subIndikators.map((ind, idx) => (
                                          <p key={ind.id || `s-ind-${sub.id}-${idx}`} className='text-[11px] text-muted-foreground'>
                                            Keluaran{subIndikators.length > 1 ? ` ${idx + 1}` : ''}: {ind.indikator} (Target: {ind.target}{ind.satuan ? ` ${ind.satuan}` : ''})
                                          </p>
                                        ))}
                                      </div>

                                      {canEdit && (
                                        <div className='flex flex-wrap items-center gap-1 shrink-0'>
                                          <Button type='button' size='sm' variant='outline' onClick={() => onAddRisk(sub.id)} className='h-7 px-2 text-[11px] gap-1 bg-background'>
                                            <Plus className='h-3 w-3' /> + Risiko
                                          </Button>
                                          <Button type='button' size='sm' variant='ghost' onClick={() => onEditKonteksNode(sub)} className='h-7 px-2 text-[11px]'>
                                            Edit
                                          </Button>
                                          <Button type='button' size='sm' variant='ghost' onClick={() => setNodeToDelete(sub)} className='h-7 px-2 text-[11px] text-destructive hover:text-destructive'>
                                            Hapus
                                          </Button>
                                        </div>
                                      )}
                                    </div>

                                    {subRisks.length > 0 ? (
                                      <div className='space-y-2 pl-2 border-l-2 border-blue-500/30'>
                                        {subRisks.map((risk) => (
                                          <RiskItemRow
                                            key={risk.id}
                                            item={risk}
                                            canEdit={canEdit}
                                            onEdit={onEditRisk}
                                            onDelete={setRiskToDelete}
                                            onOpenRca={() => void handleOpenRowRca(risk)}
                                          />
                                        ))}
                                      </div>
                                    ) : (
                                      <p className='text-[11px] text-muted-foreground italic pl-2'>
                                        Belum ada risiko pada sub-kegiatan ini.
                                      </p>
                                    )}
                                  </div>
                                )
                              })}
                            </div>
                          )}
                        </div>
                      )
                    })}
                  </div>
                )}
              </div>
            )
          })}

          {unassignedRisks.length > 0 && (
            <div className='rounded-lg border bg-card p-3.5 space-y-2'>
              <h4 className='text-xs font-bold text-foreground'>Risiko Lainnya</h4>
              {unassignedRisks.map((risk) => (
                <RiskItemRow
                  key={risk.id}
                  item={risk}
                  canEdit={canEdit}
                  onEdit={onEditRisk}
                  onDelete={setRiskToDelete}
                  onOpenRca={() => void handleOpenRowRca(risk)}
                />
              ))}
            </div>
          )}
        </div>
      )}

      <RiskItemDeleteDialog
        item={riskToDelete}
        title='Hapus Butir Risiko'
        confirmText='Ya, Hapus'
        isLoading={isDeleting}
        onClose={() => setRiskToDelete(null)}
        onConfirm={handleConfirmDeleteRisk}
      />

      <ConfirmDialog
        open={Boolean(nodeToDelete)}
        onOpenChange={(open) => !open && setNodeToDelete(null)}
        title='Hapus Rincian Program / Kegiatan / Sub-Kegiatan'
        desc={
          nodeToDelete ? (
            <span>
              Apakah Anda yakin ingin menghapus <strong>{nodeToDelete.kode} - {nodeToDelete.nama}</strong>? Perubahan ini juga akan memperbarui Form 2C.
            </span>
          ) : (
            ''
          )
        }
        confirmText='Ya, Hapus'
        cancelBtnText='Batal'
        destructive
        isLoading={isDeleting}
        handleConfirm={handleConfirmDeleteNode}
      />

      <ForceDeleteDialog target={forceDeleteTarget} onClose={closeForceDelete} />

      <RcaDialog
        open={isRcaDialogOpen}
        onOpenChange={setIsRcaDialogOpen}
        rca={activeRca}
        penyebabOptions={penyebabOptions}
        canEdit={canEditRca ?? canEdit}
        onSuccess={onRefresh}
      />
    </div>
  )
}
