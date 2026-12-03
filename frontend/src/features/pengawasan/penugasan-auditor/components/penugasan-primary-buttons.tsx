import { Plus } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { usePeriodeStatus } from '@/hooks/use-periode-status'
import { usePermissions } from '@/hooks/use-permissions'
import { usePenugasan } from './penugasan-provider'

export function PenugasanPrimaryButtons() {
  const { setOpen, setCurrentRow } = usePenugasan()
  const { hasPermission } = usePermissions()
  const { isExpired } = usePeriodeStatus()

  if (!hasPermission('penugasan_evaluator.create') || isExpired) return null

  return (
    <Button
      size='sm'
      className='h-9 gap-1.5 text-xs'
      onClick={() => {
        setCurrentRow(null)
        setOpen('add')
      }}
    >
      <Plus className='h-4 w-4' />
      <span>Tambah Penugasan</span>
    </Button>
  )
}
