import { useQuery } from '@tanstack/react-query'
import { surveiService } from '@/services/survei-service'

export function surveiCeeQueryKey(
  periodeId: string | null,
  opdId: string | null
) {
  return ['survei', 'cee', periodeId, opdId] as const
}

export function useSurveiCee(periodeId: string | null, opdId: string | null) {
  return useQuery({
    queryKey: surveiCeeQueryKey(periodeId, opdId),
    queryFn: () =>
      surveiService.getCee({
        periode_penilaian_id: periodeId ?? undefined,
        opd_id: opdId ?? undefined,
      }),
    enabled: Boolean(periodeId && opdId),
    staleTime: 30 * 1000,
  })
}
