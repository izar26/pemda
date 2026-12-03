import type { HTMLAttributes, Ref } from 'react'
import { Main } from '@/components/layout/main'
import { cn } from '@/lib/utils'

export const RISIKO_MAIN_CLASS =
  'flex flex-1 flex-col gap-5 sm:gap-6 pb-12 min-w-0'

type RisikoMainProps = HTMLAttributes<HTMLElement> & {
  fixed?: boolean
  fluid?: boolean
  ref?: Ref<HTMLElement>
}

export function RisikoMain({ className, ...props }: RisikoMainProps) {
  return <Main className={cn(RISIKO_MAIN_CLASS, className)} {...props} />
}
