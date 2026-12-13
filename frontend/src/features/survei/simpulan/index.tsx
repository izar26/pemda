import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import {
  AlertTriangle,
  Loader2,
  RefreshCw,
  RefreshCcw,
  Save,
  Trash2,
} from 'lucide-react'
import { toast } from 'sonner'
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
import { surveiService } from '@/services/survei-service'
import { SurveiPageShell } from '@/features/survei/shared/survei-page-shell'
import { useSurveiContext } from '@/features/survei/shared/use-survei-context'
import type { SurveiSimpulanData } from '@/types/survei'
import {
  SimpulanSourceWarning,
  SimpulanTable,
  type SimpulanDraft,
} from './components/simpulan-table'
import {
  surveiSimpulanQueryKey,
  useSurveiSimpulan,
} from './hooks/use-survei-simpulan'

function draftsFromData(data: SurveiSimpulanData | undefined) {
  const drafts: Record<string, SimpulanDraft> = {}
  data?.items.forEach((item) => {
    drafts[item.sub_unsur] = {
      uraian_survei_persepsi: item.uraian_survei_persepsi ?? '',
      penjelasan: item.penjelasan ?? '',
    }
  })
  return drafts
}

export function SurveiSimpulanPage() {
  const { periodeId, effectiveOpdId } = useSurveiContext()
  const queryClient = useQueryClient()
  const { data, isLoading, isFetching, refetch } = useSurveiSimpulan(
    periodeId,
    effectiveOpdId
  )

  const [drafts, setDrafts] = useState<Record<string, SimpulanDraft>>({})
  const [isDirty, setIsDirty] = useState(false)
  const [confirmDelete, setConfirmDelete] = useState(false)
  const [syncedKey, setSyncedKey] = useState<string | null>(null)
  const syncKey = data
    ? `${periodeId}|${effectiveOpdId}|${data.id ?? 'baru'}|${data.updated_at ?? ''}`
    : null

  if (syncKey && syncKey !== syncedKey) {
    setSyncedKey(syncKey)
    if (data) {
      setDrafts(draftsFromData(data))
      setIsDirty(false)
    }
  }

  const canEdit = Boolean(data?.permissions.can_edit)
  const canCreate = Boolean(data?.permissions.can_create)
  const canSave = canEdit || canCreate
  const canDelete = Boolean(data?.permissions.can_delete)

  function applySaved(saved: SurveiSimpulanData) {
    queryClient.setQueryData(
      surveiSimpulanQueryKey(periodeId, effectiveOpdId),
      saved
    )
    setDrafts(draftsFromData(saved))
    setIsDirty(false)
    void queryClient.invalidateQueries({ queryKey: ['survei', 'simpulan'] })
  }

  const saveMutation = useMutation({
    mutationFn: () =>
      surveiService.saveSimpulan({
        periode_penilaian_id: periodeId ?? undefined,
        opd_id: effectiveOpdId ?? undefined,
        items: (data?.items ?? []).map((item) => {
          const draft = drafts[item.sub_unsur]
          return {
            sub_unsur: item.sub_unsur,
            uraian_survei_persepsi:
              draft && draft.uraian_survei_persepsi.trim() !== ''
                ? draft.uraian_survei_persepsi.trim()
                : null,
            penjelasan:
              draft && draft.penjelasan.trim() !== ''
                ? draft.penjelasan.trim()
                : null,
          }
        }),
      }),
    onSuccess: (saved) => {
      applySaved(saved)
      toast.success('Simpulan survei persepsi (1C) berhasil disimpan.')
    },
    onError: handleServerError,
  })

  const syncMutation = useMutation({
    mutationFn: () =>
      surveiService.synchronizeSimpulan({
        periode_penilaian_id: periodeId ?? undefined,
        opd_id: effectiveOpdId ?? undefined,
      }),
    onSuccess: (saved) => {
      applySaved(saved)
      toast.success('Simpulan berhasil disinkronkan dari Form 1A dan 1B.')
    },
    onError: handleServerError,
  })

  const deleteMutation = useMutation({
    mutationFn: () =>
      surveiService.deleteSimpulan({
        periode_penilaian_id: periodeId ?? undefined,
        opd_id: effectiveOpdId ?? undefined,
      }),
    onSuccess: async () => {
      setConfirmDelete(false)
      await queryClient.invalidateQueries({
        queryKey: surveiSimpulanQueryKey(periodeId, effectiveOpdId),
      })
      toast.success('Simpulan survei persepsi (1C) berhasil dihapus.')
    },
    onError: handleServerError,
  })

  function handleChange(
    subUnsur: string,
    field: keyof SimpulanDraft,
    value: string
  ) {
    setDrafts((current) => {
      const base: SimpulanDraft = current[subUnsur] ?? {
        uraian_survei_persepsi: '',
        penjelasan: '',
      }

      return {
        ...current,
        [subUnsur]: { ...base, [field]: value },
      }
    })
    setIsDirty(true)
  }

  return (
    <SurveiPageShell
      formCode='1C'
      title='Simpulan Survei Persepsi'
      description='Simpulan per sub unsur lingkungan pengendalian. Hasil reviu dokumen (C/D) dan survei persepsi (E) dihitung otomatis dari Form 1B dan 1A; kolom F dan H diisi manual.'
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
    >
      {isLoading ? (
        <div className='space-y-4'>
          <Skeleton className='h-24 w-full rounded-xl' />
          <Skeleton className='h-96 w-full rounded-xl' />
        </div>
      ) : (
        <div className='space-y-4'>
          <SimpulanSourceWarning
            hasCee={Boolean(data?.has_cee)}
            hasKelemahan={Boolean(data?.has_kelemahan)}
            isSyncing={syncMutation.isPending}
          />

          <div className='flex flex-wrap items-center justify-between gap-2 rounded-xl border bg-card p-4 shadow-xs'>
            <div className='text-xs text-muted-foreground'>
              <p className='font-semibold text-foreground'>
                {data?.opd.nama ?? '-'}
              </p>
              <p>
                {data?.periode.nama_periode ?? '-'} &middot;{' '}
                {data?.items.filter((item) => item.simpulan === 'Memadai').length ?? 0}
                /8 sub unsur memadai
              </p>
            </div>
            <div className='flex flex-wrap items-center gap-2'>
              <Button
                variant='outline'
                size='sm'
                onClick={() => syncMutation.mutate()}
                disabled={!canSave || syncMutation.isPending}
              >
                {syncMutation.isPending ? (
                  <Loader2 className='animate-spin' />
                ) : (
                  <RefreshCcw />
                )}
                Sinkronkan dari 1A &amp; 1B
              </Button>
              <Button
                size='sm'
                onClick={() => saveMutation.mutate()}
                disabled={!canSave || saveMutation.isPending}
              >
                {saveMutation.isPending ? (
                  <Loader2 className='animate-spin' />
                ) : (
                  <Save />
                )}
                Simpan Catatan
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
          </div>

          <SimpulanTable
            items={data?.items ?? []}
            drafts={drafts}
            canEdit={canSave}
            onChange={handleChange}
          />

          <p className='text-[11px] text-muted-foreground'>
            Simpulan bernilai Memadai hanya jika reviu dokumen dan survei
            persepsi sama-sama Memadai. Kolom C, D, E, dan G tidak dapat diubah
            manual agar konsisten dengan Form 1A dan 1B.
          </p>

          {canSave && isDirty ? (
            <div className='sticky bottom-4 z-30 mx-auto flex w-full max-w-2xl items-center gap-2.5 rounded-xl border border-amber-500/40 bg-background/95 px-4 py-3 text-xs shadow-lg backdrop-blur-md'>
              <AlertTriangle className='h-4 w-4 shrink-0 text-amber-500' />
              <p className='font-semibold'>Perubahan catatan belum disimpan</p>
            </div>
          ) : null}

          {!canSave ? (
            <p className='rounded-lg border bg-muted/40 px-3 py-2 text-xs text-muted-foreground'>
              Anda hanya dapat melihat data ini. Pengisian dibatasi oleh
              periode yang telah berakhir atau hak akses akun.
            </p>
          ) : null}
        </div>
      )}

      <AlertDialog open={confirmDelete} onOpenChange={setConfirmDelete}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Hapus simpulan survei persepsi (1C)?</AlertDialogTitle>
            <AlertDialogDescription>
              Seluruh catatan simpulan untuk OPD dan periode ini akan dihapus
              permanen. Tindakan ini tercatat pada log audit.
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
