import { useTranslation } from 'react-i18next'
import { RotateCw, TriangleAlert } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Spinner } from '@/components/ui/loader'
import type { ImportPreparationState } from '@/types'

interface ImportPreparationOverlayProps {
  open: boolean
  state?: ImportPreparationState | null
  label?: string | null
  message?: string | null
  elapsedSeconds?: number
  canRetry?: boolean
  actionPending?: boolean
  onRetry: () => void
  onCancel: () => void
  onClose: () => void
}

export function ImportPreparationOverlay({
  open,
  state,
  label,
  message,
  elapsedSeconds = 0,
  canRetry = false,
  actionPending = false,
  onRetry,
  onCancel,
  onClose,
}: ImportPreparationOverlayProps) {
  const { t } = useTranslation()

  if (!open) return null

  const stalled = state === 'queued_stalled' || state === 'running_stalled'
  const elapsed = t('imports.preparation.elapsed', { seconds: elapsedSeconds })

  return (
    <div
      className="fixed inset-0 z-[100] flex items-center justify-center bg-background/85 backdrop-blur-sm"
      role="status"
      aria-live="polite"
      aria-busy={!stalled}
    >
      <div className="mx-4 max-w-md rounded-lg border bg-card p-6 text-center shadow-lg">
        {stalled ? (
          <>
            <TriangleAlert className="mx-auto size-8 text-amber-600" />
            <p className="mt-4 font-medium">
              {label ?? t('imports.preparation.stalledTitle')}
            </p>
            <p className="mt-1 text-sm text-muted-foreground">
              {message ?? t('imports.preparation.stalledDescription')}
            </p>
            <p className="mt-2 text-xs text-muted-foreground">{elapsed}</p>
            <div className="mt-4 flex flex-wrap justify-center gap-2">
              {canRetry ? (
                <Button onClick={onRetry} disabled={actionPending}>
                  <RotateCw />
                  {t('imports.preparation.retry')}
                </Button>
              ) : null}
              <Button variant="outline" onClick={onCancel} disabled={actionPending}>
                {t('common.cancel')}
              </Button>
              <Button variant="ghost" onClick={onClose} disabled={actionPending}>
                {t('common.close')}
              </Button>
            </div>
          </>
        ) : (
          <>
            <Spinner className="mx-auto size-8 text-brand" />
            <p className="mt-4 font-medium">{message ?? t('imports.preparation.preparing')}</p>
            <p className="mt-1 text-sm text-muted-foreground">
              {state === 'queued'
                ? t('imports.preparation.queuedDescription')
                : t('imports.preparation.preparingDescription')}
            </p>
            <p className="mt-2 text-xs text-muted-foreground">{elapsed}</p>
          </>
        )}
      </div>
    </div>
  )
}
