import { createFileRoute } from '@tanstack/react-router'
import { SurveiKelemahanPage } from '@/features/survei/kelemahan'
import {
  SURVEI_PERMISSIONS,
  requireSurveiAccess,
} from '@/features/survei/shared/route-guard'

export const Route = createFileRoute('/_authenticated/survei/kelemahan/')({
  beforeLoad: () => {
    requireSurveiAccess(SURVEI_PERMISSIONS.kelemahan)
  },
  component: SurveiKelemahanPage,
})
