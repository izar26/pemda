import { expect, it } from 'vitest'
import { filterGroupedPermissions } from './role-matrix-helpers'

it('limits delegation of monitoring and override permissions to Superadmin', () => {
  const names = [
    'periode.edit',
    'periode.override_tahun',
    'periode.monitoring_schedule',
    'periode.monitoring_extend',
  ]
  const group = 'Periode Penilaian'
  const visible = (isSuperadmin: boolean) =>
    filterGroupedPermissions({
      groupedPermissions: {
        [group]: names.map((name) => ({ id: name, name, group, description: null })),
      },
      searchQuery: '',
      selectedModules: [],
      riskFilter: [],
      isSuperadmin,
      canEditPermissions: true,
    })[group].map(({ name }) => name)

  expect(visible(false)).toEqual(['periode.edit'])
  expect(visible(true)).toEqual(names)
})
