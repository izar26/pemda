'use client'

import { Loader2, Plus, RefreshCw, Search } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { usePermissions } from '@/hooks/use-permissions'
import { useMasterData } from './master-data-provider'
import { SpipUnsurCard } from './spip/spip-unsur-card'
import { useSpipReorder } from './spip/use-spip-reorder'

export function MasterSpipTable() {
  const { hasPermission } = usePermissions()
  const canCreate = hasPermission('master.create')
  const canEdit = hasPermission('master.edit')
  const canDelete = hasPermission('master.delete')

  const {
    setOpen,
    setCurrentItem,
    setSelectedEntity,
    setTargetUnsurId,
    setDeleteTarget,
  } = useMasterData()

  const {
    searchTerm,
    setSearchTerm,
    collapsedIds,
    isLoading,
    isRefetching,
    refetch,
    canReorder,
    filteredUnsurs,
    draggedUnsurId,
    setDraggedUnsurId,
    dragOverUnsurId,
    setDragOverUnsurId,
    draggedSubId,
    setDraggedSubId,
    dragOverSubId,
    setDragOverSubId,
    toggleExpand,
    handleReorderUnsur,
    handleMoveUpUnsur,
    handleMoveDownUnsur,
    handleReorderSubUnsur,
    handleMoveUpSubUnsur,
    handleMoveDownSubUnsur,
    toggleMutation,
  } = useSpipReorder(canEdit)

  return (
    <div className='flex flex-1 flex-col gap-4'>
      <div className='flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3'>
        <div className='flex items-center gap-2 flex-1 max-w-sm'>
          <div className='relative w-full'>
            <Search className='absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground' />
            <Input
              placeholder='Cari unsur atau bagian sub-unsur SPIP...'
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
              className='pl-8 h-9 text-xs'
            />
          </div>
          <Button
            variant='outline'
            size='sm'
            onClick={() => refetch()}
            disabled={isLoading || isRefetching}
            className='h-9 px-2.5'
            title='Segarkan data'
          >
            <RefreshCw
              className={`h-3.5 w-3.5 ${isRefetching ? 'animate-spin' : ''}`}
            />
          </Button>
        </div>

        {canCreate && (
          <Button
            size='sm'
            className='h-9 gap-1.5 font-medium text-xs'
            onClick={() => {
              setSelectedEntity({
                key: 'unsur-spip',
                label: 'Unsur SPIP',
                category: 'spip',
              })
              setCurrentItem(null)
              setTargetUnsurId(undefined)
              setOpen('create')
            }}
          >
            <Plus className='h-4 w-4' />
            Tambah Unsur Utama SPIP
          </Button>
        )}
      </div>

      <div className='space-y-3'>
        {isLoading ? (
          <div className='flex flex-col items-center justify-center h-64 gap-2 rounded-lg border bg-card/50'>
            <Loader2 className='h-8 w-8 animate-spin text-primary' />
            <p className='text-xs text-muted-foreground'>
              Memuat struktur Unsur & Sub-Unsur SPIP...
            </p>
          </div>
        ) : filteredUnsurs.length === 0 ? (
          <div className='rounded-lg border bg-card p-12 text-center text-muted-foreground text-sm'>
            {searchTerm
              ? `Tidak ditemukan unsur SPIP yang cocok dengan "${searchTerm}".`
              : 'Belum ada data Unsur SPIP terdaftar.'}
          </div>
        ) : (
          filteredUnsurs.map((unsur, unsurIdx) => (
            <SpipUnsurCard
              key={unsur.id}
              unsur={unsur}
              isFirst={unsurIdx === 0}
              isLast={unsurIdx === filteredUnsurs.length - 1}
              isExpanded={!collapsedIds.has(unsur.id)}
              canReorder={canReorder}
              canCreate={canCreate}
              canEdit={canEdit}
              canDelete={canDelete}
              isToggling={toggleMutation.isPending}
              draggedUnsurId={draggedUnsurId}
              dragOverUnsurId={dragOverUnsurId}
              draggedSubId={draggedSubId}
              dragOverSubId={dragOverSubId}
              onSetDraggedUnsurId={setDraggedUnsurId}
              onSetDragOverUnsurId={setDragOverUnsurId}
              onSetDraggedSubId={setDraggedSubId}
              onSetDragOverSubId={setDragOverSubId}
              onToggleExpand={() => toggleExpand(unsur.id)}
              onReorderUnsur={handleReorderUnsur}
              onMoveUpUnsur={() => handleMoveUpUnsur(unsur.id)}
              onMoveDownUnsur={() => handleMoveDownUnsur(unsur.id)}
              onToggleUnsurActive={() =>
                toggleMutation.mutate({
                  entityKey: 'unsur-spip',
                  id: unsur.id,
                })
              }
              onAddSubUnsur={() => {
                setSelectedEntity({
                  key: 'sub-unsur-spip',
                  label: 'Sub-Unsur SPIP',
                  category: 'spip',
                })
                setCurrentItem(null)
                setTargetUnsurId(unsur.id)
                setOpen('create')
              }}
              onEditUnsur={() => {
                setSelectedEntity({
                  key: 'unsur-spip',
                  label: 'Unsur SPIP',
                  category: 'spip',
                })
                setCurrentItem(unsur)
                setTargetUnsurId(undefined)
                setOpen('edit')
              }}
              onDeleteUnsur={() => {
                setSelectedEntity({
                  key: 'unsur-spip',
                  label: 'Unsur SPIP',
                  category: 'spip',
                })
                setDeleteTarget({
                  entityKey: 'unsur-spip',
                  label: 'Unsur SPIP',
                  id: unsur.id,
                  name: unsur.nama,
                })
                setOpen('delete')
              }}
              onReorderSubUnsur={handleReorderSubUnsur}
              onMoveUpSubUnsur={(subId) =>
                handleMoveUpSubUnsur(unsur.id, subId)
              }
              onMoveDownSubUnsur={(subId) =>
                handleMoveDownSubUnsur(unsur.id, subId)
              }
              onToggleSubActive={(subId) =>
                toggleMutation.mutate({
                  entityKey: 'sub-unsur-spip',
                  id: subId,
                })
              }
              onEditSubUnsur={(sub) => {
                setSelectedEntity({
                  key: 'sub-unsur-spip',
                  label: 'Sub-Unsur SPIP',
                  category: 'spip',
                })
                setCurrentItem(sub)
                setTargetUnsurId(unsur.id)
                setOpen('edit')
              }}
              onDeleteSubUnsur={(sub) => {
                setSelectedEntity({
                  key: 'sub-unsur-spip',
                  label: 'Sub-Unsur SPIP',
                  category: 'spip',
                })
                setDeleteTarget({
                  entityKey: 'sub-unsur-spip',
                  label: 'Sub-Unsur SPIP',
                  id: sub.id,
                  name: sub.nama,
                })
                setOpen('delete')
              }}
            />
          ))
        )}
      </div>
    </div>
  )
}
