import { useEffect } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import type { UserImportStatus } from '@/types'

export function useUserImportPolling(importId: number, status: UserImportStatus | undefined): void {
  const queryClient = useQueryClient()

  useEffect(() => {
    if (status !== 'pending' && status !== 'processing') return

    const timer = window.setInterval(() => {
      void Promise.all([
        queryClient.invalidateQueries({ queryKey: ['user-import', importId] }),
        queryClient.invalidateQueries({ queryKey: ['user-import-rows', importId] }),
      ])
    }, 5000)

    return () => window.clearInterval(timer)
  }, [importId, queryClient, status])
}
