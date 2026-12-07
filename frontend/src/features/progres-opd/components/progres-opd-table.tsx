import { Eye } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import type {
  ProgresOpdFormStatus,
  ProgresOpdItem,
  ProgresOpdPillStatus,
} from '@/types/progres-opd'

interface ProgresOpdTableProps {
  items: ProgresOpdItem[]
  onSelectOpd: (opdId: string) => void
}

function getCategoryBadgeClass(category: ProgresOpdItem['progress_category']): string {
  switch (category) {
    case 'approved':
      return 'bg-emerald-600/15 text-emerald-700 border-emerald-600/30 dark:text-emerald-300'
    case 'revision':
      return 'bg-rose-600/15 text-rose-700 border-rose-600/30 dark:text-rose-300'
    case 'in_review':
      return 'bg-blue-600/15 text-blue-700 border-blue-600/30 dark:text-blue-300'
    case 'in_progress':
      return 'bg-amber-500/15 text-amber-800 border-amber-500/30 dark:text-amber-300'
    default:
      return 'bg-muted text-muted-foreground border-border'
  }
}

function getProgressBarClass(percent: number, category: ProgresOpdItem['progress_category']): string {
  if (category === 'revision') return 'bg-rose-500'
  if (percent >= 100) return 'bg-emerald-600'
  if (percent >= 60) return 'bg-blue-600'
  if (percent > 0) return 'bg-amber-500'
  return 'bg-muted-foreground/30'
}

function getPillClass(status: ProgresOpdPillStatus): string {
  switch (status) {
    case 'disetujui':
    case 'lengkap':
      return 'bg-emerald-600/15 text-emerald-700 border-emerald-600/35 dark:text-emerald-300'
    case 'review':
      return 'bg-blue-600/15 text-blue-700 border-blue-600/35 dark:text-blue-300'
    case 'revisi':
      return 'bg-rose-600/15 text-rose-700 border-rose-600/40 dark:text-rose-300'
    default:
      return 'bg-muted/60 text-muted-foreground border-border/70'
  }
}

export function ProgresOpdTable({ items, onSelectOpd }: ProgresOpdTableProps) {
  return (
    <Card className='border-border/80 shadow-xs overflow-hidden'>
      <div className='border-b border-border/70 bg-muted/20 px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 text-[11px] text-muted-foreground'>
        <span className='font-medium'>
          Menampilkan <strong className='text-foreground'>{items.length}</strong> Perangkat Daerah
        </span>
        <div className='flex flex-wrap items-center gap-3'>
          <span className='inline-flex items-center gap-1'>
            <span className='h-2.5 w-2.5 rounded-xs bg-emerald-600/40 border border-emerald-600/60' />
            Lengkap / Disetujui
          </span>
          <span className='inline-flex items-center gap-1'>
            <span className='h-2.5 w-2.5 rounded-xs bg-blue-600/35 border border-blue-600/60' />
            Dalam Review
          </span>
          <span className='inline-flex items-center gap-1'>
            <span className='h-2.5 w-2.5 rounded-xs bg-rose-600/35 border border-rose-600/60' />
            Perlu Revisi
          </span>
          <span className='inline-flex items-center gap-1'>
            <span className='h-2.5 w-2.5 rounded-xs bg-muted border border-border' />
            Belum Lengkap
          </span>
        </div>
      </div>

      <div className='overflow-x-auto'>
        <table className='w-full text-start text-xs border-collapse'>
          <thead className='border-b bg-muted/50 text-[11px] font-semibold text-muted-foreground'>
            <tr>
              <th className='w-10 p-2.5 text-center'>No</th>
              <th className='min-w-[210px] p-2.5 text-start'>
                Perangkat Daerah (OPD)
              </th>
              <th className='min-w-[140px] p-2.5 text-start'>
                Evaluator Binaan
              </th>
              <th className='min-w-[165px] p-2.5 text-start'>
                Tahap &amp; Status
              </th>
              <th className='min-w-[170px] p-2.5 text-start'>
                Progres 15 Langkah
              </th>
              <th className='min-w-[330px] p-2.5 text-start'>
                Kelengkapan 11 Form (2B–FRA)
              </th>
              <th className='w-20 p-2.5 text-center'>Aksi</th>
            </tr>
          </thead>

          <tbody className='divide-y divide-border/70'>
            {items.length === 0 ? (
              <tr>
                <td
                  colSpan={7}
                  className='p-10 text-center text-xs text-muted-foreground'
                >
                  Tidak ada Perangkat Daerah yang sesuai dengan filter saat ini.
                </td>
              </tr>
            ) : (
              items.map((item) => (
                <tr
                  key={item.opd_id}
                  onClick={() => onSelectOpd(item.opd_id)}
                  className='hover:bg-muted/25 cursor-pointer transition-colors align-top'
                >
                  <td className='p-2.5 text-center font-mono text-muted-foreground'>
                    {item.no}
                  </td>
                  <td className='p-2.5 space-y-0.5'>
                    <div className='font-semibold text-foreground leading-snug'>
                      {item.nama_opd}
                    </div>
                    <div className='flex items-center gap-1.5 text-[10px] text-muted-foreground'>
                      <span className='font-mono'>{item.kode_opd}</span>
                      <span>•</span>
                      <span>{item.kategori_opd}</span>
                    </div>
                  </td>
                  <td className='p-2.5 text-[11px] text-foreground'>
                    {item.evaluator_names.length > 0 ? (
                      <div className='space-y-0.5'>
                        {item.evaluator_names.map((name) => (
                          <span key={name} className='block'>
                            {name}
                          </span>
                        ))}
                      </div>
                    ) : (
                      <span className='text-muted-foreground italic'>
                        Belum ditugaskan
                      </span>
                    )}
                  </td>
                  <td className='p-2.5 space-y-1'>
                    <Badge
                      variant='outline'
                      className={`text-[10px] font-semibold ${getCategoryBadgeClass(
                        item.progress_category
                      )}`}
                    >
                      {item.audit_status_label}
                    </Badge>
                    <p className='text-[10px] text-muted-foreground'>
                      Tahap {item.approval_stage}/4: {item.approval_stage_label}
                    </p>
                  </td>
                  <td className='p-2.5 space-y-1.5'>
                    <div className='flex items-center justify-between text-[11px]'>
                      <span className='font-bold text-foreground'>
                        {item.progress_percent}%
                      </span>
                      <span className='text-[10px] text-muted-foreground'>
                        {item.completed_steps}/{item.total_steps} langkah
                      </span>
                    </div>
                    <div className='h-2 w-full rounded-full bg-muted overflow-hidden'>
                      <div
                        className={`h-full rounded-full transition-all ${getProgressBarClass(
                          item.progress_percent,
                          item.progress_category
                        )}`}
                        style={{ width: `${item.progress_percent}%` }}
                      />
                    </div>
                    <p className='text-[10px] text-muted-foreground'>
                      {item.completed_forms_count}/{item.total_forms} form lengkap
                    </p>
                  </td>
                  <td className='p-2.5'>
                    <div className='flex flex-wrap gap-1'>
                      {item.forms.map((form: ProgresOpdFormStatus) => (
                        <span
                          key={form.code}
                          title={`${form.name}: ${form.status_label}${
                            form.revision_note
                              ? ` — ${form.revision_note}`
                              : form.incomplete_message
                                ? ` — ${form.incomplete_message}`
                                : ''
                          }`}
                          className={`inline-flex items-center px-1.5 py-0.5 rounded border text-[9px] font-semibold leading-tight ${getPillClass(
                            form.pill_status
                          )}`}
                        >
                          {form.short_label}
                        </span>
                      ))}
                    </div>
                  </td>
                  <td className='p-2.5 text-center'>
                    <Button
                      type='button'
                      variant='ghost'
                      size='sm'
                      className='h-7 px-2 text-xs gap-1'
                      onClick={(e) => {
                        e.stopPropagation()
                        onSelectOpd(item.opd_id)
                      }}
                    >
                      <Eye className='h-3.5 w-3.5' />
                      Detail
                    </Button>
                  </td>
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>
    </Card>
  )
}
