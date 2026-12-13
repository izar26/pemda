import { useQuery } from '@tanstack/react-query'
import { surveiService } from '@/services/survei-service'

export function surveiSimpulanQueryKey(
  periodeId: string | null,
  opdId: string | null
) {
  return ['survei', 'simpulan', periodeId, opdId] as const
}

export function useSurveiSimpulan(
  periodeId: string | null,
  opdId: string | null
) {
  return useQuery({
    queryKey: surveiSimpulanQueryKey(periodeId, opdId),
    queryFn: () =>
      surveiService.getSimpulan({
        periode_penilaian_id: periodeId ?? undefined,
        opd_id: opdId ?? undefined,
      }),
    enabled: Boolean(periodeId && opdId),
    staleTime: 30 * 1000,
  })
}
