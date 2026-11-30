import {
  AlertTriangle,
  ChevronsDownUp,
  ChevronsUpDown,
  Loader2,
  RotateCcw,
  Save,
} from 'lucide-react'
import { Button } from '@/components/ui/button'

interface RoleMatrixBannerProps {
  dirtyCount: number
  isSaving: boolean
  rolesCount: number
  visiblePermissionsCount: number
  visibleModulesCount: number
  areAllCollapsed: boolean
  onResetChanges: () => void
  onSaveChanges: () => void
  onToggleCollapseAll: () => void
}

export function RoleMatrixBanner({
  dirtyCount,
  isSaving,
  rolesCount,
  visiblePermissionsCount,
  visibleModulesCount,
  areAllCollapsed,
  onResetChanges,
  onSaveChanges,
  onToggleCollapseAll,
}: RoleMatrixBannerProps) {
  return (
    <>
      {dirtyCount > 0 && (
        <div className='sticky top-2 z-40 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 backdrop-blur-md shadow-lg animate-in fade-in slide-in-from-top-2'>
          <div className='flex items-center gap-2.5 text-xs text-amber-900 dark:text-amber-300'>
            <AlertTriangle className='h-4 w-4 shrink-0 text-amber-600 dark:text-amber-400' />
            <span>
              Terdapat <strong>{dirtyCount} peran</strong> yang telah dimodifikasi
              pada matriks ini. Simpan perubahan untuk menerapkan hak akses ke
              sistem.
            </span>
          </div>

          <div className='flex items-center gap-2'>
            <Button
              variant='outline'
              size='sm'
              className='h-8 text-xs bg-background/80'
              disabled={isSaving}
              onClick={onResetChanges}
            >
              <RotateCcw className='mr-1.5 h-3.5 w-3.5' />
              Batalkan
            </Button>
            <Button
              size='sm'
              className='h-8 text-xs bg-amber-600 hover:bg-amber-700 text-white shadow-xs'
              disabled={isSaving}
              onClick={onSaveChanges}
            >
              {isSaving ? (
                <>
                  <Loader2 className='mr-1.5 h-3.5 w-3.5 animate-spin' />
                  Menyimpan Matriks...
                </>
              ) : (
                <>
                  <Save className='mr-1.5 h-3.5 w-3.5' />
                  Simpan Perubahan Matriks
                </>
              )}
            </Button>
          </div>
        </div>
      )}

      <div className='flex items-center justify-between gap-2 px-1'>
        <div className='flex items-center gap-2 text-xs text-muted-foreground'>
          <span>
            Menampilkan <strong className='text-foreground'>{rolesCount}</strong>{' '}
            peran &{' '}
            <strong className='text-foreground'>
              {visiblePermissionsCount}
            </strong>{' '}
            izin ({visibleModulesCount} modul)
          </span>
        </div>

        {visibleModulesCount > 0 && (
          <Button
            type='button'
            variant='ghost'
            size='sm'
            className='h-7 px-2.5 text-xs text-muted-foreground hover:text-foreground'
            onClick={onToggleCollapseAll}
          >
            {areAllCollapsed ? (
              <>
                <ChevronsUpDown className='mr-1.5 h-3.5 w-3.5' />
                Bentangkan Semua Modul
              </>
            ) : (
              <>
                <ChevronsDownUp className='mr-1.5 h-3.5 w-3.5' />
                Ringkas Semua Modul
              </>
            )}
          </Button>
        )}
      </div>
    </>
  )
}
