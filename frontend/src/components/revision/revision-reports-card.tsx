import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Download, FileText, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { api, apiPaths, ApiError, downloadBlob } from '@/lib/api'
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Spinner } from '@/components/ui/loader'
import { useRevisionReports, isRevisionReportPending } from '@/hooks/useRevisionReports'
import type { RevisionReport } from '@/types'

interface RevisionReportsCardProps {
  libraryId: number | null
}

export function RevisionReportsCard({ libraryId }: RevisionReportsCardProps) {
  const { t } = useTranslation()
  const query = useRevisionReports(libraryId)
  const [downloadingId, setDownloadingId] = useState<number | null>(null)
  const [deletingReport, setDeletingReport] = useState<RevisionReport | null>(null)
  const [isDeleting, setIsDeleting] = useState(false)

  const reports = query.data?.data ?? []

  const download = async (report: RevisionReport) => {
    setDownloadingId(report.id)
    try {
      const blob = await api.download(apiPaths.revisionReportDownload(report.id))
      downloadBlob(blob, `zapisnik-o-reviziji-${report.from_date}-${report.to_date}-${report.id}.pdf`)
    } catch (error) {
      if (error instanceof ApiError) toast.error(error.messageText ?? t('errors.unexpected'))
    } finally {
      setDownloadingId(null)
    }
  }

  const remove = async () => {
    if (!deletingReport) return
    setIsDeleting(true)

    try {
      await api.delete(apiPaths.revisionReport(deletingReport.id))
      await query.refetch()
      toast.success(t('revision.reportDeleted'))
      setDeletingReport(null)
    } catch (error) {
      if (error instanceof ApiError) toast.error(error.messageText ?? t('errors.unexpected'))
    } finally {
      setIsDeleting(false)
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2 font-brand-heading text-lg">
          <FileText className="size-4 text-brand" />
          {t('revision.reportsTitle')}
        </CardTitle>
      </CardHeader>
      <CardContent>
        {query.isLoading ? (
          <div className="flex items-center gap-2 text-sm text-muted-foreground">
            <Spinner className="size-4" />
            {t('common.loading')}
          </div>
        ) : reports.length === 0 ? (
          <p className="text-sm text-muted-foreground">{t('revision.reportsEmpty')}</p>
        ) : (
          <div className="space-y-2">
            {reports.map((report) => (
              <div
                key={report.id}
                className="flex flex-col gap-2 rounded-md border px-3 py-2 sm:flex-row sm:items-center sm:justify-between"
              >
                <div className="min-w-0">
                  <p className="text-sm font-medium">
                    {t('revision.reportPeriod')}: {report.from_date} – {report.to_date}
                  </p>
                  <p className="text-xs text-muted-foreground">
                    {report.created_at}
                    {report.requested_by ? ` · ${report.requested_by}` : ''}
                  </p>
                </div>
                <div className="flex items-center gap-2">
                  {isRevisionReportPending(report) ? (
                    <span className="inline-flex items-center gap-2 text-xs text-muted-foreground">
                      <Spinner className="size-3.5" />
                      {report.status_label}
                    </span>
                  ) : (
                    <Badge variant={report.status === 'completed' ? 'default' : 'destructive'}>
                      {report.status_label}
                    </Badge>
                  )}
                  {report.status === 'completed' && report.can?.download ? (
                    <Button
                      variant="outline"
                      size="sm"
                      disabled={downloadingId === report.id}
                      onClick={() => void download(report)}
                    >
                      {downloadingId === report.id ? <Spinner className="size-4" /> : <Download />}
                      {t('revision.reportDownload')}
                    </Button>
                  ) : null}
                  {report.can?.delete ? (
                    <Button
                      variant="ghost"
                      size="icon-sm"
                      onClick={() => setDeletingReport(report)}
                      aria-label={t('common.delete')}
                      title={t('common.delete')}
                    >
                      <Trash2 />
                    </Button>
                  ) : null}
                  {report.status === 'failed' && report.failure_reason ? (
                    <span className="max-w-48 truncate text-xs text-destructive" title={report.failure_reason}>
                      {report.failure_reason}
                    </span>
                  ) : null}
                </div>
              </div>
            ))}
          </div>
        )}
      </CardContent>

      <AlertDialog open={deletingReport !== null} onOpenChange={(value) => !value && setDeletingReport(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{t('revision.reportDeleteTitle')}</AlertDialogTitle>
            <AlertDialogDescription>{t('revision.reportDeleteDescription')}</AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={isDeleting}>{t('common.cancel')}</AlertDialogCancel>
            <AlertDialogAction variant="destructive" onClick={() => void remove()} disabled={isDeleting}>
              {t('common.delete')}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </Card>
  )
}
