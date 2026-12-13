import { useMemo, useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import {
  AlertTriangle,
  Loader2,
  RefreshCw,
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
import {
  calculateCompleteMode,
  buildSummary,
  hasilFromModus,
} from '@/features/survei/shared/cee-mode'
import { useSurveiContext } from '@/features/survei/shared/use-survei-context'
import type { SurveiCeeJawaban } from '@/types/survei'
import { CeeTable, type ScoreColumn } from './components/cee-table'
import {
  surveiCeeQueryKey,
  useSurveiCee,
} from './hooks/use-survei-cee'

export function SurveiCeePage() {
  const { periodeId, effectiveOpdId } = useSurveiContext()
  const queryClient = useQueryClient()
  const { data, isLoading, isFetching, refetch } = useSurveiCee(
    periodeId,
    effectiveOpdId
  )

  const [rows, setRows] = useState<SurveiCeeJawaban[]>([])
  const [isDirty, setIsDirty] = useState(false)
  const [confirmDelete, setConfirmDelete] = useState(false)
  const [syncedKey, setSyncedKey] = useState<string | null>(null)
  const syncKey = data
    ? `${periodeId}|${effectiveOpdId}|${data.id ?? 'baru'}|${data.updated_at ?? ''}`
    : null

  if (syncKey && syncKey !== syncedKey) {
    setSyncedKey(syncKey)
    if (data) {
      setRows(data.jawabans)
      setIsDirty(false)
    }
  }

  const groups = useMemo(() => data?.instrumen ?? [], [data?.instrumen])
  const summary = useMemo(() => buildSummary(rows, groups), [rows, groups])
  const canEdit = Boolean(data?.permissions.can_edit)
  const canCreate = Boolean(data?.permissions.can_create)
  const canSave = canEdit || canCreate
  const canDelete = Boolean(data?.permissions.can_delete)

  const saveMutation = useMutation({
    mutationFn: () =>
      surveiService.saveCee({
        periode_penilaian_id: periodeId ?? undefined,
        opd_id: effectiveOpdId ?? undefined,
        jawabans: rows.map((row) => ({
          nomor: row.nomor,
          r1: row.r1,
          r2: row.r2,
          r3: row.r3,
          r4: row.r4,
          r5: row.r5,
          r6: row.r6,
        })),
      }),
    onSuccess: (saved) => {
      queryClient.setQueryData(
        surveiCeeQueryKey(periodeId, effectiveOpdId),
        saved
      )
      setIsDirty(false)
      toast.success('Penilaian CEE (1A) berhasil disimpan.')
      void queryClient.invalidateQueries({ queryKey: ['survei', 'simpulan'] })
    },
    onError: handleServerError,
  })

  const deleteMutation = useMutation({
    mutationFn: () =>
      surveiService.deleteCee({
        periode_penilaian_id: periodeId ?? undefined,
        opd_id: effectiveOpdId ?? undefined,
      }),
    onSuccess: async () => {
      setConfirmDelete(false)
      await queryClient.invalidateQueries({
        queryKey: surveiCeeQueryKey(periodeId, effectiveOpdId),
      })
      toast.success('Penilaian CEE (1A) berhasil dihapus.')
    },
    onError: handleServerError,
  })

  function handleChangeScore(
    nomor: number,
    column: ScoreColumn,
    value: number | null
  ) {
    setRows((current) =>
      current.map((row) => {
        if (row.nomor !== nomor) return row
        const next = { ...row, [column]: value }
        const modus = calculateCompleteMode([
          next.r1,
          next.r2,
          next.r3,
          next.r4,
          next.r5,
          next.r6,
        ])
        return { ...next, modus, hasil: hasilFromModus(modus) }
      })
    )
    setIsDirty(true)
  }

  const answeredCount = rows.filter((row) => row.modus !== null).length

  return (
    <SurveiPageShell
      formCode='1A'
      title='Control Environment Evaluation (CEE)'
      description='Nilai lingkungan pengendalian perangkat daerah berdasarkan jawaban responden. Modus dan hasil dihitung otomatis dari enam kolom responden (skor 1-4).'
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
          <div className='flex flex-wrap items-center justify-between gap-4 rounded-xl border bg-card px-4 py-3 shadow-xs'>
            <p className='text-xs text-muted-foreground'>
              {data?.opd.nama ?? '-'} &middot; {data?.periode.nama_periode ?? '-'}
            </p>
            <div className='flex items-center gap-6 text-xs text-muted-foreground'>
              <div>
                <p className='font-semibold text-foreground'>{answeredCount}/37</p>
                <p>Pertanyaan lengkap</p>
              </div>
              <div>
                <p className='font-semibold text-foreground'>
                  {summary.filter((item) => item.hasil === 'Memadai').length}/8
                </p>
                <p>Sub unsur memadai</p>
              </div>
            </div>
          </div>

          <CeeTable
            groups={groups}
            rows={rows}
            canEdit={canSave}
            onChangeScore={handleChangeScore}
          />

          <p className='text-[11px] text-muted-foreground'>
            Modus dihitung jika keenam kolom responden telah terisi. Nilai
            modus 3-4 menghasilkan Memadai, sedangkan 1-2 menghasilkan Tidak
            Memadai. Sub unsur dinyatakan Memadai hanya jika seluruh
            pertanyaannya Memadai.
          </p>

          {canSave && isDirty ? (
            <div className='sticky bottom-4 z-30 mx-auto flex w-full max-w-2xl flex-col gap-3 rounded-xl border border-amber-500/40 bg-background/95 px-4 py-3 shadow-lg backdrop-blur-md sm:flex-row sm:items-center sm:justify-between'>
              <div className='flex items-center gap-2.5 text-xs'>
                <AlertTriangle className='h-4 w-4 shrink-0 text-amber-500' />
                <p className='font-semibold'>Perubahan belum disimpan</p>
              </div>
              <div className='flex items-center gap-2'>
                <Button
                  size='sm'
                  onClick={() => saveMutation.mutate()}
                  disabled={saveMutation.isPending}
                >
                  {saveMutation.isPending ? (
                    <Loader2 className='animate-spin' />
                  ) : (
                    <Save />
                  )}
                  Simpan
                </Button>
              </div>
            </div>
          ) : null}

          {canSave ? (
            <div className='flex flex-wrap items-center justify-end gap-2'>
              <Button
                size='sm'
                onClick={() => saveMutation.mutate()}
                disabled={saveMutation.isPending || !isDirty}
              >
                {saveMutation.isPending ? (
                  <Loader2 className='animate-spin' />
                ) : (
                  <Save />
                )}
                Simpan Penilaian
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
        </div>
      )}

      <AlertDialog open={confirmDelete} onOpenChange={setConfirmDelete}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Hapus penilaian CEE (1A)?</AlertDialogTitle>
            <AlertDialogDescription>
              Seluruh jawaban responden untuk OPD dan periode ini akan dihapus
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
