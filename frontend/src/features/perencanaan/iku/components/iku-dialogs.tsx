import { ForceDeleteDialog } from '@/components/force-delete-dialog'
import { useForceDeleteModal } from '@/lib/force-delete-helpers'
import { useIku } from './iku-provider'
import {
  IkuActionDialog,
  IkuCopyDialog,
  IkuDeleteDialog,
} from './dialogs'

export * from './dialogs'

export function IkuDialogs({ onSuccess }: { onSuccess: () => void }) {
  const { open, setOpen, currentRow, setCurrentRow } = useIku()
  const { forceDeleteTarget, openForceDelete, closeForceDelete } = useForceDeleteModal()

  const handleClose = () => {
    setOpen(null)
    setTimeout(() => {
      setCurrentRow(null)
    }, 300)
  }

  return (
    <>
      <IkuActionDialog
        key='iku-add'
        open={open === 'create'}
        onOpenChange={(val) => {
          if (!val) handleClose()
        }}
        onSuccess={() => {
          onSuccess()
          handleClose()
        }}
      />

      <IkuCopyDialog
        key='iku-copy'
        open={open === 'copy'}
        onOpenChange={(val) => {
          if (!val) handleClose()
        }}
        onSuccess={() => {
          onSuccess()
          handleClose()
        }}
      />

      {currentRow && (
        <>
          <IkuActionDialog
            key={`iku-edit-${currentRow.id}`}
            open={open === 'edit'}
            onOpenChange={(val) => {
              if (!val) handleClose()
            }}
            currentRow={currentRow}
            onSuccess={() => {
              onSuccess()
              handleClose()
            }}
          />

          <IkuDeleteDialog
            key={`iku-delete-${currentRow.id}`}
            open={open === 'delete'}
            onOpenChange={(val) => {
              if (!val) handleClose()
            }}
            currentRow={currentRow}
            onSuccess={() => {
              onSuccess()
              handleClose()
            }}
            onForceDelete={openForceDelete}
          />
        </>
      )}

      <ForceDeleteDialog target={forceDeleteTarget} onClose={closeForceDelete} />
    </>
  )
}
