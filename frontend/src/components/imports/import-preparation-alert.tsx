import { useTranslation } from 'react-i18next'
import { RotateCw, TriangleAlert } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Spinner } from '@/components/ui/loader'
import type { ImportPreparationState } from '@/types'

interface ImportPreparationAlertProps {
  state?: ImportPreparationState | null
  label?: string | null
  message?: string | null
  elapsedSeconds?: number
  canRetry?: boolean
  actionPending?: boolean
  onRetry: () => void
}

export function ImportPreparationAlert({
  state,
  label,
  message,
  elapsedSeconds = 0,
  canRetry = false,
  actionPending = false,
  onRetry,
}: ImportPreparationAlertProps) {
  const { t } = useTranslation()

  if (
    state !== 'queued'
    && state !== 'preparing'
    && state !== 'queued_stalled'
    && state !== 'running_stalled'
  ) {
    return null
  }

  const stalled = state === 'queued_stalled' || state === 'running_stalled'
  const elapsed = t('imports.preparation.elapsed', { seconds: elapsedSeconds })

  return (
    <div
      className={[
        'flex flex-col gap-3 rounded-md border p-4 text-sm sm:flex-row sm:items-start sm:justify-between',
        stalled
          ? 'border-amber-500/40 bg-amber-500/10 text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200'
          : 'border-sky-500/30 bg-sky-500/5 text-sky-900 dark:border-sky-800 dark:bg-sky-950/20 dark:text-sky-200',
      ].join(' ')}
    >
      <div className="flex items-start gap-3">
        {stalled ? (
          <TriangleAlert className="mt-0.5 size-5 shrink-0" />
        ) : (
          <Spinner className="mt-0.5 size-5 shrink-0" />
        )}
        <div>
          <p className="font-medium">{label ?? (stalled ? t('imports.preparation.stalledTitle') : t('imports.preparation.preparing'))}</p>
          <p className="mt-1 opacity-80">{message ?? t('imports.preparation.preparingDescription')}</p>
          <p className="mt-1 text-xs opacity-60">{elapsed}</p>
        </div>
      </div>
      {stalled && canRetry ? (
        <Button variant="outline" onClick={onRetry} disabled={actionPending}>
          <RotateCw />
          {t('imports.preparation.retry')}
        </Button>
      ) : null}
    </div>
  )
}
