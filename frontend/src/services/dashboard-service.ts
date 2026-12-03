import apiClient from '@/lib/api-client'
import type { AuditLogsResponse } from '@/types/audit'

export interface RiskZoneDistributionItem {
  id: 'merah' | 'oranye' | 'kuning' | 'hijau_muda' | 'hijau_tua'
  name: string
  label: string
  range: string
  color: string
  desc: string
  value: number
}

export interface DashboardActivePeriode {
  id: string
  nama_periode: string
  tahun_penilaian: number
}

export interface DashboardStats {
  total_instansi: number
  active_instansi: number
  total_pegawai: number
  total_iku: number
  high_risk_count: number
  active_periode: DashboardActivePeriode | null
  risk_distribution: RiskZoneDistributionItem[]
}

export const dashboardService = {
  async getStats(): Promise<DashboardStats> {
    const response = await apiClient.get<DashboardStats>('/dashboard/stats')
    return response.data
  },

  async getRecentActivities(limit = 6): Promise<AuditLogsResponse> {
    const response = await apiClient.get<AuditLogsResponse>('/dashboard/recent-activities', {
      params: { limit },
    })
    return response.data
  },
}
