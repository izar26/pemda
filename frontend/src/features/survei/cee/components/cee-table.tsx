import { Fragment } from 'react'
import { Input } from '@/components/ui/input'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import { SurveiStatusBadge } from '@/features/survei/shared/survei-status-badge'
import { cn } from '@/lib/utils'
import type { SurveiCeeGroup, SurveiCeeJawaban } from '@/types/survei'

type ScoreColumn = 'r1' | 'r2' | 'r3' | 'r4' | 'r5' | 'r6'

const SCORE_COLUMNS: Array<{ key: ScoreColumn; label: string }> = [
  { key: 'r1', label: 'R1' },
  { key: 'r2', label: 'R2' },
  { key: 'r3', label: 'R3' },
  { key: 'r4', label: 'R4' },
  { key: 'r5', label: 'R5' },
  { key: 'r6', label: 'R6' },
]

interface CeeTableProps {
  groups: SurveiCeeGroup[]
  rows: SurveiCeeJawaban[]
  canEdit: boolean
  onChangeScore: (nomor: number, column: ScoreColumn, value: number | null) => void
}

export function CeeTable({
  groups,
  rows,
  canEdit,
  onChangeScore,
}: CeeTableProps) {
  const rowByNomor = new Map(rows.map((row) => [row.nomor, row]))

  return (
    <div className='overflow-x-auto rounded-xl border bg-card shadow-xs'>
      <Table>
        <TableHeader>
          <TableRow className='bg-muted/50'>
            <TableHead className='w-10 text-center'>No</TableHead>
            <TableHead className='min-w-[320px]'>Pertanyaan</TableHead>
            {SCORE_COLUMNS.map((column) => (
              <TableHead key={column.key} className='w-14 text-center'>
                {column.label}
              </TableHead>
            ))}
            <TableHead className='w-16 text-center'>Modus</TableHead>
            <TableHead className='w-36 text-center'>Hasil</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {groups.map((group) => (
            <Fragment key={group.kode}>
              <TableRow className='bg-primary/5 hover:bg-primary/5'>
                <TableCell
                  colSpan={10}
                  className='py-2 text-xs font-bold uppercase tracking-wide text-primary'
                >
                  {group.kode}. {group.label}
                </TableCell>
              </TableRow>
              {group.questions.map((question) => {
                const row = rowByNomor.get(question.nomor)

                return (
                  <TableRow key={question.nomor}>
                    <TableCell className='text-center text-xs font-semibold'>
                      {question.nomor}
                    </TableCell>
                    <TableCell className='py-2 text-xs leading-relaxed'>
                      {question.pertanyaan}
                    </TableCell>
                    {SCORE_COLUMNS.map((column) => (
                      <TableCell key={column.key} className='p-1 text-center'>
                        <Input
                          type='number'
                          min={1}
                          max={4}
                          step={1}
                          inputMode='numeric'
                          aria-label={`Skor ${column.label} pertanyaan ${question.nomor}`}
                          value={row?.[column.key] ?? ''}
                          disabled={!canEdit}
                          onChange={(event) => {
                            const raw = event.target.value
                            if (raw === '') {
                              onChangeScore(question.nomor, column.key, null)
                              return
                            }
                            const parsed = Number(raw)
                            if (Number.isNaN(parsed) || parsed < 1 || parsed > 4) {
                              return
                            }
                            onChangeScore(question.nomor, column.key, parsed)
                          }}
                          className={cn(
                            'mx-auto h-8 w-12 px-1 text-center text-xs',
                            '[appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none'
                          )}
                        />
                      </TableCell>
                    ))}
                    <TableCell className='text-center text-xs font-semibold'>
                      {row?.modus ?? '-'}
                    </TableCell>
                    <TableCell className='text-center'>
                      <SurveiStatusBadge value={row?.hasil} />
                    </TableCell>
                  </TableRow>
                )
              })}
            </Fragment>
          ))}
        </TableBody>
      </Table>
    </div>
  )
}

export type { ScoreColumn }
