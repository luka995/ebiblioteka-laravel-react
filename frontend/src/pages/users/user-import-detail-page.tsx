import { useEffect, useRef, useState, type FormEvent, type MouseEvent } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { ArrowLeft, Ban, Pencil, Play, RotateCw, Search, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { api, apiPaths, ApiError } from '@/lib/api'
import { useAuth } from '@/hooks/useAuth'
import { useUserImportPolling } from '@/hooks/useUserImportPolling'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { PageLoader } from '@/components/ui/loader'
import { PaginationBar } from '@/components/pagination-bar'
import {
  AlertDialog,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { ImportPreparationAlert } from '@/components/imports/import-preparation-alert'
import { UserImportRowEditModal } from '@/components/users/user-import-row-edit-modal'
import type {
  PaginatedResponse,
  UserImport,
  UserImportFailureCode,
  UserImportField,
  UserImportRow,
  UserImportRowStatus,
  UserImportSelectionResponse,
  UserImportStatus,
} from '@/types'

const PAGE_SIZE_OPTIONS = [50, 100, 200]

const FAILURE_CODES: UserImportFailureCode[] = [
  'missing_first_name',
  'missing_last_name',
  'missing_username',
  'invalid_email',
  'invalid_username',
  'invalid_jmbg',
  'duplicate_email',
  'duplicate_username',
  'duplicate_jmbg',
  'account_inactive',
  'ambiguous_identity',
  'identity_conflict',
  'invalid_class_grade',
  'missing_school_year',
  'missing_actor',
  'class_inactive',
  'user_creation_failed',
  'membership_failed',
  'barcode_generation_failed',
  'class_creation_failed',
  'class_enrollment_failed',
  'tag_creation_failed',
  'invalid_field_value',
  'file_unreadable',
  'missing_columns',
  'duplicate_headers',
  'no_rows',
  'too_many_rows',
  'job_failed',
  'unexpected_error',
]

const IMPORT_FIELDS: UserImportField[] = [
  'first_name',
  'last_name',
  'username',
  'email',
  'jmbg',
  'address',
  'city',
  'post_code',
  'class',
  'tags',
]

const IMPORT_STATUS_VARIANTS: Record<UserImportStatus, 'default' | 'secondary' | 'destructive' | 'outline'> = {
  pending: 'secondary',
  ready: 'default',
  processing: 'secondary',
  completed: 'default',
  completed_with_errors: 'outline',
  failed: 'destructive',
  cancelled: 'outline',
}

const ROW_STATUS_VARIANTS: Record<UserImportRowStatus, 'default' | 'secondary' | 'destructive' | 'outline'> = {
  pending: 'secondary',
  processing: 'outline',
  imported: 'default',
  failed: 'destructive',
}

interface RowFilters {
  status: '' | UserImportRowStatus
  failure_code: '' | UserImportFailureCode
  search: string
}

interface MatchingSelection {
  status: 'pending' | 'failed'
  count: number
  filters: {
    status: 'pending' | 'failed'
    failure_code?: UserImportFailureCode
    search?: string
  }
}

type RowDataView = 'original' | 'effective' | 'resolved'

function getErrorMessage(error: unknown, fallback: string): string {
  if (!(error instanceof ApiError)) return fallback
  const validationMessage = Object.values(error.validationErrors ?? {}).flat()[0]
  return error.messageText ?? validationMessage ?? fallback
}

function displayValue(value: unknown): string {
  if (value === null || value === undefined || value === '') return ''
  if (Array.isArray(value)) return value.map((part) => String(part)).join(', ')
  if (typeof value === 'object') return JSON.stringify(value)
  return String(value)
}

function renderValue(value: unknown): string {
  return displayValue(value) || '—'
}

function rowStatusIsSelectable(status: UserImportRowStatus): status is 'pending' | 'failed' {
  return status === 'pending' || status === 'failed'
}

function SummaryCard({ label, value }: { label: string; value: number }) {
  return (
    <div className="rounded-lg border p-3">
      <p className="text-xs text-muted-foreground">{label}</p>
      <p className="mt-1 text-2xl font-semibold">{value}</p>
    </div>
  )
}

export function UserImportDetailPage() {
  const { t } = useTranslation()
  const { can, activeLibrary, isLoading } = useAuth()
  const { id: routeId } = useParams()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const importId = Number(routeId)
  const libraryId = activeLibrary?.id ?? null
  const [filters, setFilters] = useState<RowFilters>({ status: '', failure_code: '', search: '' })
  const [searchInput, setSearchInput] = useState('')
  const [page, setPage] = useState(1)
  const [perPage, setPerPage] = useState(200)
  const [selectionStatus, setSelectionStatus] = useState<'pending' | 'failed'>('pending')
  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set())
  const [matchingSelection, setMatchingSelection] = useState<MatchingSelection | null>(null)
  const [rowDataView, setRowDataView] = useState<RowDataView>('effective')
  const [confirmOpen, setConfirmOpen] = useState(false)
  const [actionPending, setActionPending] = useState(false)
  const [cancelOpen, setCancelOpen] = useState(false)
  const [deleteOpen, setDeleteOpen] = useState(false)
  const [lifecyclePending, setLifecyclePending] = useState(false)
  const [preparationActionPending, setPreparationActionPending] = useState(false)
  const [editingRow, setEditingRow] = useState<UserImportRow | null>(null)
  const previousStatus = useRef<UserImportStatus | null>(null)

  const importQuery = useQuery({
    queryKey: ['user-import', importId, libraryId],
    queryFn: () => api.get<{ data: UserImport }>(apiPaths.userImport(importId)),
    enabled: libraryId !== null && can('user_imports.viewAny') && Number.isInteger(importId) && importId > 0,
  })

  const userImport = importQuery.data?.data
  const importBusy = userImport?.status === 'pending' || userImport?.status === 'processing'
  const canCancelImport = userImport?.can?.cancel === true
    && userImport.imported_rows === 0
    && (userImport.status === 'pending' || userImport.status === 'ready' || userImport.status === 'processing')
  const canDeleteImport = userImport?.can?.delete === true
    && userImport.imported_rows === 0
    && userImport.status !== 'processing'

  const rowQuery = useQuery({
    queryKey: ['user-import-rows', importId, libraryId, filters, page, perPage],
    queryFn: async () => {
      const query = new URLSearchParams({
        page: String(page),
        per_page: String(perPage),
        sort: 'row_number',
        direction: 'asc',
      })
      if (filters.status) query.set('status', filters.status)
      if (filters.failure_code) query.set('failure_code', filters.failure_code)
      if (filters.search) query.set('search', filters.search)
      return api.get<PaginatedResponse<UserImportRow>>(
        `${apiPaths.userImportRows(importId)}?${query.toString()}`,
      )
    },
    enabled: userImport !== undefined,
  })
  useUserImportPolling(importId, userImport?.status)

  useEffect(() => {
    if (!userImport) return
    const previous = previousStatus.current
    if (previous !== null && previous !== userImport.status) {
      if (userImport.status === 'completed') toast.success(t('userImports.notifications.completed'))
      if (userImport.status === 'completed_with_errors') toast.warning(t('userImports.notifications.completedWithErrors'))
      if (userImport.status === 'failed') {
        toast.error(userImport.failure_message ?? t('userImports.notifications.failed'))
      }
    }
    previousStatus.current = userImport.status
  }, [userImport, t])

  useEffect(() => {
    setSearchInput(filters.search)
  }, [filters.search])

  useEffect(() => {
    setEditingRow(null)
  }, [filters, page, perPage])

  const rows = rowQuery.data?.data ?? []
  const meta = rowQuery.data?.meta
  const matchingCount = selectionStatus === 'pending'
    ? (meta?.matching_pending_rows ?? 0)
    : (meta?.matching_failed_rows ?? 0)
  const selectedCount = matchingSelection?.count ?? selectedIds.size
  const allMatchingSelected = matchingSelection !== null
  const canStart = userImport?.status === 'ready'
  const canRetry = userImport !== undefined
    && ['ready', 'completed', 'completed_with_errors', 'failed'].includes(userImport.status)
    && !importBusy
  const canSelect = !importBusy && (selectionStatus === 'pending' ? canStart : canRetry)
  const filterStatusConflicts = filters.status !== '' && filters.status !== selectionStatus

  const clearSelection = () => {
    setSelectedIds(new Set())
    setMatchingSelection(null)
  }

  const updateFilter = <K extends keyof RowFilters>(key: K, value: RowFilters[K]) => {
    setFilters((current) => ({ ...current, [key]: value }))
    setPage(1)
    clearSelection()
  }

  const submitSearch = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    updateFilter('search', searchInput.trim())
  }

  const toggleMatchingSelection = () => {
    if (allMatchingSelected) {
      clearSelection()
      return
    }
    if (filterStatusConflicts || matchingCount === 0) return

    const snapshot: MatchingSelection = {
      status: selectionStatus,
      count: matchingCount,
      filters: { status: selectionStatus },
    }
    if (filters.failure_code) snapshot.filters.failure_code = filters.failure_code
    if (filters.search) snapshot.filters.search = filters.search

    setSelectedIds(new Set())
    setMatchingSelection(snapshot)
  }

  const toggleRowSelection = (row: UserImportRow, checked: boolean) => {
    if (!rowStatusIsSelectable(row.status) || row.status !== selectionStatus || matchingSelection) return
    setSelectedIds((current) => {
      const next = new Set(current)
      if (checked) next.add(row.id)
      else next.delete(row.id)
      return next
    })
  }

  const changeSelectionStatus = (status: 'pending' | 'failed') => {
    setSelectionStatus(status)
    clearSelection()
  }

  const submitSelection = async () => {
    if (!userImport || selectedCount === 0) return
    setActionPending(true)
    try {
      const body = matchingSelection
        ? { all_matching: true, filters: matchingSelection.filters }
        : { row_ids: Array.from(selectedIds) }
      const endpoint = selectionStatus === 'pending'
        ? apiPaths.userImportStart(importId)
        : apiPaths.userImportRetry(importId)
      const result = await api.post<UserImportSelectionResponse>(endpoint, body)
      toast.success(t('userImports.selection.accepted', { count: result.data.selected_rows }))
      clearSelection()
      setConfirmOpen(false)
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['user-import', importId] }),
        queryClient.invalidateQueries({ queryKey: ['user-import-rows', importId] }),
      ])
    } catch (error) {
      toast.error(getErrorMessage(error, t('errors.unexpected')))
    } finally {
      setActionPending(false)
    }
  }

  const openRowEditor = (event: MouseEvent<HTMLTableRowElement>, row: UserImportRow) => {
    const target = event.target as HTMLElement

    if (target.closest('a, button, input, textarea, select, label, [data-row-action]')) {
      return
    }

    if (importBusy || (row.status !== 'pending' && row.status !== 'failed')) {
      return
    }

    setEditingRow(row)
  }

  const cancelImport = async () => {
    if (!userImport) return
    setLifecyclePending(true)
    try {
      await api.post(apiPaths.userImportCancel(importId))
      toast.success(t('userImports.actions.cancelled'))
      setCancelOpen(false)
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['user-import', importId] }),
        queryClient.invalidateQueries({ queryKey: ['user-import-rows', importId] }),
        queryClient.invalidateQueries({ queryKey: ['user-imports'] }),
      ])
    } catch (error) {
      toast.error(getErrorMessage(error, t('errors.unexpected')))
    } finally {
      setLifecyclePending(false)
    }
  }

  const retryPreparation = async () => {
    setPreparationActionPending(true)

    try {
      await api.post(apiPaths.userImportRetryPreparation(importId))
      toast.success(t('imports.preparation.retrySuccess'))
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['user-import', importId] }),
        queryClient.invalidateQueries({ queryKey: ['user-import-rows', importId] }),
        queryClient.invalidateQueries({ queryKey: ['user-imports'] }),
      ])
    } catch (error) {
      toast.error(getErrorMessage(error, t('errors.unexpected')))
    } finally {
      setPreparationActionPending(false)
    }
  }

  const deleteImport = async () => {
    setLifecyclePending(true)
    try {
      await api.delete(apiPaths.userImport(importId))
      toast.success(t('userImports.actions.deleted'))
      setDeleteOpen(false)
      await queryClient.invalidateQueries({ queryKey: ['user-imports'] })
      navigate('/users/imports')
    } catch (error) {
      toast.error(getErrorMessage(error, t('errors.unexpected')))
    } finally {
      setLifecyclePending(false)
    }
  }

  if (isLoading) return <PageLoader />

  if (!can('user_imports.viewAny')) {
    return <p className="text-sm text-muted-foreground">{t('errors.forbidden')}</p>
  }

  if (libraryId === null) {
    return <p className="text-sm text-muted-foreground">{t('userImports.activeLibraryRequired')}</p>
  }

  if (importQuery.isLoading) return <PageLoader />

  if (importQuery.isError || !userImport) {
    return (
      <div className="space-y-4">
        <Button asChild variant="outline">
          <Link to="/users/imports"><ArrowLeft />{t('userImports.backToImports')}</Link>
        </Button>
        <p className="text-sm text-destructive">
          {getErrorMessage(importQuery.error, t('errors.unexpected'))}
        </p>
      </div>
    )
  }

  const allMatchingChecked = allMatchingSelected && matchingSelection.status === selectionStatus
  const headerCheckboxDisabled = !canSelect || filterStatusConflicts || matchingCount === 0

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="space-y-2">
          <Button asChild variant="outline" size="sm">
            <Link to="/users/imports"><ArrowLeft />{t('userImports.backToImports')}</Link>
          </Button>
          <div>
            <div className="flex flex-wrap items-center gap-2">
              <h2 className="font-brand-heading text-2xl font-bold tracking-tight">{userImport.original_filename}</h2>
              <Badge variant={IMPORT_STATUS_VARIANTS[userImport.status]}>
                {t(`userImports.status.${userImport.status}`)}
              </Badge>
            </div>
            <p className="mt-1 text-sm text-muted-foreground">
              {t('userImports.detail.subtitle', {
                library: userImport.library_name ?? activeLibrary?.name ?? '',
                schoolYear: userImport.school_year_name ?? '—',
                sheet: userImport.sheet_name ?? '—',
              })}
            </p>
          </div>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {canCancelImport ? (
            <Button variant="outline" size="sm" onClick={() => setCancelOpen(true)}>
              <Ban />{t('userImports.actions.cancel')}
            </Button>
          ) : null}
          {canDeleteImport ? (
            <Button variant="destructive" size="sm" onClick={() => setDeleteOpen(true)}>
              <Trash2 />{t('userImports.actions.delete')}
            </Button>
          ) : null}
        </div>
      </div>

      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
        <SummaryCard label={t('userImports.summary.total')} value={userImport.total_rows} />
        <SummaryCard label={t('userImports.summary.available')} value={userImport.pending_rows} />
        <SummaryCard label={t('userImports.summary.preparationFailed')} value={userImport.preparation_failed_rows} />
        <SummaryCard label={t('userImports.summary.processing')} value={userImport.processing_rows} />
        <SummaryCard label={t('userImports.summary.imported')} value={userImport.imported_rows} />
        <SummaryCard label={t('userImports.summary.importFailed')} value={userImport.import_failed_rows} />
      </div>

      <ImportPreparationAlert
        state={userImport.preparation_state}
        label={userImport.preparation_state_label}
        message={userImport.preparation_message}
        elapsedSeconds={userImport.preparation_elapsed_seconds}
        canRetry={userImport.can_retry_preparation}
        actionPending={preparationActionPending}
        onRetry={() => void retryPreparation()}
      />

      {userImport.failure_message ? (
        <div className="rounded-md border border-destructive/40 bg-destructive/5 p-4 text-sm text-destructive">
          {userImport.failure_message}
        </div>
      ) : null}

      <div className="space-y-4 rounded-lg border p-4">
        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
          <label className="grid gap-1 text-sm">
            <span>{t('userImports.filters.status')}</span>
            <select
              className="h-9 rounded-md border border-input bg-background px-3 text-sm"
              value={filters.status}
              onChange={(event) => updateFilter('status', event.target.value as RowFilters['status'])}
            >
              <option value="">{t('userImports.filters.allStatuses')}</option>
              {(['pending', 'processing', 'imported', 'failed'] as const).map((status) => (
                <option key={status} value={status}>{t(`userImports.rowStatus.${status}`)}</option>
              ))}
            </select>
          </label>
          <label className="grid gap-1 text-sm">
            <span>{t('userImports.filters.failureCode')}</span>
            <select
              className="h-9 rounded-md border border-input bg-background px-3 text-sm"
              value={filters.failure_code}
              onChange={(event) => updateFilter('failure_code', event.target.value as RowFilters['failure_code'])}
            >
              <option value="">{t('userImports.filters.allFailureCodes')}</option>
              {FAILURE_CODES.map((code) => (
                <option key={code} value={code}>{t(`userImports.failureCodes.${code}`)}</option>
              ))}
            </select>
          </label>
          <form className="grid gap-1 text-sm" onSubmit={submitSearch}>
            <label htmlFor="user-import-search">{t('userImports.filters.search')}</label>
            <div className="flex gap-2">
              <Input
                id="user-import-search"
                value={searchInput}
                onChange={(event) => setSearchInput(event.target.value)}
                placeholder={t('userImports.filters.searchPlaceholder')}
              />
              <Button type="submit" variant="outline" aria-label={t('common.search')}>
                <Search />
              </Button>
            </div>
          </form>
        </div>

        <div className="flex flex-col gap-3 rounded-md bg-muted/40 p-3 lg:flex-row lg:items-end lg:justify-between">
          <div className="flex flex-col gap-3 sm:flex-row sm:items-end">
            <label className="grid gap-1 text-sm">
              <span>{t('userImports.selection.targetStatus')}</span>
              <select
                className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                value={selectionStatus}
                onChange={(event) => changeSelectionStatus(event.target.value as 'pending' | 'failed')}
                disabled={importBusy}
              >
                <option value="pending">{t('userImports.selection.pending')}</option>
                <option value="failed">{t('userImports.selection.failed')}</option>
              </select>
            </label>
            <p className="max-w-xl text-sm text-muted-foreground">
              {allMatchingSelected
                ? t('userImports.selection.allSelected', { count: matchingSelection.count })
                : t('userImports.selection.selected', { count: selectedCount })}
            </p>
          </div>
          <div className="flex flex-wrap gap-2">
            {selectedCount > 0 ? (
              <Button variant="outline" onClick={clearSelection}>
                {t('userImports.selection.clear')}
              </Button>
            ) : null}
            <Button
              variant="brand"
              onClick={() => setConfirmOpen(true)}
              disabled={!canSelect || selectedCount === 0}
            >
              {selectionStatus === 'pending' ? <Play /> : <RotateCw />}
              {selectionStatus === 'pending' ? t('userImports.selection.start') : t('userImports.selection.retry')}
            </Button>
          </div>
        </div>

        {filterStatusConflicts ? (
          <p className="text-sm text-muted-foreground">{t('userImports.selection.statusFilterConflict')}</p>
        ) : null}

        {rowQuery.isError ? (
          <div className="rounded-md border border-destructive/40 p-4 text-sm text-destructive">
            {getErrorMessage(rowQuery.error, t('errors.unexpected'))}
            <Button variant="link" className="ml-2" onClick={() => void rowQuery.refetch()}>
              {t('userImports.retry')}
            </Button>
          </div>
        ) : (
          <>
            <label className="flex w-fit items-center gap-2 text-sm">
              <span>{t('userImports.rows.dataView')}</span>
              <select
                className="h-9 rounded-md border border-input bg-background px-3"
                value={rowDataView}
                onChange={(event) => setRowDataView(event.target.value as RowDataView)}
              >
                <option value="original">{t('userImports.rows.originalData')}</option>
                <option value="effective">{t('userImports.rows.effectiveData')}</option>
                <option value="resolved">{t('userImports.rows.resolvedData')}</option>
              </select>
            </label>

            <div className="rounded-md border">
              <Table className="min-w-max" containerClassName="max-h-[70vh] overflow-y-auto">
                <TableHeader className="sticky top-0 z-20 bg-background shadow-sm [&_th]:sticky [&_th]:top-0 [&_th]:bg-background">
                  <TableRow>
                    <TableHead className="sticky left-0 z-30 w-28 min-w-28 bg-background">
                      <div className="flex items-center gap-1.5">
                        <Checkbox
                          checked={allMatchingChecked}
                          onCheckedChange={toggleMatchingSelection}
                          disabled={headerCheckboxDisabled}
                          aria-label={t('userImports.selection.selectAllMatching', { count: matchingCount })}
                        />
                        <span>{t('userImports.table.row')}</span>
                      </div>
                    </TableHead>
                    <TableHead>{t('userImports.table.status')}</TableHead>
                    <TableHead>{t('userImports.table.failure')}</TableHead>
                    {IMPORT_FIELDS.map((field) => (
                      <TableHead key={field}>{t(`userImports.fields.${field}`)}</TableHead>
                    ))}
                    <TableHead>{t('userImports.table.barcode')}</TableHead>
                    <TableHead>{t('userImports.table.user')}</TableHead>
                    <TableHead>{t('userImports.table.actions')}</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {rowQuery.isLoading ? (
                    <TableRow><TableCell colSpan={IMPORT_FIELDS.length + 6}><PageLoader /></TableCell></TableRow>
                  ) : rows.length === 0 ? (
                    <TableRow>
                      <TableCell colSpan={IMPORT_FIELDS.length + 6} className="p-8 text-center text-muted-foreground">
                        {t('userImports.rows.empty')}
                      </TableCell>
                    </TableRow>
                  ) : rows.map((row) => {
                    const rowEditable = !importBusy && (row.status === 'pending' || row.status === 'failed')
                    const rowSelectable = canSelect
                      && row.status === selectionStatus
                      && rowStatusIsSelectable(row.status)
                    const checked = allMatchingSelected
                      ? row.status === selectionStatus
                      : selectedIds.has(row.id)
                    const rowPayload = rowDataView === 'original'
                      ? row.raw_payload
                      : rowDataView === 'resolved'
                        ? row.resolved_payload ?? {}
                        : row.effective_input

                    return (
                      <TableRow
                        key={row.id}
                        onClick={(event) => openRowEditor(event, row)}
                        className={rowEditable ? 'cursor-pointer' : undefined}
                      >
                        <TableCell className="sticky left-0 z-10 w-28 min-w-28 bg-background font-medium">
                          <div className="flex items-center gap-2">
                            <Checkbox
                              checked={checked}
                              disabled={!rowSelectable || allMatchingSelected}
                              onCheckedChange={(value) => toggleRowSelection(row, value === true)}
                              aria-label={t('userImports.selection.selectRow', { row: row.row_number })}
                            />
                            {row.row_number}
                          </div>
                        </TableCell>
                        <TableCell>
                          <Badge variant={ROW_STATUS_VARIANTS[row.status]}>
                            {t(`userImports.rowStatus.${row.status}`)}
                          </Badge>
                        </TableCell>
                        <TableCell className="max-w-56 whitespace-normal">
                          {row.failure_code ? (
                            <>
                              {row.failure_stage ? (
                                <p className="text-xs font-medium text-muted-foreground">
                                  {t(`userImports.failureStages.${row.failure_stage}`)}
                                </p>
                              ) : null}
                              <p className="font-medium">{row.failure_code_label ?? t(`userImports.failureCodes.${row.failure_code}`)}</p>
                              {row.failure_message ? <p className="text-xs text-muted-foreground">{row.failure_message}</p> : null}
                            </>
                          ) : '—'}
                        </TableCell>
                        {IMPORT_FIELDS.map((field) => (
                          <TableCell key={field} className="max-w-64 whitespace-normal">
                            {renderValue(rowPayload[field])}
                            {rowDataView === 'effective' && Object.prototype.hasOwnProperty.call(row.input_overrides, field) ? (
                              <span className="ml-1 text-xs text-muted-foreground">
                                {t('userImports.rows.previewCorrection')}
                              </span>
                            ) : null}
                          </TableCell>
                        ))}
                        <TableCell className="font-mono text-xs">{row.bar_code ?? '—'}</TableCell>
                        <TableCell>
                          {row.user_id ? (
                            <Button asChild variant="link" className="h-auto p-0">
                              <Link to={`/users/${row.user_id}`}>{row.assigned_user ?? `#${row.user_id}`}</Link>
                            </Button>
                          ) : '—'}
                        </TableCell>
                        <TableCell>
                          {rowEditable ? (
                            <Button
                              variant="ghost"
                              size="icon-sm"
                              onClick={() => setEditingRow(row)}
                              aria-label={t('userImports.rows.edit')}
                              data-row-action
                            >
                              <Pencil />
                            </Button>
                          ) : '—'}
                        </TableCell>
                      </TableRow>
                    )
                  })}
                </TableBody>
              </Table>
            </div>

            <div className="flex items-center justify-between gap-3">
              <label className="flex items-center gap-2 text-sm text-muted-foreground">
                {t('userImports.rows.perPage')}
                <select
                  className="h-9 rounded-md border border-input bg-background px-2"
                  value={perPage}
                  onChange={(event) => {
                    setPerPage(Number(event.target.value))
                    setPage(1)
                  }}
                >
                  {PAGE_SIZE_OPTIONS.map((size) => (
                    <option key={size} value={size}>{size}</option>
                  ))}
                </select>
              </label>
              {rowQuery.data ? (
                <PaginationBar
                  currentPage={rowQuery.data.meta.current_page}
                  lastPage={rowQuery.data.meta.last_page}
                  total={rowQuery.data.meta.total}
                  perPage={rowQuery.data.meta.per_page}
                  onPageChange={setPage}
                />
              ) : null}
            </div>
          </>
        )}
      </div>

      <UserImportRowEditModal
        open={editingRow !== null}
        importId={importId}
        row={editingRow}
        onClose={() => setEditingRow(null)}
        onSaved={() => {
          setEditingRow(null)
          void Promise.all([
            queryClient.invalidateQueries({ queryKey: ['user-import', importId] }),
            queryClient.invalidateQueries({ queryKey: ['user-import-rows', importId] }),
          ])
        }}
      />

      <AlertDialog open={confirmOpen} onOpenChange={setConfirmOpen}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>
              {selectionStatus === 'pending' ? t('userImports.selection.startTitle') : t('userImports.selection.retryTitle')}
            </AlertDialogTitle>
            <AlertDialogDescription>
              {t('userImports.selection.confirm', { count: selectedCount })}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={actionPending}>{t('common.cancel')}</AlertDialogCancel>
            <Button variant="brand" onClick={() => void submitSelection()} disabled={actionPending}>
              {actionPending ? t('common.saving') : t('common.confirm')}
            </Button>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      <AlertDialog open={cancelOpen} onOpenChange={setCancelOpen}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{t('userImports.actions.cancelTitle')}</AlertDialogTitle>
            <AlertDialogDescription>{t('userImports.actions.cancelDescription')}</AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={lifecyclePending}>{t('common.cancel')}</AlertDialogCancel>
            <Button variant="destructive" onClick={() => void cancelImport()} disabled={lifecyclePending}>
              {lifecyclePending ? t('common.saving') : t('userImports.actions.cancel')}
            </Button>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      <AlertDialog open={deleteOpen} onOpenChange={setDeleteOpen}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{t('userImports.actions.deleteTitle')}</AlertDialogTitle>
            <AlertDialogDescription>{t('userImports.actions.deleteDescription')}</AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={lifecyclePending}>{t('common.cancel')}</AlertDialogCancel>
            <Button variant="destructive" onClick={() => void deleteImport()} disabled={lifecyclePending}>
              {lifecyclePending ? t('common.saving') : t('userImports.actions.delete')}
            </Button>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  )
}
