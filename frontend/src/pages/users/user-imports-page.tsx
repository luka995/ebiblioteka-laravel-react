import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { ArrowLeft, FileSpreadsheet, Plus } from 'lucide-react'
import { toast } from 'sonner'
import { api, apiPaths, ApiError } from '@/lib/api'
import { useAuth } from '@/hooks/useAuth'
import { Button } from '@/components/ui/button'
import { Badge } from '@/components/ui/badge'
import { PageLoader } from '@/components/ui/loader'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { ImportPreparationOverlay } from '@/components/imports/import-preparation-overlay'
import { UserImportUploadDialog } from '@/components/users/user-import-upload-dialog'
import type { PaginatedResponse, UserImport, UserImportStatus } from '@/types'

const IMPORT_STATUS_VARIANTS: Record<UserImportStatus, 'default' | 'secondary' | 'destructive' | 'outline'> = {
  pending: 'secondary',
  ready: 'default',
  processing: 'secondary',
  completed: 'default',
  completed_with_errors: 'outline',
  failed: 'destructive',
  cancelled: 'outline',
}

function getErrorMessage(error: unknown, fallback: string): string {
  if (!(error instanceof ApiError)) return fallback
  const validationMessage = Object.values(error.validationErrors ?? {}).flat()[0]
  return error.messageText ?? validationMessage ?? fallback
}

function formatFileSize(bytes: number): string {
  if (bytes < 1024 * 1024) return `${Math.ceil(bytes / 1024)} KB`
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`
}

export function UserImportsPage() {
  const { t } = useTranslation()
  const { can, activeLibrary, isLoading } = useAuth()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [uploadOpen, setUploadOpen] = useState(false)
  const [preparingImportId, setPreparingImportId] = useState<number | null>(null)
  const [preparationActionPending, setPreparationActionPending] = useState(false)
  const libraryId = activeLibrary?.id ?? null

  const importsQuery = useQuery({
    queryKey: ['user-imports', libraryId],
    queryFn: () => api.get<PaginatedResponse<UserImport>>(`${apiPaths.userImports}?per_page=50&sort=created_at&direction=desc`),
    enabled: libraryId !== null && can('user_imports.viewAny'),
    refetchInterval: (query) =>
      query.state.data?.data.some((item) => item.status === 'pending' || item.status === 'processing') ? 5000 : false,
  })

  const preparingQuery = useQuery({
    queryKey: ['user-import', preparingImportId, libraryId],
    queryFn: () => api.get<{ data: UserImport }>(apiPaths.userImport(preparingImportId as number)),
    enabled: preparingImportId !== null,
    refetchInterval: (query) => {
      const status = query.state.data?.data.status
      return status === 'pending' || status === 'processing' ? 1500 : false
    },
  })

  useEffect(() => {
    if (preparingImportId === null || !preparingQuery.data) return

    const state = preparingQuery.data.data.preparation_state

    if (state === 'ready') {
      setPreparingImportId(null)
      void queryClient.invalidateQueries({ queryKey: ['user-imports', libraryId] })
      navigate(`/users/imports/${preparingImportId}`)
      return
    }

    if (state === 'failed' || state === 'cancelled') {
      toast.error(preparingQuery.data.data.failure_message ?? t('userImports.upload.preparationFailed'))
      setPreparingImportId(null)
      void queryClient.invalidateQueries({ queryKey: ['user-imports', libraryId] })
    }
  }, [libraryId, navigate, preparingImportId, preparingQuery.data, queryClient, t])

  useEffect(() => {
    if (!preparingQuery.isError) return

    toast.error(getErrorMessage(preparingQuery.error, t('errors.unexpected')))
    setPreparingImportId(null)
  }, [preparingQuery.error, preparingQuery.isError, t])

  const preparingImport = preparingQuery.data?.data
  const preparationState = preparingImport?.preparation_state

  const retryPreparation = async () => {
    if (preparingImportId === null) return
    setPreparationActionPending(true)

    try {
      await api.post(apiPaths.userImportRetryPreparation(preparingImportId))
      toast.success(t('imports.preparation.retrySuccess'))
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['user-import', preparingImportId, libraryId] }),
        queryClient.invalidateQueries({ queryKey: ['user-imports', libraryId] }),
      ])
    } catch (error) {
      toast.error(getErrorMessage(error, t('errors.unexpected')))
    } finally {
      setPreparationActionPending(false)
    }
  }

  const cancelPreparation = async () => {
    if (preparingImportId === null) return
    setPreparationActionPending(true)

    try {
      await api.post(apiPaths.userImportCancel(preparingImportId))
      toast.success(t('userImports.actions.cancelled'))
      setPreparingImportId(null)
      await queryClient.invalidateQueries({ queryKey: ['user-imports', libraryId] })
    } catch (error) {
      toast.error(getErrorMessage(error, t('errors.unexpected')))
    } finally {
      setPreparationActionPending(false)
    }
  }

  if (isLoading) return <PageLoader />

  if (!can('user_imports.viewAny')) {
    return <p className="text-sm text-muted-foreground">{t('errors.forbidden')}</p>
  }

  if (libraryId === null) {
    return <p className="text-sm text-muted-foreground">{t('userImports.activeLibraryRequired')}</p>
  }

  if (importsQuery.isLoading) return <PageLoader />

  const imports = importsQuery.data?.data ?? []

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="space-y-2">
          <Button asChild variant="outline" size="sm">
            <Link to="/users">
              <ArrowLeft />
              {t('userImports.backToUsers')}
            </Link>
          </Button>
          <div>
            <h2 className="font-brand-heading text-2xl font-bold tracking-tight">{t('userImports.title')}</h2>
            <p className="mt-1 text-sm text-muted-foreground">{t('userImports.subtitle')}</p>
          </div>
        </div>
        {can('user_imports.create') ? (
          <Button variant="brand" onClick={() => setUploadOpen(true)}>
            <Plus />
            {t('userImports.upload.button')}
          </Button>
        ) : null}
      </div>

      {importsQuery.isError ? (
        <div className="rounded-md border border-destructive/40 p-4 text-sm text-destructive">
          {getErrorMessage(importsQuery.error, t('errors.unexpected'))}
          <Button variant="link" className="ml-2" onClick={() => void importsQuery.refetch()}>
            {t('userImports.retry')}
          </Button>
        </div>
      ) : imports.length === 0 ? (
        <div className="rounded-lg border border-dashed p-8 text-center">
          <FileSpreadsheet className="mx-auto size-8 text-muted-foreground" />
          <p className="mt-3 font-medium">{t('userImports.emptyTitle')}</p>
          <p className="mt-1 text-sm text-muted-foreground">{t('userImports.emptyText')}</p>
        </div>
      ) : (
        <div className="overflow-x-auto rounded-md border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{t('userImports.columns.file')}</TableHead>
                <TableHead>{t('userImports.columns.status')}</TableHead>
                <TableHead>{t('userImports.columns.rows')}</TableHead>
                <TableHead>{t('userImports.columns.requestedBy')}</TableHead>
                <TableHead>{t('userImports.columns.createdAt')}</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {imports.map((item) => (
                <TableRow key={item.id}>
                  <TableCell className="min-w-56">
                    <Link className="font-medium text-primary hover:underline" to={`/users/imports/${item.id}`}>
                      {item.original_filename}
                    </Link>
                    <p className="text-xs text-muted-foreground">
                      {formatFileSize(item.file_size)}
                      {item.school_year_name ? ` · ${item.school_year_name}` : ''}
                    </p>
                  </TableCell>
                  <TableCell>
                    <Badge variant={IMPORT_STATUS_VARIANTS[item.status]}>
                      {t(`userImports.status.${item.status}`)}
                    </Badge>
                    {item.preparation_state === 'queued_stalled' || item.preparation_state === 'running_stalled' ? (
                      <p className="mt-1 text-xs font-medium text-amber-600">
                        {t('imports.preparation.stalledTitle')}
                      </p>
                    ) : null}
                  </TableCell>
                  <TableCell className="whitespace-nowrap">
                    {t('userImports.rowCounts', {
                      pending: item.pending_rows,
                      imported: item.imported_rows,
                      failed: item.failed_rows,
                      total: item.total_rows,
                    })}
                  </TableCell>
                  <TableCell>{item.requested_by ?? '—'}</TableCell>
                  <TableCell className="whitespace-nowrap">{item.created_at || '—'}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      )}

      <ImportPreparationOverlay
        open={preparingImportId !== null}
        state={preparationState}
        label={preparingImport?.preparation_state_label}
        message={preparingImport?.preparation_message}
        elapsedSeconds={preparingImport?.preparation_elapsed_seconds ?? 0}
        canRetry={preparingImport?.can_retry_preparation ?? false}
        actionPending={preparationActionPending}
        onRetry={() => void retryPreparation()}
        onCancel={() => void cancelPreparation()}
        onClose={() => setPreparingImportId(null)}
      />

      <UserImportUploadDialog
        open={uploadOpen}
        onOpenChange={setUploadOpen}
        onUploaded={(id) => {
          setPreparingImportId(id)
          void queryClient.invalidateQueries({ queryKey: ['user-imports', libraryId] })
        }}
      />
    </div>
  )
}
