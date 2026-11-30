import { Award, Building2, Crown, Landmark, Mail, Phone } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import type { User } from '../../data/schema'
import { isRegionalLeaderUser } from './user-account-schema'

interface PegawaiSummaryCardProps {
  pegawai: User
}

export function PegawaiSummaryCard({ pegawai }: PegawaiSummaryCardProps) {
  const isLeader = isRegionalLeaderUser(pegawai)

  return (
    <div className='rounded-lg border bg-muted/20 p-3 text-xs space-y-2'>
      <div className='flex items-start justify-between gap-2'>
        <div>
          <p className='font-semibold text-foreground text-sm'>
            {pegawai.name}
          </p>
          <p className='text-muted-foreground font-mono text-[11px]'>
            {pegawai.nip ? `NIP. ${pegawai.nip}` : 'NIP belum diisi'}
          </p>
        </div>

        {isLeader ? (
          <Badge
            variant='outline'
            className='text-[11px] font-semibold gap-1 border-primary/40 bg-primary/10 text-primary'
          >
            <Crown className='h-3 w-3 text-primary' />
            {pegawai.jabatan || 'Pimpinan Daerah'}
          </Badge>
        ) : pegawai.jabatan === 'Kepala OPD' ? (
          <Badge
            variant='outline'
            className='text-[11px] font-medium gap-1 border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-400'
          >
            <Award className='h-3 w-3' />
            Kepala OPD
          </Badge>
        ) : (
          <Badge
            variant='outline'
            className='text-[11px] font-medium border-border bg-background text-foreground'
          >
            {pegawai.jabatan || 'Pegawai'}
          </Badge>
        )}
      </div>

      {isLeader ? (
        <div className='flex items-center gap-1.5 pt-1 border-t text-[11px] text-muted-foreground'>
          <Landmark className='h-3.5 w-3.5 text-primary shrink-0' />
          <span className='font-semibold text-foreground'>Pemerintah Daerah</span>
          <span className='text-[10px] text-amber-700 dark:text-amber-400 font-medium'>
            (Pimpinan Daerah Non-OPD)
          </span>
        </div>
      ) : pegawai.opd ? (
        <div className='flex items-center gap-1.5 pt-1 border-t text-[11px] text-muted-foreground'>
          <Building2 className='h-3.5 w-3.5 text-muted-foreground shrink-0' />
          <span className='font-medium text-foreground truncate'>
            {pegawai.opd.nama}
          </span>
        </div>
      ) : null}

      <div className='grid grid-cols-1 sm:grid-cols-2 gap-1.5 pt-1 border-t text-[11px] text-muted-foreground'>
        <div className='flex items-center gap-1.5 truncate'>
          <Mail className='h-3 w-3 shrink-0' />
          <span className='truncate'>{pegawai.email}</span>
        </div>
        <div className='flex items-center gap-1.5'>
          <Phone className='h-3 w-3 shrink-0' />
          <span className='font-mono'>{pegawai.phone || '-'}</span>
        </div>
      </div>
    </div>
  )
}
