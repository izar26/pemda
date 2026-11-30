import {
  ArrowDown,
  ArrowUp,
  ChevronDown,
  ChevronRight,
  Edit,
  GripVertical,
  Plus,
  Trash2,
} from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Switch } from '@/components/ui/switch'
import { cn } from '@/lib/utils'
import type {
  MasterDataBaseItem,
  MasterSubUnsurSpipItem,
} from '@/types/master-data'
import { SpipSubUnsurRow } from './spip-sub-unsur-row'

interface SpipUnsurCardProps {
  unsur: MasterDataBaseItem
  isFirst: boolean
  isLast: boolean
  isExpanded: boolean
  canReorder: boolean
  canCreate: boolean
  canEdit: boolean
  canDelete: boolean
  isToggling: boolean
  draggedUnsurId: string | null
  dragOverUnsurId: string | null
  draggedSubId: string | null
  dragOverSubId: string | null
  onSetDraggedUnsurId: (id: string | null) => void
  onSetDragOverUnsurId: (id: string | null) => void
  onSetDraggedSubId: (id: string | null) => void
  onSetDragOverSubId: (id: string | null) => void
  onToggleExpand: () => void
  onReorderUnsur: (sourceId: string, targetId: string) => void
  onMoveUpUnsur: () => void
  onMoveDownUnsur: () => void
  onToggleUnsurActive: () => void
  onAddSubUnsur: () => void
  onEditUnsur: () => void
  onDeleteUnsur: () => void
  onReorderSubUnsur: (unsurId: string, sourceId: string, targetId: string) => void
  onMoveUpSubUnsur: (subId: string) => void
  onMoveDownSubUnsur: (subId: string) => void
  onToggleSubActive: (subId: string) => void
  onEditSubUnsur: (sub: MasterSubUnsurSpipItem) => void
  onDeleteSubUnsur: (sub: MasterSubUnsurSpipItem) => void
}

export function SpipUnsurCard({
  unsur,
  isFirst,
  isLast,
  isExpanded,
  canReorder,
  canCreate,
  canEdit,
  canDelete,
  isToggling,
  draggedUnsurId,
  dragOverUnsurId,
  draggedSubId,
  dragOverSubId,
  onSetDraggedUnsurId,
  onSetDragOverUnsurId,
  onSetDraggedSubId,
  onSetDragOverSubId,
  onToggleExpand,
  onReorderUnsur,
  onMoveUpUnsur,
  onMoveDownUnsur,
  onToggleUnsurActive,
  onAddSubUnsur,
  onEditUnsur,
  onDeleteUnsur,
  onReorderSubUnsur,
  onMoveUpSubUnsur,
  onMoveDownSubUnsur,
  onToggleSubActive,
  onEditSubUnsur,
  onDeleteSubUnsur,
}: SpipUnsurCardProps) {
  const subList = unsur.sub_unsurs || []

  return (
    <div
      draggable={canReorder}
      onDragStart={(e) => {
        if (!canReorder) return
        onSetDraggedUnsurId(unsur.id)
        e.dataTransfer.effectAllowed = 'move'
      }}
      onDragOver={(e) => {
        if (!canReorder || !draggedUnsurId || draggedUnsurId === unsur.id) return
        e.preventDefault()
        onSetDragOverUnsurId(unsur.id)
      }}
      onDragLeave={() => {
        onSetDragOverUnsurId(null)
      }}
      onDrop={(e) => {
        if (!canReorder || !draggedUnsurId || draggedUnsurId === unsur.id) return
        e.preventDefault()
        onReorderUnsur(draggedUnsurId, unsur.id)
        onSetDraggedUnsurId(null)
        onSetDragOverUnsurId(null)
      }}
      onDragEnd={() => {
        onSetDraggedUnsurId(null)
        onSetDragOverUnsurId(null)
      }}
      className={cn(
        'rounded-md border bg-card shadow-2xs overflow-hidden transition-all',
        draggedUnsurId === unsur.id && 'opacity-40 bg-muted/60',
        dragOverUnsurId === unsur.id && 'border-t-2 border-primary bg-primary/5'
      )}
    >
      <div
        className={`flex flex-col sm:flex-row sm:items-center justify-between p-3.5 sm:px-4 gap-3 cursor-pointer select-none transition-colors ${
          isExpanded ? 'bg-muted/30 border-b' : 'hover:bg-muted/20'
        }`}
        onClick={onToggleExpand}
      >
        <div className='flex items-center gap-2.5 min-w-0'>
          {canReorder && (
            <div
              className='cursor-grab active:cursor-grabbing text-muted-foreground/60 hover:text-foreground p-0.5'
              title='Tarik untuk ubah urutan unsur'
            >
              <GripVertical className='h-4 w-4' />
            </div>
          )}

          <button
            type='button'
            className='p-1 rounded-md text-muted-foreground hover:text-foreground'
            onClick={(e) => {
              e.stopPropagation()
              onToggleExpand()
            }}
          >
            {isExpanded ? (
              <ChevronDown className='h-4 w-4' />
            ) : (
              <ChevronRight className='h-4 w-4' />
            )}
          </button>

          <Badge
            variant='outline'
            className='h-6 px-2 text-xs font-mono font-bold border-primary/30 text-primary bg-primary/5'
          >
            Unsur {unsur.nomor}
          </Badge>

          <h4 className='font-bold text-sm text-foreground truncate'>
            {unsur.nama}
          </h4>

          <Badge variant='secondary' className='text-[10px] ml-1 shrink-0'>
            {subList.length} Bagian
          </Badge>
        </div>

        <div
          className='flex items-center gap-2 justify-end pl-7 sm:pl-0'
          onClick={(e) => e.stopPropagation()}
        >
          {canReorder && (
            <div className='flex items-center gap-0.5 mr-1'>
              <Button
                variant='ghost'
                size='icon'
                disabled={isFirst}
                className='h-7 w-7 text-muted-foreground hover:text-foreground disabled:opacity-20'
                onClick={onMoveUpUnsur}
                title='Pindah unsur ke atas'
              >
                <ArrowUp className='h-3.5 w-3.5' />
              </Button>
              <Button
                variant='ghost'
                size='icon'
                disabled={isLast}
                className='h-7 w-7 text-muted-foreground hover:text-foreground disabled:opacity-20'
                onClick={onMoveDownUnsur}
                title='Pindah unsur ke bawah'
              >
                <ArrowDown className='h-3.5 w-3.5' />
              </Button>
            </div>
          )}

          <div className='flex items-center gap-1.5 mr-2'>
            <Switch
              checked={unsur.is_active}
              onCheckedChange={onToggleUnsurActive}
              disabled={!canEdit || isToggling}
              className='data-[state=checked]:bg-emerald-600 scale-90'
            />
            <Badge
              variant='outline'
              className={`text-[10px] font-medium ${
                unsur.is_active
                  ? 'border-emerald-300 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-300'
                  : 'border-muted-foreground/30 bg-muted/40 text-muted-foreground'
              }`}
            >
              {unsur.is_active ? 'Aktif' : 'Nonaktif'}
            </Badge>
          </div>

          {canCreate && (
            <Button
              variant='outline'
              size='sm'
              className='h-7 text-[11px] gap-1 px-2 border-primary/20 text-primary hover:bg-primary/10'
              onClick={onAddSubUnsur}
            >
              <Plus className='h-3 w-3' />
              Tambah Bagian
            </Button>
          )}

          {canEdit && (
            <Button
              variant='ghost'
              size='icon'
              className='h-7 w-7 text-muted-foreground hover:text-foreground'
              onClick={onEditUnsur}
            >
              <Edit className='h-3.5 w-3.5' />
            </Button>
          )}

          {canDelete && (
            <Button
              variant='ghost'
              size='icon'
              className='h-7 w-7 text-muted-foreground hover:text-destructive'
              onClick={onDeleteUnsur}
            >
              <Trash2 className='h-3.5 w-3.5' />
            </Button>
          )}
        </div>
      </div>

      {isExpanded && (
        <div className='p-3 sm:p-4 bg-card'>
          {subList.length === 0 ? (
            <div className='p-4 text-center rounded-lg border border-dashed text-xs text-muted-foreground'>
              Belum ada bagian sub-unsur untuk unsur ini. Klik &quot;Tambah
              Bagian&quot; untuk menambahkan.
            </div>
          ) : (
            <div className='divide-y rounded-md border overflow-hidden'>
              {subList.map((sub, idx) => (
                <SpipSubUnsurRow
                  key={sub.id}
                  unsurId={unsur.id}
                  sub={sub}
                  index={idx}
                  isFirst={idx === 0}
                  isLast={idx === subList.length - 1}
                  canReorder={canReorder}
                  canEdit={canEdit}
                  canDelete={canDelete}
                  isToggling={isToggling}
                  draggedSubId={draggedSubId}
                  dragOverSubId={dragOverSubId}
                  onSetDraggedSubId={onSetDraggedSubId}
                  onSetDragOverSubId={onSetDragOverSubId}
                  onReorderSubUnsur={onReorderSubUnsur}
                  onMoveUp={() => onMoveUpSubUnsur(sub.id)}
                  onMoveDown={() => onMoveDownSubUnsur(sub.id)}
                  onToggleActive={() => onToggleSubActive(sub.id)}
                  onEdit={() => onEditSubUnsur(sub)}
                  onDelete={() => onDeleteSubUnsur(sub)}
                />
              ))}
            </div>
          )}
        </div>
      )}
    </div>
  )
}
