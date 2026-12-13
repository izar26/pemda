import { Badge } from '@/components/ui/badge'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import type { PeriodeOptionItem } from '@/types/perencanaan'

interface TahunPenilaianSelectProps {
  periodes: PeriodeOptionItem[]
  value?: number
  activeTahun?: number
  onValueChange: (tahun: number) => void
  isLoading?: boolean
  label?: string
  placeholder?: string
  triggerClassName?: string
  ariaLabel?: string
}

export function TahunPenilaianSelect({
  periodes,
  value,
  activeTahun,
  onValueChange,
  isLoading = false,
  label = 'Tahun Penilaian',
  placeholder = 'Pilih tahun penilaian...',
  triggerClassName = 'h-9 text-xs font-medium w-full',
  ariaLabel = 'Tahun Penilaian',
}: TahunPenilaianSelectProps) {
  const effectiveList: PeriodeOptionItem[] =
    periodes.length > 0
      ? periodes
      : value
        ? [
            {
              id: String(value),
              tahun_penilaian: value,
              nama: String(value),
              rentang_tahun: String(value),
              status: activeTahun === value ? 'aktif' : 'tidak_aktif',
            },
          ]
        : []

  const selectedStr = value ? String(value) : ''

  return (
    <div className='space-y-1.5 min-w-0'>
      <label className='text-xs font-semibold text-foreground block'>
        {label}
      </label>
      <Select
        value={selectedStr}
        onValueChange={(val) => {
          const parsed = Number(val)
          if (!Number.isNaN(parsed) && parsed > 0) {
            onValueChange(parsed)
          }
        }}
      >
        <SelectTrigger className={triggerClassName} aria-label={ariaLabel}>
          <SelectValue
            placeholder={isLoading ? 'Memuat tahun...' : placeholder}
          />
        </SelectTrigger>
        <SelectContent>
          {effectiveList.map((periode) => {
            const isActive =
              periode.status === 'aktif' ||
              (activeTahun !== undefined &&
                periode.tahun_penilaian === activeTahun)

            return (
              <SelectItem
                key={periode.id || periode.tahun_penilaian}
                value={String(periode.tahun_penilaian)}
                className='text-xs cursor-pointer'
              >
                <span className='inline-flex items-center gap-2'>
                  <span className='font-semibold'>
                    {periode.tahun_penilaian}
                  </span>
                  {isActive && (
                    <Badge
                      variant='secondary'
                      className='text-[10px] px-1.5 py-0 h-4 bg-emerald-600/15 text-emerald-700 border-emerald-600/30 dark:text-emerald-300'
                    >
                      Aktif
                    </Badge>
                  )}
                </span>
              </SelectItem>
            )
          })}
        </SelectContent>
      </Select>
    </div>
  )
}
