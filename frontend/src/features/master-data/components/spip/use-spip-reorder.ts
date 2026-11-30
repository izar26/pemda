import { useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { masterDataService } from '@/services/master-data-service'
import type { MasterDataBaseItem } from '@/types/master-data'

export function useSpipReorder(canEdit: boolean) {
  const queryClient = useQueryClient()
  const [searchTerm, setSearchTerm] = useState('')
  const [collapsedIds, setCollapsedIds] = useState<Set<string>>(new Set())

  const {
    data: response,
    isLoading,
    isRefetching,
    refetch,
  } = useQuery({
    queryKey: ['master', 'unsur-spip'],
    queryFn: () => masterDataService.getItems('unsur-spip'),
  })

  const [reorderState, setReorderState] = useState<{
    serverRef: MasterDataBaseItem[] | undefined
    items: MasterDataBaseItem[]
  }>(() => ({
    serverRef: response?.data,
    items: response?.data ?? [],
  }))

  const [draggedUnsurId, setDraggedUnsurId] = useState<string | null>(null)
  const [dragOverUnsurId, setDragOverUnsurId] = useState<string | null>(null)
  const [draggedSubId, setDraggedSubId] = useState<string | null>(null)
  const [dragOverSubId, setDragOverSubId] = useState<string | null>(null)

  const localUnsurs = useMemo(() => {
    if (reorderState.serverRef === response?.data) {
      return reorderState.items
    }
    return response?.data ?? []
  }, [reorderState, response?.data])

  const canReorder = canEdit && !searchTerm.trim()

  async function handleReorderUnsur(sourceId: string, targetId: string) {
    if (sourceId === targetId) return
    const fromIndex = localUnsurs.findIndex((u) => u.id === sourceId)
    const toIndex = localUnsurs.findIndex((u) => u.id === targetId)
    if (fromIndex === -1 || toIndex === -1) return

    const reordered = [...localUnsurs]
    const [moved] = reordered.splice(fromIndex, 1)
    reordered.splice(toIndex, 0, moved)

    const updated = reordered.map((item, idx) => ({
      ...item,
      urutan: idx + 1,
    }))
    setReorderState({ serverRef: response?.data, items: updated })

    try {
      await masterDataService.reorderItems(
        'unsur-spip',
        updated.map((u) => u.id)
      )
      toast.success('Urutan Unsur SPIP berhasil diperbarui.')
      queryClient.invalidateQueries({ queryKey: ['master', 'unsur-spip'] })
    } catch {
      toast.error('Gagal memperbarui urutan Unsur SPIP.')
      queryClient.invalidateQueries({ queryKey: ['master', 'unsur-spip'] })
    }
  }

  function handleMoveUpUnsur(id: string) {
    const index = localUnsurs.findIndex((u) => u.id === id)
    if (index > 0) {
      handleReorderUnsur(id, localUnsurs[index - 1].id)
    }
  }

  function handleMoveDownUnsur(id: string) {
    const index = localUnsurs.findIndex((u) => u.id === id)
    if (index < localUnsurs.length - 1 && index !== -1) {
      handleReorderUnsur(id, localUnsurs[index + 1].id)
    }
  }

  async function handleReorderSubUnsur(
    unsurId: string,
    sourceId: string,
    targetId: string
  ) {
    if (sourceId === targetId) return
    const unsurIndex = localUnsurs.findIndex((u) => u.id === unsurId)
    if (unsurIndex === -1) return

    const currentSubList = [...(localUnsurs[unsurIndex].sub_unsurs || [])]
    const fromIndex = currentSubList.findIndex((s) => s.id === sourceId)
    const toIndex = currentSubList.findIndex((s) => s.id === targetId)
    if (fromIndex === -1 || toIndex === -1) return

    const [moved] = currentSubList.splice(fromIndex, 1)
    currentSubList.splice(toIndex, 0, moved)

    const updatedSubList = currentSubList.map((item, idx) => ({
      ...item,
      urutan: idx + 1,
    }))

    const nextUnsurs = [...localUnsurs]
    nextUnsurs[unsurIndex] = {
      ...nextUnsurs[unsurIndex],
      sub_unsurs: updatedSubList,
    }
    setReorderState({ serverRef: response?.data, items: nextUnsurs })

    try {
      await masterDataService.reorderItems(
        'sub-unsur-spip',
        updatedSubList.map((s) => s.id)
      )
      toast.success('Urutan bagian Sub-Unsur SPIP berhasil diperbarui.')
      queryClient.invalidateQueries({ queryKey: ['master', 'unsur-spip'] })
    } catch {
      toast.error('Gagal memperbarui urutan Sub-Unsur SPIP.')
      queryClient.invalidateQueries({ queryKey: ['master', 'unsur-spip'] })
    }
  }

  function handleMoveUpSubUnsur(unsurId: string, subId: string) {
    const unsur = localUnsurs.find((u) => u.id === unsurId)
    if (!unsur || !unsur.sub_unsurs) return
    const index = unsur.sub_unsurs.findIndex((s) => s.id === subId)
    if (index > 0) {
      handleReorderSubUnsur(unsurId, subId, unsur.sub_unsurs[index - 1].id)
    }
  }

  function handleMoveDownSubUnsur(unsurId: string, subId: string) {
    const unsur = localUnsurs.find((u) => u.id === unsurId)
    if (!unsur || !unsur.sub_unsurs) return
    const index = unsur.sub_unsurs.findIndex((s) => s.id === subId)
    if (index < unsur.sub_unsurs.length - 1 && index !== -1) {
      handleReorderSubUnsur(unsurId, subId, unsur.sub_unsurs[index + 1].id)
    }
  }

  function toggleExpand(id: string) {
    setCollapsedIds((prev) => {
      const next = new Set(prev)
      if (next.has(id)) {
        next.delete(id)
      } else {
        next.add(id)
      }
      return next
    })
  }

  const toggleMutation = useMutation({
    mutationFn: ({
      entityKey,
      id,
    }: {
      entityKey: 'unsur-spip' | 'sub-unsur-spip'
      id: string
    }) => masterDataService.toggleActive(entityKey, id),
    onSuccess: (res) => {
      queryClient.invalidateQueries({ queryKey: ['master', 'unsur-spip'] })
      toast.success(res.message)
    },
    onError: (err) => {
      const msg =
        isAxiosError(err) && err.response?.data?.message
          ? err.response.data.message
          : 'Gagal mengubah status aktif.'
      toast.error(msg)
    },
  })

  const filteredUnsurs = useMemo(
    () =>
      localUnsurs.filter((unsur) => {
        if (!searchTerm.trim()) return true
        const term = searchTerm.toLowerCase()
        const matchUnsur =
          unsur.nama.toLowerCase().includes(term) ||
          unsur.nomor?.toLowerCase().includes(term)
        const matchSub = unsur.sub_unsurs?.some((sub) =>
          sub.nama.toLowerCase().includes(term)
        )
        return matchUnsur || matchSub
      }),
    [localUnsurs, searchTerm]
  )

  return {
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
  }
}
