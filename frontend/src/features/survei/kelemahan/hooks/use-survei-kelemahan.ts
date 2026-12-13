import { useQuery } from '@tanstack/react-query'
import { surveiService } from '@/services/survei-service'

export function surveiKelemahanQueryKey(
  periodeId: string | null,
  opdId: string | null
) {
  return ['survei', 'kelemahan', periodeId, opdId] as const
}

export function useSurveiKelemahan(
  periodeId: string | null,
  opdId: string | null
) {
  return useQuery({
    queryKey: surveiKelemahanQueryKey(periodeId, opdId),
    queryFn: () =>
      surveiService.getKelemahan({
        periode_penilaian_id: periodeId ?? undefined,
        opd_id: opdId ?? undefined,
      }),
    enabled: Boolean(periodeId && opdId),
    staleTime: 30 * 1000,
  })
}
