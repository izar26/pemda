import { useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  AlertTriangle,
  Loader2,
  RefreshCw,
  Save,
  Trash2,
} from 'lucide-react'
import { toast } from 'sonner'
import {
  SearchableSelect,
  type SearchableSelectOption,
} from '@/components/searchable-select'
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { handleServerError } from '@/lib/handle-server-error'
import { masterDataService } from '@/services/master-data-service'
import { surveiService } from '@/services/survei-service'
import { SurveiPageShell } from '@/features/survei/shared/survei-page-shell'
import { useSurveiContext } from '@/features/survei/shared/use-survei-context'
import {
  KelemahanForm,
  type KelemahanDraftItem,
  type KelemahanDraftSumber,
} from './components/kelemahan-form'
import {
  surveiKelemahanQueryKey,
  useSurveiKelemahan,
} from './hooks/use-survei-kelemahan'

function newKey(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID()
  }
  return `tmp-${Date.now()}-${Math.random().toString(16).slice(2)}`
}

function emptyItem(): KelemahanDraftItem {
  return { key: newKey(), uraian_kelemahan: '', klasifikasi_sub_unsur: [] }
}

function emptySumber(): KelemahanDraftSumber {
  return { key: newKey(), master_sumber_data_id: '', items: [emptyItem()] }
}

export function SurveiKelemahanPage() {
  const { periodeId, effectiveOpdId } = useSurveiContext()
  const queryClient = useQueryClient()
  const { data, isLoading, isFetching, refetch } = useSurveiKelemahan(
    periodeId,
    effectiveOpdId
  )

  const { data: urusanResp, isLoading: isLoadingUrusan } = useQuery({
    queryKey: ['master-data', 'urusan-pemerintahan', 'active'],
    queryFn: () =>
      masterDataService.getItems('urusan-pemerintahan', { is_active: true }),
    staleTime: 5 * 60 * 1000,
  })

  const { data: sumberDataResp, isLoading: isLoadingSumber } = useQuery({
    queryKey: ['master-data', 'sumber-data', 'active'],
    queryFn: () =>
      masterDataService.getItems('sumber-data', { is_active: true }),
    staleTime: 5 * 60 * 1000,
  })

  const urusanOptions = useMemo<SearchableSelectOption[]>(() => {
    const list: SearchableSelectOption[] = (urusanResp?.data ?? [])
      .filter((item) => item.is_active)
      .map((item) => ({
        value: String(item.id),
        label: item.kode ? `${item.kode} - ${item.nama}` : item.nama,
      }))

    const savedUrusan = data?.urusan_pemerintahan
    if (savedUrusan && !list.some((opt) => opt.value === savedUrusan.id)) {
      list.unshift({
        value: savedUrusan.id,
        label: savedUrusan.kode
          ? `${savedUrusan.kode} - ${savedUrusan.nama}`
          : savedUrusan.nama,
      })
    }

    return list
  }, [urusanResp?.data, data?.urusan_pemerintahan])

  const sumberOptions = useMemo<SearchableSelectOption[]>(
    () =>
      (sumberDataResp?.data ?? [])
        .filter((item) => item.is_active)
        .map((item) => ({
          value: String(item.id),
          label: item.nama,
          description: item.deskripsi ?? undefined,
        })),
    [sumberDataResp?.data]
  )

  const [sumbers, setSumbers] = useState<KelemahanDraftSumber[]>([])
  const [urusanId, setUrusanId] = useState('')
  const [isDirty, setIsDirty] = useState(false)
  const [confirmDelete, setConfirmDelete] = useState(false)
  const [syncedKey, setSyncedKey] = useState<string | null>(null)
  const syncKey = data
    ? `${periodeId}|${effectiveOpdId}|${data.id ?? 'baru'}|${data.updated_at ?? ''}`
    : null

  if (syncKey && syncKey !== syncedKey) {
    setSyncedKey(syncKey)
    if (data) {
      setSumbers(
        data.sumbers.map((sumber) => ({
          key: newKey(),
          master_sumber_data_id: sumber.master_sumber_data_id ?? '',
          nama_sumber: sumber.nama_sumber,
          items: sumber.items.map((item) => ({
            key: newKey(),
            uraian_kelemahan: item.uraian_kelemahan,
            klasifikasi_sub_unsur: item.klasifikasi_sub_unsur,
          })),
        }))
      )
      setUrusanId(data.master_urusan_pemerintahan_id ?? '')
      setIsDirty(false)
    }
  }

  const totalItems = useMemo(
    () => sumbers.reduce((total, sumber) => total + sumber.items.length, 0),
    [sumbers]
  )

  const canEdit = Boolean(data?.permissions.can_edit)
  const canCreate = Boolean(data?.permissions.can_create)
  const canSave = canEdit || canCreate
  const canDelete = Boolean(data?.permissions.can_delete)

  function mutateSumbers(
    updater: (current: KelemahanDraftSumber[]) => KelemahanDraftSumber[]
  ) {
    setSumbers((current) => updater(current))
    setIsDirty(true)
  }

  const saveMutation = useMutation({
    mutationFn: () =>
      surveiService.saveKelemahan({
        periode_penilaian_id: periodeId ?? undefined,
        opd_id: effectiveOpdId ?? undefined,
        master_urusan_pemerintahan_id: urusanId.trim() === '' ? null : urusanId.trim(),
        sumbers: sumbers.map((sumber) => ({
          master_sumber_data_id: sumber.master_sumber_data_id.trim(),
          items: sumber.items.map((item) => ({
            uraian_kelemahan: item.uraian_kelemahan.trim(),
            klasifikasi_sub_unsur: item.klasifikasi_sub_unsur,
          })),
        })),
      }),
    onSuccess: (saved) => {
      queryClient.setQueryData(
        surveiKelemahanQueryKey(periodeId, effectiveOpdId),
        saved
      )
      setIsDirty(false)
      toast.success('Kelemahan berdasarkan dokumen (1B) berhasil disimpan.')
      void queryClient.invalidateQueries({ queryKey: ['survei', 'simpulan'] })
    },
    onError: handleServerError,
  })

  const deleteMutation = useMutation({
    mutationFn: () =>
      surveiService.deleteKelemahan({
        periode_penilaian_id: periodeId ?? undefined,
        opd_id: effectiveOpdId ?? undefined,
      }),
    onSuccess: async () => {
      setConfirmDelete(false)
      await queryClient.invalidateQueries({
        queryKey: surveiKelemahanQueryKey(periodeId, effectiveOpdId),
      })
      toast.success('Kelemahan berdasarkan dokumen (1B) berhasil dihapus.')
    },
    onError: handleServerError,
  })

  function handleSave() {
    const emptySumber = sumbers.some(
      (sumber) => sumber.master_sumber_data_id.trim() === ''
    )
    if (emptySumber) {
      toast.error('Sumber data wajib dipilih untuk setiap grup.')
      return
    }

    const emptyItem = sumbers.some((sumber) =>
      sumber.items.some((item) => item.uraian_kelemahan.trim() === '')
    )
    if (emptyItem) {
      toast.error('Uraian kelemahan wajib diisi untuk setiap temuan.')
      return
    }

    saveMutation.mutate()
  }

  return (
    <SurveiPageShell
      formCode='1B'
      title='Kelemahan Berdasarkan Dokumen'
      description='Rangkum kelemahan lingkungan pengendalian yang berasal dari dokumen pengawasan, laporan keuangan, dan sumber data lain, lalu klasifikasikan ke sub unsur A-H.'
      actions={
        <Button
          variant='outline'
          size='sm'
          onClick={() => void refetch()}
          disabled={isFetching}
        >
          <RefreshCw className={isFetching ? 'animate-spin' : ''} />
          Muat Ulang
        </Button>
      }
      extraContextField={
        <div className='space-y-1.5'>
          <p className='text-[11px] font-semibold uppercase tracking-wide text-muted-foreground'>
            Urusan Pemerintahan
          </p>
          <SearchableSelect
            id='urusan-kelemahan'
            options={urusanOptions}
            value={urusanId}
            onValueChange={(value) => {
              setUrusanId(value)
              setIsDirty(true)
            }}
            placeholder={
              isLoadingUrusan
                ? 'Memuat urusan pemerintahan...'
                : 'Pilih urusan pemerintahan...'
            }
            searchPlaceholder='Cari kode atau nama urusan...'
            emptyMessage='Urusan pemerintahan tidak ditemukan.'
            disabled={!canSave || isLoadingUrusan}
          />
        </div>
      }
    >
      {isLoading ? (
        <div className='space-y-4'>
          <Skeleton className='h-24 w-full rounded-xl' />
          <Skeleton className='h-80 w-full rounded-xl' />
        </div>
      ) : (
        <div className='space-y-4'>
          <p className='text-[11px] text-muted-foreground'>
            {data?.sumbers.length ?? 0} sumber data, {totalItems} uraian
            kelemahan tersimpan pada periode ini.
          </p>

          <KelemahanForm
            sumbers={sumbers}
            options={data?.sub_unsur_options ?? []}
            sumberOptions={sumberOptions}
            isLoadingSumber={isLoadingSumber}
            canEdit={canSave}
            onAddSumber={() =>
              mutateSumbers((current) => [...current, emptySumber()])
            }
            onRemoveSumber={(sumberKey) =>
              mutateSumbers((current) =>
                current.filter((sumber) => sumber.key !== sumberKey)
              )
            }
            onChangeSumberId={(sumberKey, value) =>
              mutateSumbers((current) =>
                current.map((sumber) =>
                  sumber.key === sumberKey
                    ? { ...sumber, master_sumber_data_id: value, nama_sumber: undefined }
                    : sumber
                )
              )
            }
            onAddItem={(sumberKey) =>
              mutateSumbers((current) =>
                current.map((sumber) =>
                  sumber.key === sumberKey
                    ? { ...sumber, items: [...sumber.items, emptyItem()] }
                    : sumber
                )
              )
            }
            onRemoveItem={(sumberKey, itemKey) =>
              mutateSumbers((current) =>
                current.map((sumber) =>
                  sumber.key === sumberKey
                    ? {
                        ...sumber,
                        items: sumber.items.filter(
                          (item) => item.key !== itemKey
                        ),
                      }
                    : sumber
                )
              )
            }
            onChangeItemUraian={(sumberKey, itemKey, value) =>
              mutateSumbers((current) =>
                current.map((sumber) =>
                  sumber.key === sumberKey
                    ? {
                        ...sumber,
                        items: sumber.items.map((item) =>
                          item.key === itemKey
                            ? { ...item, uraian_kelemahan: value }
                            : item
                        ),
                      }
                    : sumber
                )
              )
            }
            onToggleKlasifikasi={(sumberKey, itemKey, subUnsur) =>
              mutateSumbers((current) =>
                current.map((sumber) =>
                  sumber.key === sumberKey
                    ? {
                        ...sumber,
                        items: sumber.items.map((item) => {
                          if (item.key !== itemKey) return item
                          const exists =
                            item.klasifikasi_sub_unsur.includes(subUnsur)
                          return {
                            ...item,
                            klasifikasi_sub_unsur: exists
                              ? item.klasifikasi_sub_unsur.filter(
                                  (value) => value !== subUnsur
                                )
                              : [...item.klasifikasi_sub_unsur, subUnsur],
                          }
                        }),
                      }
                    : sumber
                )
              )
            }
          />

          {canSave ? (
            <div className='flex flex-wrap items-center justify-end gap-2'>
              <Button
                size='sm'
                onClick={handleSave}
                disabled={saveMutation.isPending}
              >
                {saveMutation.isPending ? (
                  <Loader2 className='animate-spin' />
                ) : (
                  <Save />
                )}
                Simpan Kelemahan
              </Button>
              {canDelete && data?.id ? (
                <Button
                  size='sm'
                  variant='destructive'
                  onClick={() => setConfirmDelete(true)}
                >
                  <Trash2 />
                  Hapus
                </Button>
              ) : null}
            </div>
          ) : (
            <p className='rounded-lg border bg-muted/40 px-3 py-2 text-xs text-muted-foreground'>
              Anda hanya dapat melihat data ini. Pengisian dibatasi oleh
              periode yang telah berakhir atau hak akses akun.
            </p>
          )}

          {canSave && isDirty ? (
            <div className='sticky bottom-4 z-30 mx-auto flex w-full max-w-2xl items-center gap-2.5 rounded-xl border border-amber-500/40 bg-background/95 px-4 py-3 text-xs shadow-lg backdrop-blur-md'>
              <AlertTriangle className='h-4 w-4 shrink-0 text-amber-500' />
              <p className='font-semibold'>Perubahan belum disimpan</p>
            </div>
          ) : null}
        </div>
      )}

      <AlertDialog open={confirmDelete} onOpenChange={setConfirmDelete}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>
              Hapus kelemahan berdasarkan dokumen (1B)?
            </AlertDialogTitle>
            <AlertDialogDescription>
              Seluruh sumber data dan uraian kelemahan untuk OPD dan periode
              ini akan dihapus permanen. Tindakan ini tercatat pada log audit.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={deleteMutation.isPending}>
              Batal
            </AlertDialogCancel>
            <AlertDialogAction
              onClick={(event) => {
                event.preventDefault()
                deleteMutation.mutate()
              }}
              disabled={deleteMutation.isPending}
            >
              {deleteMutation.isPending ? (
                <Loader2 className='animate-spin' />
              ) : (
                <Trash2 />
              )}
              Hapus
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </SurveiPageShell>
  )
}
