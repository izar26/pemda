const restrictedPeriodPermissions = new Set([
  'periode.override_tahun',
  'periode.monitoring_schedule',
  'periode.monitoring_extend',
])

export function isRestrictedPeriodPermission(name: string) {
  return restrictedPeriodPermissions.has(name)
}
