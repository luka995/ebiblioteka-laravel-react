import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { AlertTriangle, ArchiveX, Camera, CheckCircle2, ExternalLink, FileDown, ScanBarcode, Search, Undo2 } from 'lucide-react'
import { toast } from 'sonner'
import { api, apiPaths, ApiError } from '@/lib/api'
import { normalizeBarcode } from '@/lib/barcode'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { DateInput } from '@/components/ui/date-input'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { PageLoader } from '@/components/ui/loader'
import { BookCopyRecErrorDialog, BookCopyWriteOffDialog } from '@/components/books/book-copy-action-dialogs'
import { BarcodeScannerDialog } from '@/components/barcode/barcode-scanner-dialog'
import { RevisionReportDialog } from '@/components/revision/revision-report-dialog'
import { RevisionReportsCard } from '@/components/revision/revision-reports-card'
import { useAuth } from '@/hooks/useAuth'
import { useIsMobile } from '@/hooks/useIsMobile'
import type { BookCopyConfirmation, BookCopyLookup, BookCopyStatus } from '@/types'

const STATUS_VARIANTS: Record<BookCopyStatus, 'default' | 'secondary' | 'destructive' | 'outline'> = {
  available: 'default',
  borrowed: 'secondary',
  reserved: 'outline',
  record_error: 'outline',
  written_off: 'destructive',
  archived: 'secondary',
}

interface RecentAction {
  key: string
  kind: 'confirmed' | 'write_off_created'
  copy: BookCopyLookup
  confirmationId?: number
  at: Date
}

function today(): string {
  return new Date().toISOString().slice(0, 10)
}

export function RevisionPage() {
  const { t } = useTranslation()
  const { can, activeLibrary, isLoading } = useAuth()
  const isMobile = useIsMobile()
  const queryClient = useQueryClient()
  const inputRef = useRef<HTMLInputElement>(null)
  const [barcode, setBarcode] = useState('')
  const [copy, setCopy] = useState<BookCopyLookup | null>(null)
  const [lookupError, setLookupError] = useState<string | null>(null)
  const [isLookingUp, setIsLookingUp] = useState(false)
  const [confirmedOn, setConfirmedOn] = useState(today())
  const [isConfirming, setIsConfirming] = useState(false)
  const [writeOffCopy, setWriteOffCopy] = useState<BookCopyLookup | null>(null)
  const [recErrorCopy, setRecErrorCopy] = useState<BookCopyLookup | null>(null)
  const [recent, setRecent] = useState<RecentAction[]>([])
  const [reportOpen, setReportOpen] = useState(false)
  const [scannerOpen, setScannerOpen] = useState(false)

  const focusScanner = () => {
    requestAnimationFrame(() => inputRef.current?.focus())
  }

  useEffect(() => {
    if (!isLoading && activeLibrary) focusScanner()
  }, [isLoading, activeLibrary])

  const lookup = async (value: string, options?: { focusInput?: boolean }) => {
    const normalized = normalizeBarcode(value)
    if (!normalized) return

    setIsLookingUp(true)
    setLookupError(null)

    try {
      const response = await api.get<{ data: BookCopyLookup }>(
        `${apiPaths.bookCopyLookup}?barcode=${encodeURIComponent(normalized)}`,
      )
      setCopy(response.data)
      setConfirmedOn(today())
      setBarcode('')
    } catch (error) {
      setCopy(null)
      setLookupError(
        error instanceof ApiError
          ? error.messageText ?? (error.status === 404 ? t('revision.notFound') : t('errors.unexpected'))
          : t('errors.unexpected'),
      )
      setBarcode('')
    } finally {
      setIsLookingUp(false)
      if (options?.focusInput !== false) focusScanner()
    }
  }

  const confirm = async () => {
    if (!copy) return
    setIsConfirming(true)

    try {
      const response = await api.post<{ data: BookCopyConfirmation }>(
        apiPaths.bookCopyConfirmations(copy.id),
        { confirmed_on: confirmedOn || null },
      )

      const updated: BookCopyLookup = {
        ...copy,
        confirmed_today: true,
        last_confirmation: response.data,
      }

      setCopy(updated)
      const entry: RecentAction = {
        key: `confirmation-${response.data.id}`,
        kind: 'confirmed',
        copy: updated,
        confirmationId: response.data.id,
        at: new Date(),
      }
      setRecent((current) => [entry, ...current].slice(0, 10))
      toast.success(t('revision.confirmed'))
    } catch (error) {
      if (error instanceof ApiError) toast.error(error.messageText ?? t('errors.unexpected'))
    } finally {
      setIsConfirming(false)
      focusScanner()
    }
  }

  const handleWriteOffSuccess = () => {
    const current = writeOffCopy
    setWriteOffCopy(null)
    if (!current) return

    if (!current.active_write_off) {
      const entry: RecentAction = {
        key: `write-off-${current.id}-${Date.now()}`,
        kind: 'write_off_created',
        copy: current,
        at: new Date(),
      }
      setRecent((items) => [entry, ...items].slice(0, 10))
    }

    void lookup(current.barcode || current.order_number || '')
  }

  const handleRecErrorSuccess = () => {
    const current = recErrorCopy
    setRecErrorCopy(null)
    if (current) void lookup(current.barcode || current.order_number || '')
  }

  const undo = async (item: RecentAction) => {
    try {
      if (item.kind === 'confirmed' && item.confirmationId) {
        await api.delete(apiPaths.bookCopyConfirmation(item.copy.id, item.confirmationId))
      } else {
        await api.post(apiPaths.bookCopyWriteOffCancel(item.copy.id))
      }

      setRecent((items) => items.filter((entry) => entry.key !== item.key))
      toast.success(t('revision.undone'))

      if (copy?.id === item.copy.id) {
        void lookup(item.copy.barcode || item.copy.order_number || '')
      }
    } catch (error) {
      if (error instanceof ApiError) toast.error(error.messageText ?? t('errors.unexpected'))
    }
  }

  if (isLoading) return <PageLoader />
  if (!can('book_copies.viewAny')) return <p className="text-sm text-muted-foreground">{t('errors.forbidden')}</p>
  if (activeLibrary === null) return <p className="text-sm text-muted-foreground">{t('books.activeLibraryRequired')}</p>

  const writeOffReasons = copy?.active_write_off
    ? [
        copy.active_write_off.out_of_date ? t('books.writeOffReasons.out_of_date') : null,
        copy.active_write_off.unusable ? t('books.writeOffReasons.unusable') : null,
      ].filter(Boolean).join(', ')
    : null

  const confirmBlocked = copy
    ? copy.status === 'written_off'
      ? t('revision.writtenOffBlocked')
      : copy.rec_error
        ? t('revision.recErrorBlocked')
        : null
    : null

  const writeOffHint = copy?.borrowed
    ? t('books.copies.writeOffBorrowedHint')
    : copy?.reserved
      ? t('books.copies.writeOffReservedHint')
      : undefined

  return (
    <div className="mx-auto max-w-4xl space-y-6">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
          <h2 className="font-brand-heading text-2xl font-bold tracking-tight">{t('revision.title')}</h2>
          <p className="mt-1 text-sm text-muted-foreground">{t('revision.subtitle')}</p>
        </div>
        <Button variant="outline" onClick={() => setReportOpen(true)}>
          <FileDown />
          {t('revision.reportAction')}
        </Button>
      </div>

      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2 font-brand-heading text-lg">
            <ScanBarcode className="size-5 text-brand" />
            {t('revision.scanTitle')}
          </CardTitle>
        </CardHeader>
        <CardContent className="space-y-3">
          <form
            className="flex flex-col gap-2 sm:flex-row"
            onSubmit={(event) => {
              event.preventDefault()
              void lookup(barcode)
            }}
          >
            <Input
              ref={inputRef}
              value={barcode}
              onChange={(event) => setBarcode(event.target.value)}
              placeholder={t('revision.scanPlaceholder')}
              inputMode="numeric"
              autoComplete="off"
              autoFocus
              className="font-mono text-base sm:text-lg"
              aria-label={t('revision.scanLabel')}
            />
            <Button type="submit" variant="brand" disabled={isLookingUp || barcode.trim() === ''}>
              <Search />
              {t('revision.scanButton')}
            </Button>
            {isMobile ? (
              <Button type="button" variant="outline" onClick={() => setScannerOpen(true)}>
                <Camera />
                {t('scanner.action')}
              </Button>
            ) : null}
          </form>
          <p className="text-xs text-muted-foreground">{t('revision.scanHint')}</p>
        </CardContent>
      </Card>

      {lookupError ? (
        <Card className="border-destructive/50">
          <CardContent className="flex items-start gap-3 pt-6 text-sm text-destructive">
            <AlertTriangle className="mt-0.5 size-4 shrink-0" />
            <span>{lookupError}</span>
          </CardContent>
        </Card>
      ) : null}

      {copy ? (
        <Card>
          <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div className="min-w-0 space-y-1">
              <CardTitle className="font-brand-heading text-lg">{copy.book_name ?? t('revision.copyTitle')}</CardTitle>
              <p className="text-sm text-muted-foreground">
                {t('books.copies.invNumber')}: {copy.order_number ?? '—'} · {t('books.copies.barcode')}: {copy.barcode ?? '—'}
              </p>
            </div>
            <div className="flex flex-wrap items-center gap-2">
              <Badge variant={STATUS_VARIANTS[copy.status]}>{t(`books.status.${copy.status}`)}</Badge>
              {copy.confirmed_today ? <Badge variant="outline">{t('revision.confirmedToday')}</Badge> : null}
            </div>
          </CardHeader>
          <CardContent className="space-y-4">
            <dl className="grid gap-3 text-sm sm:grid-cols-2">
              <div>
                <dt className="text-xs text-muted-foreground">{t('revision.lastConfirmation')}</dt>
                <dd className="font-medium">
                  {copy.last_confirmation?.confirmed_on_formatted ?? t('revision.neverConfirmed')}
                </dd>
              </div>
              <div>
                <dt className="text-xs text-muted-foreground">{t('revision.writeOffState')}</dt>
                <dd className="font-medium">
                  {writeOffReasons ?? t('revision.notWrittenOff')}
                </dd>
              </div>
            </dl>

            {confirmBlocked ? (
              <div className="flex items-start gap-2 rounded-md border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-xs text-amber-800 dark:text-amber-200">
                <AlertTriangle className="mt-0.5 size-3.5 shrink-0" />
                <span>{confirmBlocked}</span>
              </div>
            ) : null}

            <div className="flex flex-col gap-3 border-t pt-4 lg:flex-row lg:items-end">
              <div className="w-full max-w-40 space-y-1.5">
                <Label htmlFor="revision-confirmed-on">{t('revision.confirmDate')}</Label>
                <DateInput id="revision-confirmed-on" value={confirmedOn} onChange={setConfirmedOn} />
              </div>
              <div className="flex flex-wrap gap-2">
                <Button
                  type="button"
                  variant="brand"
                  onClick={() => void confirm()}
                  disabled={isConfirming || !copy.can_confirm}
                >
                  <CheckCircle2 />
                  {t('revision.confirmAction')}
                </Button>
                <span title={writeOffHint} className="inline-flex">
                  <Button
                    type="button"
                    variant="outline"
                    onClick={() => setWriteOffCopy(copy)}
                    disabled={!copy.can_write_off && !copy.can_update_write_off}
                  >
                    <ArchiveX />
                    {copy.active_write_off ? t('revision.changeWriteOff') : t('revision.writeOffAction')}
                  </Button>
                </span>
                {copy.rec_error ? (
                  <Button type="button" variant="outline" onClick={() => setRecErrorCopy(copy)}>
                    {t('revision.resolveRecError')}
                  </Button>
                ) : null}
                <Button asChild variant="ghost">
                  <Link to={`/books/copies/${copy.id}`}>
                    <ExternalLink />
                    {t('revision.openCopy')}
                  </Link>
                </Button>
              </div>
            </div>
          </CardContent>
        </Card>
      ) : null}

      <Card>
        <CardHeader>
          <CardTitle className="font-brand-heading text-lg">{t('revision.recentTitle')}</CardTitle>
        </CardHeader>
        <CardContent>
          {recent.length === 0 ? (
            <p className="text-sm text-muted-foreground">{t('revision.recentEmpty')}</p>
          ) : (
            <div className="space-y-2">
              {recent.map((item) => (
                <div
                  key={item.key}
                  className="flex flex-col gap-2 rounded-md border px-3 py-2 sm:flex-row sm:items-center sm:justify-between"
                >
                  <div className="min-w-0">
                    <p className="truncate text-sm font-medium">{item.copy.book_name ?? t('revision.copyTitle')}</p>
                    <p className="text-xs text-muted-foreground">
                      {item.copy.order_number ?? '—'} · {item.at.toLocaleTimeString()}
                    </p>
                  </div>
                  <div className="flex items-center gap-2">
                    <Badge variant={item.kind === 'confirmed' ? 'default' : 'destructive'}>
                      {t(item.kind === 'confirmed' ? 'revision.confirmedBadge' : 'revision.writeOffBadge')}
                    </Badge>
                    {item.kind === 'write_off_created' || item.copy.can?.deleteConfirmation ? (
                      <Button variant="ghost" size="sm" onClick={() => void undo(item)}>
                        <Undo2 />
                        {t('revision.undo')}
                      </Button>
                    ) : null}
                  </div>
                </div>
              ))}
            </div>
          )}
        </CardContent>
      </Card>

      <RevisionReportsCard libraryId={activeLibrary.id} />

      {scannerOpen ? (
        <BarcodeScannerDialog
          open
          onClose={() => setScannerOpen(false)}
          onDetected={(value) => {
            setScannerOpen(false)
            void lookup(value, { focusInput: false })
          }}
        />
      ) : null}

      {writeOffCopy ? (
        <BookCopyWriteOffDialog
          open
          copy={writeOffCopy}
          onClose={() => setWriteOffCopy(null)}
          onSuccess={handleWriteOffSuccess}
        />
      ) : null}

      {recErrorCopy ? (
        <BookCopyRecErrorDialog
          open
          copy={recErrorCopy}
          onClose={() => setRecErrorCopy(null)}
          onSuccess={handleRecErrorSuccess}
        />
      ) : null}

      {reportOpen ? (
        <RevisionReportDialog
          open
          onClose={() => setReportOpen(false)}
          onSuccess={() => {
            void queryClient.invalidateQueries({ queryKey: ['revision-reports'] })
          }}
        />
      ) : null}
    </div>
  )
}
