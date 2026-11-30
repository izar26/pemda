import { ArrowDown, ArrowUp, Edit, GripVertical, Trash2 } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Switch } from '@/components/ui/switch'
import { cn } from '@/lib/utils'
import type { MasterSubUnsurSpipItem } from '@/types/master-data'

interface SpipSubUnsurRowProps {
  unsurId: string
  sub: MasterSubUnsurSpipItem
  index: number
  isFirst: boolean
  isLast: boolean
  canReorder: boolean
  canEdit: boolean
  canDelete: boolean
  isToggling: boolean
  draggedSubId: string | null
  dragOverSubId: string | null
  onSetDraggedSubId: (id: string | null) => void
  onSetDragOverSubId: (id: string | null) => void
  onReorderSubUnsur: (unsurId: string, sourceId: string, targetId: string) => void
  onMoveUp: () => void
  onMoveDown: () => void
  onToggleActive: () => void
  onEdit: () => void
  onDelete: () => void
}

export function SpipSubUnsurRow({
  unsurId,
  sub,
  index,
  isFirst,
  isLast,
  canReorder,
  canEdit,
  canDelete,
  isToggling,
  draggedSubId,
  dragOverSubId,
  onSetDraggedSubId,
  onSetDragOverSubId,
  onReorderSubUnsur,
  onMoveUp,
  onMoveDown,
  onToggleActive,
  onEdit,
  onDelete,
}: SpipSubUnsurRowProps) {
  return (
    <div
      draggable={canReorder}
      onDragStart={(e) => {
        if (!canReorder) return
        e.stopPropagation()
        onSetDraggedSubId(sub.id)
        e.dataTransfer.effectAllowed = 'move'
      }}
      onDragOver={(e) => {
        if (!canReorder || !draggedSubId || draggedSubId === sub.id) return
        e.preventDefault()
        e.stopPropagation()
        onSetDragOverSubId(sub.id)
      }}
      onDragLeave={(e) => {
        e.stopPropagation()
        onSetDragOverSubId(null)
      }}
      onDrop={(e) => {
        if (!canReorder || !draggedSubId || draggedSubId === sub.id) return
        e.preventDefault()
        e.stopPropagation()
        onReorderSubUnsur(unsurId, draggedSubId, sub.id)
        onSetDraggedSubId(null)
        onSetDragOverSubId(null)
      }}
      onDragEnd={(e) => {
        e.stopPropagation()
        onSetDraggedSubId(null)
        onSetDragOverSubId(null)
      }}
      className={cn(
        'flex items-center justify-between p-2.5 sm:px-3 text-xs hover:bg-muted/20 transition-colors',
        draggedSubId === sub.id && 'opacity-40 bg-muted/60',
        dragOverSubId === sub.id && 'border-t-2 border-primary bg-primary/5'
      )}
    >
      <div className='flex items-center gap-2 min-w-0 pr-2'>
        {canReorder && (
          <div
            className='cursor-grab active:cursor-grabbing text-muted-foreground/60 hover:text-foreground p-0.5'
            title='Tarik untuk ubah urutan bagian'
          >
            <GripVertical className='h-3.5 w-3.5' />
          </div>
        )}
        <span className='font-mono text-muted-foreground text-[11px] w-5 text-right'>
          {index + 1}.
        </span>
        <span className='font-medium text-foreground truncate'>{sub.nama}</span>
      </div>

      <div className='flex items-center gap-2 shrink-0'>
        {canReorder && (
          <div className='flex items-center gap-0.5 mr-1'>
            <Button
              variant='ghost'
              size='icon'
              disabled={isFirst}
              className='h-6 w-6 text-muted-foreground hover:text-foreground disabled:opacity-20'
              onClick={onMoveUp}
              title='Pindah bagian ke atas'
            >
              <ArrowUp className='h-3 w-3' />
            </Button>
            <Button
              variant='ghost'
              size='icon'
              disabled={isLast}
              className='h-6 w-6 text-muted-foreground hover:text-foreground disabled:opacity-20'
              onClick={onMoveDown}
              title='Pindah bagian ke bawah'
            >
              <ArrowDown className='h-3 w-3' />
            </Button>
          </div>
        )}

        <Switch
          checked={sub.is_active}
          onCheckedChange={onToggleActive}
          disabled={!canEdit || isToggling}
          className='data-[state=checked]:bg-emerald-600 scale-75'
        />

        <Badge
          variant='outline'
          className={`text-[9px] font-medium ${
            sub.is_active
              ? 'border-emerald-300 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-300'
              : 'border-muted-foreground/30 bg-muted/40 text-muted-foreground'
          }`}
        >
          {sub.is_active ? 'Aktif' : 'Nonaktif'}
        </Badge>

        {canEdit && (
          <Button
            variant='ghost'
            size='icon'
            className='h-6 w-6 text-muted-foreground hover:text-foreground'
            onClick={onEdit}
          >
            <Edit className='h-3 w-3' />
          </Button>
        )}

        {canDelete && (
          <Button
            variant='ghost'
            size='icon'
            className='h-6 w-6 text-muted-foreground hover:text-destructive'
            onClick={onDelete}
          >
            <Trash2 className='h-3 w-3' />
          </Button>
        )}
      </div>
    </div>
  )
}
