import { useState, useMemo } from 'react'
import { FolderKanban, Loader2, Plus, Save } from 'lucide-react'
import { toast } from 'sonner'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group'
import { SearchableSelect } from '@/components/searchable-select'
import type {
  IdentifikasiRisikoOpdOperasionalItem,
  IdentifikasiRisikoOpdOperasionalMeta,
  KategoriRisikoPemda,
  KonteksOperasionalIndikator,
  KonteksOperasionalItemNode,
  SifatRisiko,
} from '@/types/risiko'
import { risikoService } from '@/services/risiko-service'
import { buildSumberRisikoOptions } from '../../shared/sumber-risiko-options'

interface IdentifikasiOperasionalItemDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  dokumenId: string
  meta: IdentifikasiRisikoOpdOperasionalMeta | null
  itemToEdit?: IdentifikasiRisikoOpdOperasionalItem | null
  defaultTargetId?: string | null
  onSuccess: () => void
}

interface TargetOption {
  value: string
  label: string
  jenisLabel: string
  programNama: string | null
  kegiatanNama: string | null
  indikatorNama: string | null
  indikators: KonteksOperasionalIndikator[]
}

function formatIndikatorText(ind?: KonteksOperasionalIndikator | null): string | null {
  if (!ind) return null
  if (!ind.target) return ind.indikator
  const satuan = ind.satuan ? ` ${ind.satuan}` : ''
  return `${ind.indikator} (Target: ${ind.target}${satuan})`
}

function flattenHierarchyTargets(programs: KonteksOperasionalItemNode[]): TargetOption[] {
  const opts: TargetOption[] = []
  for (const prog of programs) {
    const pInds = prog.indikators || []
    const pLabel = `${prog.kode ? `${prog.kode} ` : ''}${prog.nama}`
    opts.push({
      value: prog.id,
      label: `[Program] ${pLabel}`,
      jenisLabel: 'Program',
      programNama: pLabel,
      kegiatanNama: null,
      indikatorNama: formatIndikatorText(pInds[0]),
      indikators: pInds,
    })
    for (const keg of prog.children || []) {
      const kInds = keg.indikators || []
      const kLabel = `${keg.kode ? `${keg.kode} ` : ''}${keg.nama}`
      opts.push({
        value: keg.id,
        label: `[Kegiatan] ${kLabel}`,
        jenisLabel: 'Kegiatan',
        programNama: pLabel,
        kegiatanNama: kLabel,
        indikatorNama: formatIndikatorText(kInds[0]),
        indikators: kInds,
      })
      for (const sub of keg.children || []) {
        const sInds = sub.indikators || []
        const sLabel = `${sub.kode ? `${sub.kode} ` : ''}${sub.nama}`
        opts.push({
          value: sub.id,
          label: `[Sub-Kegiatan] ${sLabel}`,
          jenisLabel: 'Sub-Kegiatan',
          programNama: pLabel,
          kegiatanNama: kLabel,
          indikatorNama: formatIndikatorText(sInds[0]),
          indikators: sInds,
        })
      }
    }
  }
  return opts
}

const KATEGORI_OPTIONS: KategoriRisikoPemda[] = [
  'Risiko Operasional',
  'Risiko Fraud',
  'Risiko Belanja',
  'Risiko Pendapatan',
  'Risiko Pembiayaan',
  'Risiko Kepatuhan',
  'Risiko Strategis',
  'Risiko Reputasi',
]

const DEFAULT_PROBIS_OPTIONS = [
  'Perencanaan',
  'Penganggaran',
  'Pelaksanaan',
  'Pengadaan / Penatausahaan',
  'Pelaporan',
  'Pengawasan / Evaluasi',
]

export function IdentifikasiOperasionalItemDialog({
  open,
  onOpenChange,
  dokumenId,
  meta,
  itemToEdit,
  defaultTargetId,
  onSuccess,
}: IdentifikasiOperasionalItemDialogProps) {
  const [isSubmitting, setIsSubmitting] = useState(false)

  const [selectedSubKegiatanId, setSelectedSubKegiatanId] = useState<string>('')
  const [selectedIndikatorId, setSelectedIndikatorId] = useState<string>('')

  // Probis & Risk fields
  const [probis, setProbis] = useState<string>('Pelaksanaan')
  const [isCustomProbis, setIsCustomProbis] = useState(false)
  const [customProbisText, setCustomProbisText] = useState<string>('')

  const [kategoriRisiko, setKategoriRisiko] = useState<KategoriRisikoPemda>('Risiko Operasional')
  const [pernyataanRisiko, setPernyataanRisiko] = useState<string>('')
  const [pemilikRisiko, setPemilikRisiko] = useState<string>('')
  const [sifatRisiko, setSifatRisiko] = useState<SifatRisiko>('C')
  const [uraianSebab, setUraianSebab] = useState<string>('')
  const [sumberRisiko, setSumberRisiko] = useState<string>('')
  const [uraianDampak, setUraianDampak] = useState<string>('')
  const [pihakTerkena, setPihakTerkena] = useState<string>('')

  const targetOptions = useMemo<TargetOption[]>(() => {
    const fromTree = flattenHierarchyTargets(meta?.programs_from_2c || [])
    if (fromTree.length > 0) return fromTree
    return (meta?.sub_kegiatans_from_2c || []).map((sub) => ({
      value: sub.id,
      label: `${sub.kode ? `${sub.kode} ` : ''}${sub.nama}`,
      jenisLabel: 'Sub-Kegiatan',
      programNama: sub.program_nama,
      kegiatanNama: sub.kegiatan_nama,
      indikatorNama: sub.indikator_keluaran,
      indikators: [],
    }))
  }, [meta?.programs_from_2c, meta?.sub_kegiatans_from_2c])

  const syncKey = open
    ? `${itemToEdit?.id ?? 'new'}:${defaultTargetId ?? ''}:${targetOptions.length}:${meta ? '1' : '0'}`
    : 'closed'
  const [prevSyncKey, setPrevSyncKey] = useState('closed')

  if (syncKey !== prevSyncKey) {
    setPrevSyncKey(syncKey)
    if (open) {
      if (itemToEdit) {
        const nextNodeId = itemToEdit.operasional_sub_kegiatan_id || ''
        setSelectedSubKegiatanId(nextNodeId)
        const matchedNode = targetOptions.find((t) => t.value === nextNodeId)
        const fallbackIndId = matchedNode?.indikators?.[0]?.id || ''
        setSelectedIndikatorId(
          itemToEdit.konteks_operasional_indikator_id || fallbackIndId
        )

        const knownProbis = (meta?.probis_options || DEFAULT_PROBIS_OPTIONS).includes(itemToEdit.probis)
        if (knownProbis) {
          setProbis(itemToEdit.probis)
          setIsCustomProbis(false)
          setCustomProbisText('')
        } else {
          setProbis('Lainnya')
          setIsCustomProbis(true)
          setCustomProbisText(itemToEdit.probis || '')
        }

        setKategoriRisiko(itemToEdit.kategori_risiko || 'Risiko Operasional')
        setPernyataanRisiko(itemToEdit.pernyataan_risiko || '')
        setPemilikRisiko(itemToEdit.pemilik_risiko || '')
        setSifatRisiko(itemToEdit.sifat_risiko || 'C')
        setUraianSebab(itemToEdit.uraian_sebab || '')
        setSumberRisiko(itemToEdit.sumber_risiko || '')
        setUraianDampak(itemToEdit.uraian_dampak || '')
        setPihakTerkena(itemToEdit.pihak_terkena || '')
      } else {
        const initialNodeId = defaultTargetId || targetOptions[0]?.value || ''
        setSelectedSubKegiatanId(initialNodeId)
        const initialNode = targetOptions.find((t) => t.value === initialNodeId)
        setSelectedIndikatorId(initialNode?.indikators?.[0]?.id || '')
        setProbis('Pelaksanaan')
        setIsCustomProbis(false)
        setCustomProbisText('')
        setKategoriRisiko('Risiko Operasional')
        setPernyataanRisiko('')
        setPemilikRisiko(meta?.pemilik_risiko_options?.[0]?.nama || '')
        setSifatRisiko('C')
        setUraianSebab('')
        setSumberRisiko('')
        setUraianDampak('')
        setPihakTerkena('')
      }
    }
  }

  const subKegiatanOptions = useMemo(
    () => targetOptions.map((opt) => ({ value: opt.value, label: opt.label })),
    [targetOptions]
  )

  const selectedSubKegiatanDetail = useMemo(() => {
    if (!selectedSubKegiatanId) return null
    return targetOptions.find((s) => s.value === selectedSubKegiatanId) || null
  }, [selectedSubKegiatanId, targetOptions])

  const indikatorOptions = useMemo(() => {
    return (selectedSubKegiatanDetail?.indikators || [])
      .filter((ind) => Boolean(ind.id))
      .map((ind) => ({
        value: String(ind.id),
        label: formatIndikatorText(ind) || ind.indikator,
      }))
  }, [selectedSubKegiatanDetail])

  function handleSelectTargetNode(nextNodeId: string) {
    setSelectedSubKegiatanId(nextNodeId)
    const nextNode = targetOptions.find((t) => t.value === nextNodeId)
    setSelectedIndikatorId(nextNode?.indikators?.[0]?.id || '')
  }

  const probisList = meta?.probis_options || DEFAULT_PROBIS_OPTIONS

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault()

    if (!selectedSubKegiatanId) {
      toast.warning('Pilih Program, Kegiatan, atau Sub-Kegiatan terlebih dahulu.')
      return
    }
    if (indikatorOptions.length > 0 && !selectedIndikatorId) {
      toast.warning('Pilih Indikator Kinerja dari Form 2C terlebih dahulu.')
      return
    }
    if (!pemilikRisiko) {
      toast.warning('Pilih pemilik risiko dari master data.')
      return
    }

    const finalProbis = isCustomProbis ? customProbisText.trim() : probis
    if (!finalProbis) {
      toast.warning('Silakan tentukan Proses Bisnis (PROBIS).')
      return
    }

    if (!pernyataanRisiko.trim()) {
      toast.warning('Pernyataan risiko wajib diisi.')
      return
    }

    if (!sifatRisiko) {
      toast.warning('Pilih sifat risiko.')
      return
    }

    try {
      setIsSubmitting(true)

      const payload = {
        operasional_sub_kegiatan_id: selectedSubKegiatanId,
        konteks_operasional_indikator_id: selectedIndikatorId || null,
        sub_kegiatan_kustom: null,
        indikator_keluaran_kustom: null,
        probis: finalProbis,
        kategori_risiko: kategoriRisiko,
        pernyataan_risiko: pernyataanRisiko.trim(),
        pemilik_risiko: pemilikRisiko,
        sifat_risiko: sifatRisiko,
        uraian_sebab: uraianSebab.trim() || null,
        sumber_risiko: sumberRisiko || null,
        uraian_dampak: uraianDampak.trim() || null,
        pihak_terkena: pihakTerkena.trim() || null,
      }

      if (itemToEdit) {
        await risikoService.updateIdentifikasiOperasionalItem(dokumenId, itemToEdit.id, payload)
        toast.success(`Risiko ${itemToEdit.kode_risiko} berhasil diperbarui.`)
      } else {
        const res = await risikoService.storeIdentifikasiOperasionalItem(dokumenId, payload)
        toast.success(`Risiko baru berhasil ditambahkan dengan kode ${res.data.kode_risiko}.`)
      }

      onSuccess()
      onOpenChange(false)
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Gagal menyimpan data risiko.'
      toast.error(msg)
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className='sm:max-w-2xl max-h-[90dvh] flex flex-col p-0 gap-0 overflow-hidden shadow-2xl'>
        <DialogHeader className='px-4 sm:px-6 pt-4 sm:pt-5 pb-3 sm:pb-4 border-b bg-muted/10 shrink-0 text-start'>
          <div className='flex items-center gap-2'>
            <div className='p-2 rounded-md bg-primary/10 text-primary'>
              <FolderKanban className='h-5 w-5' />
            </div>
            <div>
              <DialogTitle className='text-base font-bold'>
                {itemToEdit ? `Ubah Risiko Operasional (${itemToEdit.kode_risiko})` : 'Tambah Risiko Operasional OPD (Form 3C)'}
              </DialogTitle>
              <DialogDescription className='text-xs'>
                Lengkapi identifikasi risiko operasional berdasarkan sub-kegiatan dan proses bisnis perangkat daerah.
              </DialogDescription>
            </div>
          </div>
        </DialogHeader>

        <form id='identifikasi-operasional-form' onSubmit={handleSubmit} className='flex-1 overflow-y-auto px-4 sm:px-6 py-4 min-h-0 space-y-4 text-xs'>
          <div className='space-y-3 rounded-lg border bg-muted/20 p-3.5'>
            <Label className='text-xs font-bold'>1. Program / Kegiatan / Sub-Kegiatan <span className='text-destructive'>*</span></Label>
            {itemToEdit?.sub_kegiatan_kustom && <p className='text-xs text-muted-foreground'>Sub-kegiatan sebelumnya: {itemToEdit.sub_kegiatan_kustom}</p>}
            {itemToEdit?.indikator_keluaran_kustom && <p className='text-xs text-muted-foreground'>Indikator sebelumnya: {itemToEdit.indikator_keluaran_kustom}</p>}
            <SearchableSelect options={subKegiatanOptions} value={selectedSubKegiatanId} onValueChange={handleSelectTargetNode} placeholder='Pilih Program, Kegiatan, atau Sub-Kegiatan...' searchPlaceholder='Cari kode atau nama program/kegiatan/sub-kegiatan...' className='text-xs' />
            {selectedSubKegiatanDetail && (
              <div className='space-y-2 rounded-md border bg-background p-3 text-xs text-muted-foreground'>
                <p><strong className='text-foreground'>Level:</strong> {selectedSubKegiatanDetail.jenisLabel}</p>
                <p><strong className='text-foreground'>Program:</strong> {selectedSubKegiatanDetail.programNama || '-'}</p>
                {selectedSubKegiatanDetail.kegiatanNama && (
                  <p><strong className='text-foreground'>Kegiatan:</strong> {selectedSubKegiatanDetail.kegiatanNama}</p>
                )}
                {indikatorOptions.length > 0 ? (
                  <div className='space-y-1.5 pt-1 border-t'>
                    <Label className='text-xs font-bold text-foreground'>
                      Indikator Kinerja (Form 2C) <span className='text-destructive'>*</span>
                    </Label>
                    <SearchableSelect
                      options={indikatorOptions}
                      value={selectedIndikatorId}
                      onValueChange={setSelectedIndikatorId}
                      placeholder='Pilih Indikator Kinerja...'
                      searchPlaceholder='Cari indikator kinerja...'
                      allowClear={false}
                      className='text-xs'
                    />
                  </div>
                ) : (
                  <p><strong className='text-foreground'>Indikator / Keluaran:</strong> {selectedSubKegiatanDetail.indikatorNama || 'Belum tersedia'}</p>
                )}
              </div>
            )}
            {subKegiatanOptions.length === 0 && <p className='text-xs text-amber-600'>Tambahkan Program, Kegiatan, atau Sub-Kegiatan di Form 3C atau Form 2C terlebih dahulu.</p>}
          </div>

          {/* SECTION 2: PROBIS & KATEGORI RISIKO */}
          <div className='grid grid-cols-1 sm:grid-cols-2 gap-3.5 min-w-0'>
            {/* PROBIS (Proses Bisnis) */}
            <div className='space-y-1.5'>
              <div className='flex items-center justify-between'>
                <Label className='text-xs font-bold text-foreground'>
                  2. Proses Bisnis (PROBIS) <span className='text-destructive'>*</span>
                </Label>
                <button
                  type='button'
                  onClick={() => setIsCustomProbis(!isCustomProbis)}
                  className='text-[10px] text-primary hover:underline'
                >
                  {isCustomProbis ? 'Pilih Standar' : 'Lainnya / Kustom'}
                </button>
              </div>

              {!isCustomProbis ? (
                <Select value={probis} onValueChange={setProbis}>
                  <SelectTrigger className='text-xs h-9'>
                    <SelectValue placeholder='Pilih PROBIS' />
                  </SelectTrigger>
                  <SelectContent>
                    {probisList.map((item) => (
                      <SelectItem key={item} value={item} className='text-xs'>
                        {item}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              ) : (
                <Input
                  value={customProbisText}
                  onChange={(e) => setCustomProbisText(e.target.value)}
                  placeholder='Masukkan proses bisnis...'
                  className='text-xs h-9'
                />
              )}
            </div>

            {/* Kategori Risiko */}
            <div className='space-y-1.5'>
              <Label className='text-xs font-bold text-foreground'>
                3. Kategori Risiko <span className='text-destructive'>*</span>
              </Label>
              <Select
                value={kategoriRisiko}
                onValueChange={(val) => setKategoriRisiko(val as KategoriRisikoPemda)}
              >
                <SelectTrigger className='text-xs h-9'>
                  <SelectValue placeholder='Pilih Kategori' />
                </SelectTrigger>
                <SelectContent>
                  {KATEGORI_OPTIONS.map((opt) => (
                    <SelectItem key={opt} value={opt} className='text-xs'>
                      {opt}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
          </div>

          {/* SECTION 3: PERNYATAAN RISIKO */}
          <div className='space-y-1.5'>
            <Label className='text-xs font-bold text-foreground'>
              4. Pernyataan Risiko <span className='text-destructive'>*</span>
            </Label>
            <Textarea
              value={pernyataanRisiko}
              onChange={(e) => setPernyataanRisiko(e.target.value)}
              placeholder='Jelaskan potensi peristiwa/kondisi yang dapat menghambat pencapaian target sub-kegiatan...'
              rows={3}
              className='text-xs'
            />
          </div>

          {/* SECTION 4: PEMILIK RISIKO & SIFAT RISIKO */}
          <div className='grid grid-cols-1 sm:grid-cols-2 gap-3.5 min-w-0'>
            <div className='space-y-1.5'>
              <Label className='text-xs font-bold text-foreground'>
                5. Pemilik Risiko <span className='text-destructive'>*</span>
              </Label>
              {itemToEdit?.pemilik_risiko && !(meta?.pemilik_risiko_options || []).some((p) => p.nama === itemToEdit.pemilik_risiko) && (
                <p className='text-xs text-muted-foreground'>Pemilik sebelumnya: {itemToEdit.pemilik_risiko}. Pilih pemilik dari master data.</p>
              )}
              <SearchableSelect
                options={(meta?.pemilik_risiko_options || []).map((p) => ({ value: p.nama, label: p.nama }))}
                value={pemilikRisiko}
                onValueChange={setPemilikRisiko}
                placeholder='Pilih pemilik risiko dari master data'
                className='text-xs'
              />
            </div>

            <div className='space-y-1.5'>
              <Label className='text-xs font-bold text-foreground'>
                6. Sifat Risiko (C / UC) <span className='text-destructive'>*</span>
              </Label>
              <RadioGroup
                value={sifatRisiko}
                onValueChange={(val) => setSifatRisiko(val as SifatRisiko)}
                className='flex items-center gap-4 pt-1.5'
              >
                <div className='flex items-center space-x-2'>
                  <RadioGroupItem value='C' id='sifat-c' />
                  <Label htmlFor='sifat-c' className='text-xs font-medium cursor-pointer'>
                    <strong>C</strong> (Dapat Dikendalikan)
                  </Label>
                </div>
                <div className='flex items-center space-x-2'>
                  <RadioGroupItem value='UC' id='sifat-uc' />
                  <Label htmlFor='sifat-uc' className='text-xs font-medium cursor-pointer'>
                    <strong>UC</strong> (Tidak Dapat Dikendalikan)
                  </Label>
                </div>
              </RadioGroup>
            </div>
          </div>

          {/* SECTION 5: URAIAN SEBAB & SUMBER RISIKO */}
          <div className='grid grid-cols-1 sm:grid-cols-3 gap-3.5 min-w-0'>
            <div className='sm:col-span-2 space-y-1.5'>
              <Label className='text-xs font-bold text-foreground'>
                Uraian Sebab
              </Label>
              <Textarea
                value={uraianSebab}
                onChange={(e) => setUraianSebab(e.target.value)}
                placeholder='Jelaskan penyebab munculnya risiko operasional ini...'
                rows={2}
                className='text-xs'
              />
            </div>

            <div className='space-y-1.5'>
              <Label className='text-xs font-bold text-foreground'>
                Sumber Risiko
              </Label>
              <Select
                value={sumberRisiko || '__empty'}
                onValueChange={(val) => setSumberRisiko(val === '__empty' ? '' : val)}
              >
                <SelectTrigger className='text-xs h-9'>
                  <SelectValue placeholder='Pilih Sumber...' />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value='__empty' className='text-xs'>-- Belum dipilih --</SelectItem>
                  {buildSumberRisikoOptions(
                    meta?.penyebab_risiko_options,
                    itemToEdit?.sumber_risiko
                  ).map((opt) => (
                    <SelectItem key={opt.value} value={opt.value} className='text-xs'>
                      {opt.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
          </div>

          {/* SECTION 6: DAMPAK & PIHAK TERKENA */}
          <div className='grid grid-cols-1 sm:grid-cols-2 gap-3.5 min-w-0'>
            <div className='space-y-1.5'>
              <Label className='text-xs font-bold text-foreground'>
                7. Uraian Dampak
              </Label>
              <Textarea
                value={uraianDampak}
                onChange={(e) => setUraianDampak(e.target.value)}
                placeholder='Dampak finansial, operasional, hukum, atau reputasi...'
                rows={2}
                className='text-xs'
              />
            </div>

            <div className='space-y-1.5'>
              <Label className='text-xs font-bold text-foreground'>
                8. Pihak yang Terkena
              </Label>
              <Input
                value={pihakTerkena}
                onChange={(e) => setPihakTerkena(e.target.value)}
                placeholder='OPD / Masyarakat / Pihak Ketiga'
                className='text-xs h-9'
              />
              <p className='text-[10px] text-muted-foreground'>
                Pihak internal maupun eksternal yang terdampak langsung.
              </p>
            </div>
          </div>

        </form>

        <DialogFooter className='px-4 sm:px-6 py-3 border-t bg-muted/10 shrink-0 flex items-center justify-end gap-2'>
          <Button
            type='button'
            variant='outline'
            size='sm'
            onClick={() => onOpenChange(false)}
            disabled={isSubmitting}
            className='text-xs'
          >
            Batal
          </Button>
          <Button
            type='submit'
            form='identifikasi-operasional-form'
            size='sm'
            disabled={isSubmitting}
            className='text-xs gap-1.5 font-semibold'
          >
            {isSubmitting ? (
              <>
                <Loader2 className='h-3.5 w-3.5 animate-spin' />
                <span>Menyimpan...</span>
              </>
            ) : (
              <>
                {itemToEdit ? <Save className='h-3.5 w-3.5' /> : <Plus className='h-3.5 w-3.5' />}
                <span>{itemToEdit ? 'Simpan Perubahan' : 'Tambahkan Risiko'}</span>
              </>
            )}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
