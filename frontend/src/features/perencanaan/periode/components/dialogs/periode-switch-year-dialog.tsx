import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { perencanaanService } from '@/services/perencanaan-service'
import type { PeriodePenilaianItem } from '@/types/perencanaan'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { Textarea } from '@/components/ui/textarea'
import { usePermissions } from '@/hooks/use-permissions'
import { announceYearChange } from '@/lib/annual-context'

interface Props {
  open: boolean
  onOpenChange: (open: boolean) => void
  currentRow: PeriodePenilaianItem
  targetYear: number
  onSuccess: () => void
}

export function PeriodeSwitchYearDialog({
  open, onOpenChange, currentRow, targetYear, onSuccess,
}: Props) {
  const { hasPermission } = usePermissions()
  const [reason, setReason] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const [saving, setSaving] = useState(false)
  const { data: active, isFetching, isError, refetch } = useQuery({
    queryKey: ['perencanaan','periode','activation-preview',currentRow.id],
    queryFn: () => perencanaanService.getActivePeriode(),
    enabled: open,
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })
  const pending = active?.pending_submission_count ?? 0
  const override = pending > 0
  const blocked = override && !hasPermission('periode.override_tahun')

  async function activate() {
    if (blocked || saving || isFetching || isError) return
    setSaving(true)
    try {
      const updated = await perencanaanService.switchTahun(currentRow.id, targetYear, {
        expected_active_periode_id: active?.id ?? null,
        ...(override ? {override: true, alasan: reason.trim()} : {}),
      })
      announceYearChange(updated.id)
      toast.success(`Tahun penilaian ${updated.tahun_penilaian} aktif.`)
      onSuccess()
    } catch (err) {
      toast.error(isAxiosError(err) ? err.response?.data?.message ?? 'Aktivasi gagal.' : 'Aktivasi gagal.')
      setConfirmed(false)
      void refetch()
    } finally {
      setSaving(false)
    }
  }

  return <ConfirmDialog open={open} onOpenChange={onOpenChange}
    title={`Aktifkan tahun ${targetYear} untuk seluruh OPD?`}
    desc={isError ? 'Gagal memeriksa tahun aktif. Buka kembali dialog ini.' : isFetching ? 'Memeriksa pengajuan…' :
      <div className="space-y-2">
        <p>{currentRow.nama_periode} · {active?.tahun_penilaian ?? 'Belum aktif'} → {targetYear}</p>
        <p>Data dan jadwal setiap tahun tetap tersimpan. Form tahun sebelumnya akan menjadi hanya-baca.</p>
        {active && <p>{active.affected_opd_count ?? 0} OPD sudah mengisi konteks atau pengajuan. {pending} pengajuan masih diproses.</p>}
        {blocked && <p>Selesaikan pengajuan atau hubungi pemilik izin aktivasi paksa.</p>}
        {currentRow.is_kadaluarsa && <p>Jadwal tahun tujuan sudah berakhir. Pengisian tetap terkunci sampai diperpanjang.</p>}
      </div>}
    destructive={override} showConfirmBtn={!blocked} isLoading={saving}
    disabled={isFetching || isError || active === undefined || (override && (!confirmed || !reason.trim()))}
    confirmText={override ? 'Aktifkan secara paksa' : 'Aktifkan'}
    handleConfirm={activate}>
    {override && !blocked && <div className="space-y-3 text-sm">
      <label>Alasan aktivasi paksa<Textarea value={reason} maxLength={500} onChange={e=>setReason(e.target.value)} /></label>
      <label className="flex gap-2"><input type="checkbox" checked={confirmed} onChange={e=>setConfirmed(e.target.checked)} />Saya memahami dampaknya pada pengajuan berjalan.</label>
    </div>}
  </ConfirmDialog>
}
