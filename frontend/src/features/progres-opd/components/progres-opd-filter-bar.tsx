import { RotateCcw, Search } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import type {
  ProgresOpdPeriodeOption,
  ProgresOpdSortOption,
  ProgresOpdStageFilter,
} from '@/types/progres-opd'

interface ProgresOpdFilterBarProps {
  selectedTahun?: number
  onSelectTahun: (tahun: number) => void
  availablePeriodes: ProgresOpdPeriodeOption[]
  selectedKategori: string
  onChangeKategori: (kategori: string) => void
  kategoriOptions: string[]
  progressStage: ProgresOpdStageFilter
  onChangeProgressStage: (stage: ProgresOpdStageFilter) => void
  sortBy: ProgresOpdSortOption
  onChangeSortBy: (sort: ProgresOpdSortOption) => void
  searchInput: string
  onChangeSearchInput: (value: string) => void
  hasActiveFilters: boolean
  onResetFilters: () => void
}

export function ProgresOpdFilterBar({
  selectedTahun,
  onSelectTahun,
  availablePeriodes,
  selectedKategori,
  onChangeKategori,
  kategoriOptions,
  progressStage,
  onChangeProgressStage,
  sortBy,
  onChangeSortBy,
  searchInput,
  onChangeSearchInput,
  hasActiveFilters,
  onResetFilters,
}: ProgresOpdFilterBarProps) {
  return (
    <Card className='print:hidden border-border/80 shadow-xs'>
      <CardContent className='p-4 space-y-3'>
        <div className='grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3'>
          {/* 1. Tahun Penilaian */}
          <div className='space-y-1.5'>
            <label className='text-xs font-semibold text-foreground block'>
              Tahun Penilaian
            </label>
            <Select
              value={selectedTahun ? String(selectedTahun) : ''}
              onValueChange={(val) => {
                const parsed = Number(val)
                if (!Number.isNaN(parsed)) onSelectTahun(parsed)
              }}
              disabled={availablePeriodes.length === 0}
            >
              <SelectTrigger className='h-9 text-xs font-medium'>
                <SelectValue placeholder='Pilih tahun penilaian...' />
              </SelectTrigger>
              <SelectContent>
                {availablePeriodes.map((periode) => (
                  <SelectItem
                    key={periode.id}
                    value={String(periode.tahun_penilaian)}
                    className='text-xs cursor-pointer'
                  >
                    {periode.tahun_penilaian} — {periode.nama}
                    {periode.status === 'aktif' ? ' (Aktif)' : ''}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>

          {/* 2. Kategori OPD */}
          <div className='space-y-1.5'>
            <label className='text-xs font-semibold text-foreground block'>
              Kategori Perangkat Daerah
            </label>
            <Select value={selectedKategori} onValueChange={onChangeKategori}>
              <SelectTrigger className='h-9 text-xs font-medium'>
                <SelectValue placeholder='Semua Kategori OPD' />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value='all' className='text-xs cursor-pointer'>
                  Semua Kategori OPD
                </SelectItem>
                {kategoriOptions.map((kat) => (
                  <SelectItem
                    key={kat}
                    value={kat}
                    className='text-xs cursor-pointer'
                  >
                    {kat}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>

          {/* 3. Filter Tahap / Status Progres */}
          <div className='space-y-1.5'>
            <label className='text-xs font-semibold text-foreground block'>
              Status / Tahap Progres
            </label>
            <Select
              value={progressStage}
              onValueChange={(val) =>
                onChangeProgressStage(val as ProgresOpdStageFilter)
              }
            >
              <SelectTrigger className='h-9 text-xs font-medium'>
                <SelectValue placeholder='Semua Tahap' />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value='all' className='text-xs cursor-pointer'>
                  Semua Tahap Progres
                </SelectItem>
                <SelectItem
                  value='not_started'
                  className='text-xs cursor-pointer'
                >
                  Belum Mulai (0%)
                </SelectItem>
                <SelectItem
                  value='in_progress'
                  className='text-xs cursor-pointer'
                >
                  Dalam Pengisian Operator
                </SelectItem>
                <SelectItem value='in_review' className='text-xs cursor-pointer'>
                  Menunggu / Dalam Review
                </SelectItem>
                <SelectItem value='revision' className='text-xs cursor-pointer'>
                  Perlu Revisi
                </SelectItem>
                <SelectItem value='approved' className='text-xs cursor-pointer'>
                  Approved Inspektorat (100%)
                </SelectItem>
              </SelectContent>
            </Select>
          </div>

          {/* 4. Urutan */}
          <div className='space-y-1.5'>
            <label className='text-xs font-semibold text-foreground block'>
              Urutkan Berdasarkan
            </label>
            <Select
              value={sortBy}
              onValueChange={(val) =>
                onChangeSortBy(val as ProgresOpdSortOption)
              }
            >
              <SelectTrigger className='h-9 text-xs font-medium'>
                <SelectValue placeholder='Urutkan...' />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value='opd_order' className='text-xs cursor-pointer'>
                  Urutan Resmi OPD
                </SelectItem>
                <SelectItem
                  value='progress_desc'
                  className='text-xs cursor-pointer'
                >
                  Progres Tertinggi → Terendah
                </SelectItem>
                <SelectItem
                  value='progress_asc'
                  className='text-xs cursor-pointer'
                >
                  Progres Terendah → Tertinggi
                </SelectItem>
                <SelectItem value='nama_asc' className='text-xs cursor-pointer'>
                  Nama OPD (A–Z)
                </SelectItem>
              </SelectContent>
            </Select>
          </div>
        </div>

        <div className='flex flex-col sm:flex-row gap-2 sm:items-center'>
          <div className='relative flex-1'>
            <Search className='pointer-events-none absolute start-2.5 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-muted-foreground' />
            <Input
              value={searchInput}
              onChange={(e) => onChangeSearchInput(e.target.value)}
              placeholder='Cari nama atau kode perangkat daerah (OPD)...'
              className='h-9 ps-8 text-xs'
            />
          </div>
          {hasActiveFilters && (
            <Button
              type='button'
              variant='ghost'
              size='sm'
              className='h-9 text-xs gap-1.5 shrink-0'
              onClick={onResetFilters}
            >
              <RotateCcw className='h-3.5 w-3.5' />
              Reset Filter
            </Button>
          )}
        </div>
      </CardContent>
    </Card>
  )
}
