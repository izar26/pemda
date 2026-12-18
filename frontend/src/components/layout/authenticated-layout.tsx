import { useEffect } from 'react'
import { pinAnnualContext } from '@/lib/annual-context'
import { usePeriodeStatus } from '@/hooks/use-periode-status'
import { Outlet } from '@tanstack/react-router'
import { getCookie } from '@/lib/cookies'
import { cn } from '@/lib/utils'
import { LayoutProvider } from '@/context/layout-provider'
import { SearchProvider } from '@/context/search-provider'
import { SidebarInset, SidebarProvider } from '@/components/ui/sidebar'
import { AppSidebar } from '@/components/layout/app-sidebar'
import { SkipToMain } from '@/components/skip-to-main'
import { useInactivityTimeout } from '@/hooks/use-inactivity-timeout'
import { usePermissions } from '@/hooks/use-permissions'

type AuthenticatedLayoutProps = {
  children?: React.ReactNode
}

export function AuthenticatedLayout({ children }: AuthenticatedLayoutProps) {
  useInactivityTimeout()
  const { activePeriode } = usePeriodeStatus()
  useEffect(() => { pinAnnualContext(activePeriode?.id) }, [activePeriode?.id])
  const { isPimpinanDaerah } = usePermissions()
  const defaultOpen = getCookie('sidebar_state') !== 'false'

  if (isPimpinanDaerah) {
    return (
      <LayoutProvider>
        <SkipToMain />
        <div
          data-layout='top-nav'
          className='@container/content flex min-h-svh w-full min-w-0 flex-col bg-background'
        >
          {children ?? <Outlet />}
        </div>
      </LayoutProvider>
    )
  }

  return (
    <SearchProvider>
      <LayoutProvider>
        <SidebarProvider defaultOpen={defaultOpen}>
          <SkipToMain />
          <AppSidebar />
          <SidebarInset
            className={cn(
              // Set content container, so we can use container queries
              '@container/content min-w-0',

              // If layout is fixed, set the height
              // to 100svh to prevent overflow
              'has-data-[layout=fixed]:h-svh',

              // If layout is fixed and sidebar is inset,
              // set the height to 100svh - spacing (total margins) to prevent overflow
              'peer-data-[variant=inset]:has-data-[layout=fixed]:h-[calc(100svh-(var(--spacing)*4))]'
            )}
          >
            {children ?? <Outlet />}
          </SidebarInset>
        </SidebarProvider>
      </LayoutProvider>
    </SearchProvider>
  )
}
