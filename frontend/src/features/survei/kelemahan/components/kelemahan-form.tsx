import { Plus, Trash2 } from 'lucide-react'
import {
  SearchableSelect,
  type SearchableSelectOption,
} from '@/components/searchable-select'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import type { SurveiSubUnsurOption } from '@/types/survei'

export interface KelemahanDraftItem {
  key: string
  uraian_kelemahan: string
  klasifikasi_sub_unsur: string[]
}

export interface KelemahanDraftSumber {
  key: string
  master_sumber_data_id: string
  nama_sumber?: string
  items: KelemahanDraftItem[]
}

interface KelemahanFormProps {
  sumbers: KelemahanDraftSumber[]
  options: SurveiSubUnsurOption[]
  sumberOptions: SearchableSelectOption[]
  isLoadingSumber?: boolean
  canEdit: boolean
  onAddSumber: () => void
  onRemoveSumber: (sumberKey: string) => void
  onChangeSumberId: (sumberKey: string, value: string) => void
  onAddItem: (sumberKey: string) => void
  onRemoveItem: (sumberKey: string, itemKey: string) => void
  onChangeItemUraian: (
    sumberKey: string,
    itemKey: string,
    value: string
  ) => void
  onToggleKlasifikasi: (
    sumberKey: string,
    itemKey: string,
    subUnsur: string
  ) => void
}

export function KelemahanForm({
  sumbers,
  options,
  sumberOptions,
  isLoadingSumber = false,
  canEdit,
  onAddSumber,
  onRemoveSumber,
  onChangeSumberId,
  onAddItem,
  onRemoveItem,
  onChangeItemUraian,
  onToggleKlasifikasi,
}: KelemahanFormProps) {
  return (
    <div className='space-y-4'>
      {sumbers.length === 0 ? (
        <div className='rounded-xl border border-dashed bg-muted/20 p-10 text-center'>
          <p className='text-sm font-semibold'>Belum ada sumber data</p>
          <p className='mx-auto mt-1 max-w-md text-xs text-muted-foreground'>
            Tambahkan sumber data seperti LHP BPK, Laporan Pengawasan APIP,
            atau pemberitaan media massa, lalu uraikan kelemahan yang ditemukan.
          </p>
          {canEdit ? (
            <Button size='sm' className='mt-4' onClick={onAddSumber}>
              <Plus />
              Tambah Sumber Data
            </Button>
          ) : null}
        </div>
      ) : null}

      {sumbers.map((sumber, sumberIndex) => {
        const mergedSumberOptions =
          sumber.master_sumber_data_id &&
          !sumberOptions.some((opt) => opt.value === sumber.master_sumber_data_id) &&
          sumber.nama_sumber
            ? [
                {
                  value: sumber.master_sumber_data_id,
                  label: sumber.nama_sumber,
                },
                ...sumberOptions,
              ]
            : sumberOptions

        return (
        <div
          key={sumber.key}
          className='space-y-3 rounded-xl border bg-card p-4 shadow-xs'
        >
          <div className='flex flex-col gap-3 sm:flex-row sm:items-end'>
            <div className='flex-1 space-y-1.5'>
              <Label htmlFor={`sumber-${sumber.key}`}>
                Sumber Data {sumberIndex + 1}
              </Label>
              <SearchableSelect
                id={`sumber-${sumber.key}`}
                options={mergedSumberOptions}
                value={sumber.master_sumber_data_id}
                onValueChange={(value) => onChangeSumberId(sumber.key, value)}
                allowClear={false}
                placeholder={
                  isLoadingSumber
                    ? 'Memuat sumber data...'
                    : 'Pilih sumber data dari Master Data...'
                }
                searchPlaceholder='Cari sumber data...'
                emptyMessage='Sumber data tidak ditemukan.'
                disabled={!canEdit || isLoadingSumber}
              />
            </div>
            {canEdit ? (
              <Button
                variant='ghost'
                size='icon'
                className='text-destructive hover:text-destructive'
                onClick={() => onRemoveSumber(sumber.key)}
                aria-label='Hapus sumber data'
              >
                <Trash2 />
              </Button>
            ) : null}
          </div>

          <div className='space-y-3'>
            {sumber.items.map((item, itemIndex) => (
              <div
                key={item.key}
                className='space-y-3 rounded-lg border bg-muted/20 p-3'
              >
                <div className='flex items-start gap-3'>
                  <div className='flex-1 space-y-1.5'>
                    <Label htmlFor={`uraian-${item.key}`}>
                      Uraian Kelemahan {itemIndex + 1}
                    </Label>
                    <Textarea
                      id={`uraian-${item.key}`}
                      value={item.uraian_kelemahan}
                      placeholder='Uraikan kelemahan yang ditemukan...'
                      rows={2}
                      disabled={!canEdit}
                      onChange={(event) =>
                        onChangeItemUraian(
                          sumber.key,
                          item.key,
                          event.target.value
                        )
                      }
                    />
                  </div>
                  {canEdit ? (
                    <Button
                      variant='ghost'
                      size='icon'
                      className='mt-6 text-destructive hover:text-destructive'
                      onClick={() => onRemoveItem(sumber.key, item.key)}
                      aria-label='Hapus uraian kelemahan'
                    >
                      <Trash2 />
                    </Button>
                  ) : null}
                </div>

                <div className='space-y-2'>
                  <p className='text-[11px] font-semibold uppercase tracking-wide text-muted-foreground'>
                    Klasifikasi Sub Unsur
                  </p>
                  <div className='grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4'>
                    {options.map((option) => {
                      const checkboxId = `klas-${item.key}-${option.value}`
                      const checked = item.klasifikasi_sub_unsur.includes(
                        option.value
                      )

                      return (
                        <div
                          key={option.value}
                          className='flex items-start gap-2 rounded-md border bg-background px-2.5 py-2'
                        >
                          <Checkbox
                            id={checkboxId}
                            checked={checked}
                            disabled={!canEdit}
                            onCheckedChange={() =>
                              onToggleKlasifikasi(
                                sumber.key,
                                item.key,
                                option.value
                              )
                            }
                          />
                          <Label
                            htmlFor={checkboxId}
                            className='cursor-pointer text-[11px] leading-snug font-normal'
                          >
                            <span className='font-semibold'>
                              {option.value}.
                            </span>{' '}
                            {option.label}
                          </Label>
                        </div>
                      )
                    })}
                  </div>
                </div>
              </div>
            ))}

            {canEdit ? (
              <Button
                variant='outline'
                size='sm'
                onClick={() => onAddItem(sumber.key)}
              >
                <Plus />
                Tambah Uraian
              </Button>
            ) : null}
          </div>
        </div>
        )
      })}

      {canEdit && sumbers.length > 0 ? (
        <Button variant='outline' size='sm' onClick={onAddSumber}>
          <Plus />
          Tambah Sumber Data
        </Button>
      ) : null}
    </div>
  )
}
