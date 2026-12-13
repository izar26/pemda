import { createFileRoute } from '@tanstack/react-router'
import { SurveiCeePage } from '@/features/survei/cee'
import {
  SURVEI_PERMISSIONS,
  requireSurveiAccess,
} from '@/features/survei/shared/route-guard'

export const Route = createFileRoute('/_authenticated/survei/cee/')({
  beforeLoad: () => {
    requireSurveiAccess(SURVEI_PERMISSIONS.cee)
  },
  component: SurveiCeePage,
})
