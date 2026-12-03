import { ResponsiveContainer, PieChart, Pie, Cell, Tooltip, Legend } from 'recharts'
import { ShieldAlert } from 'lucide-react'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import type { DashboardActivePeriode, RiskZoneDistributionItem } from '@/services/dashboard-service'

interface RiskHeatmapProps {
  distribution?: RiskZoneDistributionItem[]
  activePeriode?: DashboardActivePeriode | null
  isLoading?: boolean
}

export function RiskHeatmap({ distribution = [], activePeriode = null, isLoading = false }: RiskHeatmapProps) {
  const total = distribution.reduce((acc, curr) => acc + curr.value, 0)
  const chartData = distribution.filter((item) => item.value > 0)

  return (
    <Card className='col-span-1 lg:col-span-3 flex flex-col justify-between'>
      <CardHeader>
        <div className='flex items-center justify-between'>
          <div>
            <CardTitle className='text-base font-bold flex items-center gap-2'>
              <ShieldAlert className='h-4 w-4 text-rose-500' />
              Peta Risiko
            </CardTitle>
            <CardDescription className='text-xs'>
              {activePeriode
                ? `Profil risiko residual ${activePeriode.nama_periode} (Total: ${total} Item)`
                : 'Belum ada periode penilaian aktif'}
            </CardDescription>
          </div>
        </div>
      </CardHeader>
      <CardContent className='flex-1 pb-4'>
        {isLoading ? (
          <div className='space-y-4'>
            <Skeleton className='h-60 w-full rounded-lg' />
            <div className='grid grid-cols-2 gap-2 pt-2'>
              {Array.from({ length: 5 }).map((_, idx) => (
                <Skeleton key={idx} className={`h-8 rounded-md ${idx === 4 ? 'col-span-2' : ''}`} />
              ))}
            </div>
          </div>
        ) : (
          <>
            <div className='h-60 w-full'>
              {total === 0 ? (
                <div className='flex h-full flex-col items-center justify-center rounded-lg border border-dashed text-center px-4'>
                  <ShieldAlert className='h-8 w-8 text-muted-foreground/50 mb-2' />
                  <p className='text-xs font-medium text-muted-foreground'>
                    {activePeriode
                      ? 'Belum ada data analisis risiko residual pada periode aktif.'
                      : 'Aktifkan periode penilaian untuk menampilkan distribusi risiko.'}
                  </p>
                </div>
              ) : (
                <ResponsiveContainer width='100%' height='100%'>
                  <PieChart>
                    <Pie
                      data={chartData}
                      cx='50%'
                      cy='50%'
                      innerRadius={60}
                      outerRadius={85}
                      paddingAngle={4}
                      dataKey='value'
                      nameKey='name'
                    >
                      {chartData.map((entry) => (
                        <Cell key={entry.id} fill={entry.color} stroke='transparent' />
                      ))}
                    </Pie>
                    <Tooltip
                      content={({ active, payload }) => {
                        if (active && payload && payload.length) {
                          const data = payload[0].payload as RiskZoneDistributionItem
                          const pct = total > 0 ? Math.round((data.value / total) * 100) : 0
                          return (
                            <div className='rounded-lg border bg-popover p-2.5 shadow-md text-xs space-y-1'>
                              <p className='font-semibold text-popover-foreground flex items-center gap-1.5'>
                                <span className='h-2.5 w-2.5 rounded-full' style={{ backgroundColor: data.color }} />
                                {data.label}
                              </p>
                              <p className='text-muted-foreground'>
                                Jumlah: <strong className='text-foreground'>{data.value} Item Risiko</strong> ({pct}%)
                              </p>
                              <p className='text-[11px] text-muted-foreground italic'>{data.desc}</p>
                            </div>
                          )
                        }
                        return null
                      }}
                    />
                    <Legend
                      verticalAlign='bottom'
                      height={36}
                      formatter={(value) => <span className='text-xs text-foreground font-medium'>{value}</span>}
                    />
                  </PieChart>
                </ResponsiveContainer>
              )}
            </div>

            {distribution.length > 0 && (
              <div className='grid grid-cols-2 gap-2 mt-4 pt-4 border-t text-xs'>
                {distribution.map((item, idx) => (
                  <div
                    key={item.id}
                    className={`flex items-center justify-between p-2 rounded-md bg-muted/40 ${
                      idx === distribution.length - 1 && distribution.length % 2 === 1 ? 'col-span-2' : ''
                    }`}
                  >
                    <div className='flex items-center gap-1.5 truncate'>
                      <span className='h-2 w-2 rounded-full shrink-0' style={{ backgroundColor: item.color }} />
                      <span className='truncate text-muted-foreground'>
                        {item.name} ({item.range})
                      </span>
                    </div>
                    <span className='font-bold tabular-nums text-foreground'>{item.value}</span>
                  </div>
                ))}
              </div>
            )}
          </>
        )}
      </CardContent>
    </Card>
  )
}
