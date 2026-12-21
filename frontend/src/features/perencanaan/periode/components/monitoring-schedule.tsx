import { isAxiosError } from 'axios'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import type { PeriodePenilaianItem } from '@/types/perencanaan'
import { toast } from 'sonner'
import { apiClient } from '@/lib/api-client'
import { usePermissions } from '@/hooks/use-permissions'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'

export function MonitoringSchedule({
  period: p,
}: {
  period: PeriodePenilaianItem
}) {
  const { hasPermission } = usePermissions()
  const client = useQueryClient()
  const save = useMutation({
    mutationFn: (data: FormData) =>
      apiClient.patch(
        '/perencanaan/periode/' + p.id + '/monitoring',
        Object.fromEntries(data)
      ),
    onSuccess: async () => {
      toast.success('Jadwal pemantauan tersimpan.')
      await client.invalidateQueries()
    },
    onError: (e) =>
      toast.error(
        isAxiosError<{ message: string }>(e)
          ? (e.response?.data.message ?? e.message)
          : 'Gagal mengatur jadwal.'
      ),
  })
  const start = p.monitoring_tanggal_mulai
  const end = p.monitoring_tanggal_akhir
  const extension = p.monitoring_tanggal_perpanjangan
  const year = Number(p.tahun_penilaian)
  return (
    <details
      className='rounded-lg border p-3 text-sm'
      key={[start, end, extension].join('/')}
    >
      <summary className='cursor-pointer font-medium'>
        Pemantauan {year - 1} ·{' '}
        {start ? start + ' sampai ' + (extension ?? end) : 'Belum dijadwalkan'}
      </summary>
      {hasPermission('periode.monitoring_schedule') && !extension && (
        <form
          className='mt-3 flex flex-wrap items-end gap-3'
          onSubmit={(e) => {
            e.preventDefault()
            save.mutate(new FormData(e.currentTarget))
          }}
        >
          <label>
            Mulai
            <Input
              required
              type='date'
              name='start'
              defaultValue={start ?? year + '-01-02'}
            />
          </label>
          <label>
            Selesai
            <Input
              required
              type='date'
              name='end'
              defaultValue={end ?? year + '-03-31'}
            />
          </label>
          <Button disabled={save.isPending}>Simpan jadwal</Button>
        </form>
      )}
      {hasPermission('periode.monitoring_extend') && end && (
        <form
          className='mt-3 flex flex-wrap items-end gap-3'
          onSubmit={(e) => {
            e.preventDefault()
            save.mutate(new FormData(e.currentTarget))
          }}
        >
          <label>
            Perpanjang sampai
            <Input required type='date' name='extended_until' />
          </label>
          <label>
            Alasan
            <Input required maxLength={500} name='reason' />
          </label>
          <Button disabled={save.isPending}>Perpanjang</Button>
        </form>
      )}
    </details>
  )
}
