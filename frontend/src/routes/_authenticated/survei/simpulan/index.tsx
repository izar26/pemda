import { createFileRoute } from '@tanstack/react-router'
import { SurveiSimpulanPage } from '@/features/survei/simpulan'
import {
  SURVEI_PERMISSIONS,
  requireSurveiAccess,
} from '@/features/survei/shared/route-guard'

export const Route = createFileRoute('/_authenticated/survei/simpulan/')({
  beforeLoad: () => {
    requireSurveiAccess(SURVEI_PERMISSIONS.simpulan)
  },
  component: SurveiSimpulanPage,
})
