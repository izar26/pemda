import type {
  IdentifikasiRisikoOpdItem,
  IdentifikasiRisikoOpdOperasionalItem,
  RootCauseAnalysis,
} from '@/types/risiko'
import { risikoService } from '@/services/risiko-service'

/**
 * Resolve a row-specific RootCauseAnalysis payload for RcaDialog from a 3B or 3C risk item,
 * fetching or initializing the RCA slot if not yet present on the row.
 */
export async function resolveRowRca(
  sourceType: '3b' | '3c',
  item: IdentifikasiRisikoOpdItem | IdentifikasiRisikoOpdOperasionalItem
): Promise<RootCauseAnalysis> {
  if (item.rca?.id) {
    if (sourceType === '3c') {
      const opItem = item as IdentifikasiRisikoOpdOperasionalItem
      return {
        ...item.rca,
        source_type: '3c',
        item: {
          id: opItem.id,
          nomor_urut: opItem.nomor_urut,
          kode_risiko: opItem.kode_risiko,
          pernyataan_risiko: opItem.pernyataan_risiko,
          kategori_risiko: opItem.kategori_risiko,
          pemilik_risiko: opItem.pemilik_risiko,
          sifat_risiko: opItem.sifat_risiko,
          probis: opItem.probis,
          program: opItem.resolved_program,
          kegiatan: opItem.resolved_kegiatan,
          sub_kegiatan: opItem.resolved_sub_kegiatan,
          indikator: opItem.resolved_indikator,
        },
      }
    }

    const opdItem = item as IdentifikasiRisikoOpdItem
    return {
      ...item.rca,
      source_type: '3b',
      item: {
        id: opdItem.id,
        nomor_urut: opdItem.nomor_urut,
        kode_risiko: opdItem.kode_risiko,
        pernyataan_risiko: opdItem.pernyataan_risiko,
        kategori_risiko: opdItem.kategori_risiko,
        pemilik_risiko: opdItem.pemilik_risiko,
        sifat_risiko: opdItem.sifat_risiko,
        sasaran: opdItem.resolved_sasaran,
        indikator: opdItem.resolved_indikator,
      },
    }
  }

  return risikoService.getRcaByItem(item.id)
}
