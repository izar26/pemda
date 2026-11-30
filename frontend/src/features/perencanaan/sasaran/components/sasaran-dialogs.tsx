import { ForceDeleteDialog } from '@/components/force-delete-dialog'
import { useForceDeleteModal } from '@/lib/force-delete-helpers'
import { useSasaran } from './sasaran-provider'
import {
  SasaranActionDialog,
  SasaranCopyDialog,
  SasaranDeleteDialog,
} from './dialogs'

export * from './dialogs'

export function SasaranDialogs({ onSuccess }: { onSuccess: () => void }) {
  const { open, setOpen, currentRow, setCurrentRow } = useSasaran()
  const { forceDeleteTarget, openForceDelete, closeForceDelete } = useForceDeleteModal()

  const handleClose = () => {
    setOpen(null)
    setTimeout(() => {
      setCurrentRow(null)
    }, 300)
  }

  return (
    <>
      <SasaranActionDialog
        key='sasaran-add'
        open={open === 'create'}
        onOpenChange={(val) => {
          if (!val) handleClose()
        }}
        onSuccess={() => {
          onSuccess()
          handleClose()
        }}
      />

      <SasaranCopyDialog
        key='sasaran-copy'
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
          <SasaranActionDialog
            key={`sasaran-edit-${currentRow.id}`}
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

          <SasaranDeleteDialog
            key={`sasaran-delete-${currentRow.id}`}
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
