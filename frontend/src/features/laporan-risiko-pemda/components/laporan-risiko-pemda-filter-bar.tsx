import { RotateCcw, Search } from 'lucide-react'
import { SearchableSelect } from '@/components/searchable-select'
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
  LaporanRisikoPemdaAuditFilter,
  LaporanRisikoPemdaPeriodeOption,
} from '@/types/laporan-risiko-pemda'

interface LaporanRisikoPemdaFilterBarProps {
  selectedTahun?: number
  onSelectTahun: (tahun: number) => void
  availablePeriodes: LaporanRisikoPemdaPeriodeOption[]
  selectedOpdId: string
  onSelectOpdId: (opdId: string) => void
  opdOptions: Array<{ value: string; label: string }>
  isLoadingOpds: boolean
  auditStatus: LaporanRisikoPemdaAuditFilter
  onChangeAuditStatus: (status: LaporanRisikoPemdaAuditFilter) => void
  kategoriRisiko: string
  onChangeKategoriRisiko: (kategori: string) => void
  kategoriOptions: string[]
  searchInput: string
  onChangeSearchInput: (value: string) => void
  hasActiveFilters: boolean
  onResetFilters: () => void
}

export function LaporanRisikoPemdaFilterBar({
  selectedTahun,
  onSelectTahun,
  availablePeriodes,
  selectedOpdId,
  onSelectOpdId,
  opdOptions,
  isLoadingOpds,
  auditStatus,
  onChangeAuditStatus,
  kategoriRisiko,
  onChangeKategoriRisiko,
  kategoriOptions,
  searchInput,
  onChangeSearchInput,
  hasActiveFilters,
  onResetFilters,
}: LaporanRisikoPemdaFilterBarProps) {
  return (
    <Card className='print:hidden border-border/80 shadow-xs'>
      <CardContent className='p-4 space-y-3'>
        <div className='grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3'>
          {/* 1. Tahun / Periode Penilaian */}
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

          {/* 2. Filter SKPD / OPD Pengampu */}
          <div className='space-y-1.5'>
            <label className='text-xs font-semibold text-foreground block'>
              SKPD Pengampu (OPD)
            </label>
            <SearchableSelect
              options={opdOptions}
              value={selectedOpdId}
              onValueChange={onSelectOpdId}
              placeholder='Semua Perangkat Daerah (OPD)'
              searchPlaceholder='Cari nama OPD...'
              className='h-9 text-xs font-medium'
              allowClear={false}
              disabled={isLoadingOpds}
            />
          </div>

          {/* 3. Filter Status Audit OPD */}
          <div className='space-y-1.5'>
            <label className='text-xs font-semibold text-foreground block'>
              Status Pengajuan Audit OPD
            </label>
            <Select
              value={auditStatus}
              onValueChange={(val) =>
                onChangeAuditStatus(
                  val === 'approved' ? 'approved' : 'all'
                )
              }
            >
              <SelectTrigger className='h-9 text-xs font-medium'>
                <SelectValue placeholder='Pilih status audit...' />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value='all' className='text-xs cursor-pointer'>
                  Semua Status Pengajuan
                </SelectItem>
                <SelectItem value='approved' className='text-xs cursor-pointer'>
                  Approved Inspektorat Saja
                </SelectItem>
              </SelectContent>
            </Select>
          </div>

          {/* 4. Filter Kategori Risiko */}
          <div className='space-y-1.5'>
            <label className='text-xs font-semibold text-foreground block'>
              Kategori Risiko
            </label>
            <Select
              value={kategoriRisiko}
              onValueChange={onChangeKategoriRisiko}
            >
              <SelectTrigger className='h-9 text-xs font-medium'>
                <SelectValue placeholder='Semua Kategori Risiko' />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value='all' className='text-xs cursor-pointer'>
                  Semua Kategori Risiko
                </SelectItem>
                {Array.from(
                  new Set(kategoriOptions.map((k) => k.trim()).filter(Boolean))
                ).map((kategori) => (
                  <SelectItem
                    key={kategori}
                    value={kategori}
                    className='text-xs cursor-pointer'
                  >
                    {kategori}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
        </div>

        {/* Baris 2: Pencarian teks & Reset */}
        <div className='flex flex-col sm:flex-row gap-2 sm:items-center'>
          <div className='relative flex-1'>
            <Search className='pointer-events-none absolute start-2.5 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-muted-foreground' />
            <Input
              value={searchInput}
              onChange={(e) => onChangeSearchInput(e.target.value)}
              placeholder='Cari kode risiko, pernyataan risiko, sasaran, indikator, atau nama SKPD...'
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
