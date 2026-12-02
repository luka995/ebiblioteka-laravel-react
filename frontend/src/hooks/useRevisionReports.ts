import { useEffect, useRef } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { api, apiPaths } from '@/lib/api'
import type { PaginatedResponse, RevisionReport, RevisionReportStatus } from '@/types'

const POLL_INTERVAL_MS = 10_000

export function isRevisionReportPending(report: RevisionReport): boolean {
  return report.status === 'pending' || report.status === 'processing'
}

/**
 * Lista prethodno generisanih revizijskih izveštaja sa polling-om dok je
 * neki zahtev u toku.
 */
export function useRevisionReports(libraryId: number | null, sort = 'created_at', direction = 'desc') {
  const { t } = useTranslation()

  const query = useQuery({
    queryKey: ['revision-reports', libraryId, sort, direction],
    queryFn: () =>
      api.get<PaginatedResponse<RevisionReport>>(
        `${apiPaths.revisionReports}?per_page=50&sort=${sort}&direction=${direction}`,
      ),
    enabled: libraryId !== null,
    refetchInterval: (q) => {
      const items = q.state.data?.data ?? []
      return items.some(isRevisionReportPending) ? POLL_INTERVAL_MS : false
    },
    refetchIntervalInBackground: false,
  })

  const previousStatuses = useRef<Map<number, RevisionReportStatus> | null>(null)

  useEffect(() => {
    previousStatuses.current = null
  }, [libraryId])

  useEffect(() => {
    const items = query.data?.data
    if (!items) return

    if (previousStatuses.current === null) {
      previousStatuses.current = new Map(items.map((item) => [item.id, item.status]))
      return
    }

    const previous = previousStatuses.current
    let completed = false
    let failed = false

    for (const item of items) {
      const before = previous.get(item.id)

      if (item.status === 'completed' && before !== undefined && before !== 'completed') {
        completed = true
      }
      if (item.status === 'failed' && before !== undefined && before !== 'failed') {
        failed = true
      }

      previous.set(item.id, item.status)
    }

    if (completed) toast.success(t('revision.reportReady'))
    if (failed) toast.error(t('revision.reportFailed'))
  }, [query.data, t])

  return query
}
