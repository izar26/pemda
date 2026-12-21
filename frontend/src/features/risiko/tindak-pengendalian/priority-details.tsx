import type { PriorityDetails } from './api'

type Field = [string, string | number | null | undefined]
function Fields({ fields }: { fields: Field[] }) {
  return (
    <dl className='grid gap-3 text-xs sm:grid-cols-2 lg:grid-cols-3'>
      {fields.map(([label, value]) => (
        <div key={label} className='min-w-0'>
          <dt className='text-muted-foreground'>{label}</dt>
          <dd className='font-medium break-words whitespace-pre-wrap'>
            {value === '' ? '—' : (value ?? '—')}
          </dd>
        </div>
      ))}
    </dl>
  )
}

export function RiskContext({
  row,
}: {
  row: PriorityDetails & { source: string }
}) {
  const strategic = row.source.toLowerCase() === '3b'
  return (
    <section className='space-y-2 rounded-md bg-muted/50 p-3'>
      <h4 className='text-xs font-semibold'>
        {strategic ? 'Konteks strategis · 3B' : 'Konteks operasional · 3C'}
      </h4>
      <Fields
        fields={
          strategic
            ? [
                ['Tujuan', row.tujuan],
                ['Sasaran', row.sasaran],
                ['Indikator sasaran', row.indikator],
              ]
            : [
                ['Program', row.program],
                ['Kegiatan', row.kegiatan],
                ['Sub kegiatan', row.sub_kegiatan],
                ['Indikator keluaran', row.indikator],
                ['Proses bisnis', row.probis],
              ]
        }
      />
    </section>
  )
}

const answer = (value?: boolean | null) =>
  value == null ? '—' : value ? 'Ya' : 'Tidak'

export function RiskAnalysis({ row }: { row: PriorityDetails }) {
  return (
    <details className='border-t pt-3 text-xs'>
      <summary className='cursor-pointer font-semibold text-primary'>
        Detail analisis risiko
      </summary>
      <div className='mt-3 space-y-3'>
        <h4 className='font-semibold'>Identifikasi awal</h4>
        <Fields
          fields={[
            ['Uraian sebab', row.uraian_sebab],
            ['Sumber risiko awal', row.sumber_risiko],
            ['Sifat risiko', row.sifat_risiko],
            ['Pihak terdampak', row.pihak_terkena],
          ]}
        />
        <h4 className='font-semibold'>Analisis akar masalah · RCA</h4>
        <ol className='space-y-1 border-l-2 pl-3'>
          {[row.why_1, row.why_2, row.why_3, row.why_4, row.why_5].map(
            (why, i) =>
              why && (
                <li key={i} className='break-words'>
                  <span className='mr-2 font-semibold'>Why {i + 1}</span>
                  {why}
                </li>
              )
          )}
        </ol>
        <Fields
          fields={[
            ['Akar penyebab', row.akar_penyebab],
            ['Jenis penyebab', row.rca_sumber_risiko],
            ['Kegiatan pengendalian', row.rca_kegiatan_pengendalian],
          ]}
        />
        <h4 className='font-semibold'>Penilaian risiko · Form 4</h4>
        <div className='overflow-x-auto'>
          <table className='w-full text-center tabular-nums'>
            <thead className='bg-muted'>
              <tr>
                {['Risiko', 'Kemungkinan', 'Dampak', 'Skala'].map((h) => (
                  <th key={h} className='p-2'>
                    {h}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {[
                [
                  'Inheren',
                  row.inheren_kemungkinan,
                  row.inheren_dampak,
                  row.skala_inheren,
                ],
                [
                  'Residual',
                  row.residual_kemungkinan,
                  row.residual_dampak,
                  row.skala_residual,
                ],
              ].map(([label, k, d, s]) => (
                <tr className='border-b' key={label}>
                  <th scope='row' className='p-2'>
                    {label}
                  </th>
                  <td>{k ?? '—'}</td>
                  <td>{d ?? '—'}</td>
                  <td>{s ?? '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <Fields
          fields={[
            ['Ada pengendalian', answer(row.pengendalian_ada)],
            ['Uraian pengendalian', row.pengendalian_uraian],
            ['Pengendalian memadai', answer(row.pengendalian_memadai)],
          ]}
        />
      </div>
    </details>
  )
}
