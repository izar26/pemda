import { toast } from 'sonner'

let openedId: string | undefined
const channel = typeof window !== 'undefined' && 'BroadcastChannel' in window
  ? new BroadcastChannel('pemda-active-year') : null

export function warnYearChanged() {
  toast.warning('Tahun aktif berubah. Simpan salinan input yang belum terkirim sebelum memuat ulang.', {
    id: 'annual-conflict', duration: Infinity,
    action: { label: 'Muat ulang', onClick: () => window.location.reload() },
  })
}

export function pinAnnualContext(id?: string) {
  if (openedId && id && openedId !== id) warnYearChanged()
  openedId ??= id
}

export function openedAnnualContext() {
  return openedId
}

export function announceYearChange(id: string) {
  openedId = id
  channel?.postMessage(id)
}

if (channel) channel.onmessage = event => {
  if (openedId && event.data !== openedId) warnYearChanged()
}
