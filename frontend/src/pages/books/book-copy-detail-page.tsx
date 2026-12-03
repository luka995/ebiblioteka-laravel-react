import { useState, type ReactNode } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { ArchiveX, ArrowLeft, BookCheck, CheckCircle2, FileDown, History, Pencil, Plus, Printer, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { api, apiPaths, ApiError } from '@/lib/api'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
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
import { PageLoader } from '@/components/ui/loader'
import { BookCopyEditModal } from '@/components/books/book-copy-edit-modal'
import { BookCopyQuickAddModal } from '@/components/books/book-copy-quick-add-modal'
import { BookCopyConfirmationDialog, BookCopyRecErrorDialog, BookCopyWriteOffDialog } from '@/components/books/book-copy-action-dialogs'
import { BookCopyBarcodePrintModal } from '@/components/books/book-copy-barcode-print-modal'
import { IssueLoanModal } from '@/components/borrows/issue-loan-modal'
import { useAuth } from '@/hooks/useAuth'
import type { BookCopy, BookCopyStatus, BookHistoryEntry } from '@/types'

const STATUS_VARIANTS: Record<BookCopyStatus, 'default' | 'secondary' | 'destructive' | 'outline'> = {
  available: 'default',
  borrowed: 'secondary',
  reserved: 'outline',
  record_error: 'outline',
  written_off: 'destructive',
  archived: 'secondary',
}

const BINDING_LABELS: Record<string, string> = {
  t: 'hard',
  b: 'paperback',
  k: 'carton',
  ko: 'leather',
  l: 'luxury',
}

const ORIGIN_LABELS: Record<string, string> = {
  ob: 'mandatory',
  ku: 'purchase',
  ra: 'exchange',
  po: 'gift',
}

function Field({ label, value }: { label: string; value: ReactNode }) {
  const empty = value === null || value === undefined || value === ''
  return (
    <div className="space-y-0.5">
      <dt className="text-xs text-muted-foreground">{label}</dt>
      <dd className="text-sm font-medium break-words">{empty ? '—' : value}</dd>
    </div>
  )
}

export function BookCopyDetailPage() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const params = useParams()
  const copyId = Number(params.id)
  const navigate = useNavigate()
  const queryClient = useQueryClient()

  const [editOpen, setEditOpen] = useState(false)
  const [writeOffOpen, setWriteOffOpen] = useState(false)
  const [confirmOpen, setConfirmOpen] = useState(false)
  const [recErrorOpen, setRecErrorOpen] = useState(false)
  const [deleteOpen, setDeleteOpen] = useState(false)
  const [isDeleting, setIsDeleting] = useState(false)
  const [printOpen, setPrintOpen] = useState(false)
  const [quickAddOpen, setQuickAddOpen] = useState(false)
  const [issueOpen, setIssueOpen] = useState(false)

  const copyQuery = useQuery({
    queryKey: ['book-copy', copyId],
    queryFn: () => api.get<{ data: BookCopy }>(apiPaths.bookCopy(copyId)),
    enabled: Number.isFinite(copyId),
  })

  const historyQuery = useQuery({
    queryKey: ['book-copy-history', copyId],
    queryFn: () => api.get<{ data: BookHistoryEntry[] }>(apiPaths.bookCopyHistory(copyId)),
    enabled: Number.isFinite(copyId),
  })

  const copy = copyQuery.data?.data

  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: ['book-copy', copyId] })
    void queryClient.invalidateQueries({ queryKey: ['book-copy-history', copyId] })
    void queryClient.invalidateQueries({ queryKey: ['book-copies'] })
  }

  const confirmDelete = async () => {
    if (!copy) return
    setIsDeleting(true)
    try {
      await api.delete(apiPaths.bookCopy(copy.id))
      await queryClient.invalidateQueries({ queryKey: ['book-copies'] })
      toast.success(t('books.copies.deleted'))
      navigate('/books/copies')
    } catch (error) {
      if (error instanceof ApiError) toast.error(error.messageText ?? t('errors.unexpected'))
    } finally {
      setIsDeleting(false)
    }
  }

  if (copyQuery.isLoading) return <PageLoader />
  if (!copy) return <p className="text-sm text-muted-foreground">{t('books.copies.notFound')}</p>

  const manual = copy.inv_number_auto === false
  const canUpdate = copy.can?.update ?? false
  const canWriteOff = copy.can?.writeOff ?? false
  const canConfirm = copy.can?.confirm ?? false
  const confirmHint = copy.rec_error ? t('books.copies.confirmRecErrorHint') : undefined
  const writeOffHint = copy.borrowed
    ? t('books.copies.writeOffBorrowedHint')
    : copy.reserved
      ? t('books.copies.writeOffReservedHint')
      : undefined
  const canDelete = copy.can?.delete ?? false
  const bindingLabel = copy.binding && BINDING_LABELS[copy.binding] ? t(`books.binding.${BINDING_LABELS[copy.binding]}`) : copy.binding
  const originLabel = copy.origin && ORIGIN_LABELS[copy.origin] ? t(`books.origin.${ORIGIN_LABELS[copy.origin]}`) : copy.origin
  const yesNo = (value: boolean) => (value ? t('common.yes') : t('common.no'))

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div className="flex items-center gap-2">
          <Button asChild variant="ghost" size="icon-sm">
            <Link to="/books/copies" aria-label={t('common.back')}>
              <ArrowLeft />
            </Link>
          </Button>
          <div>
            <h2 className="font-brand-heading text-2xl font-bold tracking-tight">
              {copy.book_name ?? t('books.copies.detailTitle')}
            </h2>
            <p className="text-sm text-muted-foreground">
              {t('books.copies.invNumber')}: {copy.order_number ?? '—'}
            </p>
          </div>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {can('borrows.create') && (copy.status === 'available' || copy.status === 'reserved') ? (
            <Button variant="brand" onClick={() => setIssueOpen(true)}>
              <BookCheck />
              {t('borrows.issueAction')}
            </Button>
          ) : null}
          {copy.barcode ? (
            <Button variant="outline" onClick={() => setPrintOpen(true)}>
              <Printer />
              {t('books.copies.printBarcode')}
            </Button>
          ) : null}
          {can('book_copies.create') ? (
            <Button variant="outline" onClick={() => setQuickAddOpen(true)}>
              <Plus />
              {t('books.quickAdd.title')}
            </Button>
          ) : null}
          {canUpdate ? (
            <Button variant="outline" onClick={() => setEditOpen(true)}>
              <Pencil />
              {t('common.edit')}
            </Button>
          ) : null}
          {canUpdate ? (
            <Button variant="outline" onClick={() => setRecErrorOpen(true)}>
              <FileDown />
              {t('books.copies.recErrorAction')}
            </Button>
          ) : null}
          {canConfirm && copy.status !== 'written_off' ? (
            <span title={confirmHint} className="inline-flex">
              <Button variant="brand" onClick={() => setConfirmOpen(true)} disabled={copy.rec_error}>
                <CheckCircle2 />
                {t('books.copies.confirmAction')}
              </Button>
            </span>
          ) : null}
          {canWriteOff && copy.status !== 'written_off' ? (
            <span title={writeOffHint} className="inline-flex">
              <Button
                variant="outline"
                onClick={() => setWriteOffOpen(true)}
                disabled={copy.borrowed || copy.reserved}
              >
                <ArchiveX />
                {t('books.copies.writeOffAction')}
              </Button>
            </span>
          ) : null}
          {canWriteOff && copy.status === 'written_off' ? (
            <Button variant="outline" onClick={() => setWriteOffOpen(true)}>
              <Pencil />
              {t('books.copies.changeWriteOff')}
            </Button>
          ) : null}
          {canDelete && !copy.borrowed ? (
            <Button variant="destructive" onClick={() => setDeleteOpen(true)}>
              <Trash2 />
              {t('common.delete')}
            </Button>
          ) : null}
        </div>
      </div>

      <Card>
        <CardHeader>
          <CardTitle className="font-brand-heading text-lg">{t('books.copies.sections.identification')}</CardTitle>
        </CardHeader>
        <CardContent>
          <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Field
              label={t('books.copies.status')}
              value={<Badge variant={STATUS_VARIANTS[copy.status]}>{t(`books.status.${copy.status}`)}</Badge>}
            />
            <Field label={t('books.copies.orderNumber')} value={copy.order_number} />
            <Field label={t('books.copies.barcode')} value={copy.barcode} />
            <Field label={t('books.fields.seqNumber')} value={copy.seq_number} />
            <Field
              label={t('books.columns.name')}
              value={
                <Link to={`/books/titles/${copy.book_id}`} className="hover:text-brand-accent">
                  {copy.book_name ?? '—'}
                </Link>
              }
            />
            <Field label={t('books.fields.library')} value={copy.library_name} />
          </dl>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle className="font-brand-heading text-lg">{t('books.copies.sections.bibliographic')}</CardTitle>
        </CardHeader>
        <CardContent>
          <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Field label={t('books.fields.isbn')} value={copy.isbn} />
            <Field label={t('books.fields.publisher')} value={copy.publisher} />
            <Field label={t('books.fields.publishPlace')} value={copy.publish_place} />
            <Field label={t('books.fields.publishYear')} value={copy.publish_year} />
            <Field label={t('books.fields.issueNumber')} value={copy.issue_number} />
            <Field label={t('books.fields.pages')} value={copy.num_of_pages} />
            <Field label={t('books.fields.dimension')} value={copy.dimension} />
            <Field label={t('books.fields.part')} value={copy.part} />
            <Field label={t('books.fields.udk')} value={copy.udk} />
            <Field label={t('books.fields.binding')} value={bindingLabel} />
            <Field label={t('books.fields.origin')} value={originLabel} />
            <Field label={t('books.fields.bookNumber')} value={copy.book_number} />
          </dl>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle className="font-brand-heading text-lg">{t('books.copies.sections.location')}</CardTitle>
        </CardHeader>
        <CardContent>
          <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Field label={t('books.fields.placeOnShelf')} value={copy.place_on_shelf} />
            <Field label={t('books.fields.price')} value={copy.price} />
            <Field label={t('books.fields.dateAdd')} value={copy.date_add_formatted} />
            <Field label={t('books.fields.notice')} value={copy.notice} />
          </dl>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle className="font-brand-heading text-lg">{t('books.copies.sections.state')}</CardTitle>
        </CardHeader>
        <CardContent>
          <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Field label={t('books.copies.borrowed')} value={yesNo(copy.borrowed)} />
            <Field label={t('books.copies.reserved')} value={yesNo(copy.reserved)} />
            <Field label={t('books.copies.recError')} value={yesNo(copy.rec_error)} />
            <Field label={t('books.copies.recErrorNotice')} value={copy.rec_error_notice} />
            <Field
              label={t('books.copies.lastConfirmation')}
              value={
                copy.last_confirmation
                  ? [
                      copy.last_confirmation.confirmed_on_formatted,
                      copy.last_confirmation.created_by,
                    ].filter(Boolean).join(' · ')
                  : t('books.copies.notConfirmed')
              }
            />
          </dl>
        </CardContent>
      </Card>

      {copy.active_write_off ? (
        <Card>
          <CardHeader>
            <CardTitle className="font-brand-heading text-lg">{t('books.copies.sections.writeOff')}</CardTitle>
          </CardHeader>
          <CardContent>
            <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
              <Field
                label={t('books.copies.reason')}
                value={[
                  copy.active_write_off.out_of_date ? t('books.writeOffReasons.out_of_date') : null,
                  copy.active_write_off.unusable ? t('books.writeOffReasons.unusable') : null,
                ].filter(Boolean).join(', ')}
              />
              <Field label={t('books.copies.occurredAt')} value={copy.active_write_off.occurred_at} />
              <Field label={t('books.fields.notice')} value={copy.active_write_off.notice} />
            </dl>
          </CardContent>
        </Card>
      ) : null}

      <Card>
        <CardHeader>
          <CardTitle className="font-brand-heading flex items-center gap-2 text-lg">
            <History className="size-4 text-brand" />
            {t('bookHistory.title')}
          </CardTitle>
        </CardHeader>
        <CardContent>
          {historyQuery.isLoading ? (
            <PageLoader />
          ) : (historyQuery.data?.data.length ?? 0) === 0 ? (
            <p className="text-sm text-muted-foreground">{t('bookHistory.emptyText')}</p>
          ) : (
            <ul className="divide-y">
              {historyQuery.data?.data.map((entry) => (
                <li key={entry.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm">
                  <div className="min-w-0">
                    <p className="font-medium">
                      {t(`bookHistory.actions.${entry.action}`, { defaultValue: entry.action_label ?? entry.action })}
                    </p>
                    <p className="text-xs text-muted-foreground">
                      {entry.user_name ?? '—'} · {entry.actor_name ?? t('bookHistory.system')}
                    </p>
                  </div>
                  <span className="whitespace-nowrap text-xs text-muted-foreground">
                    {entry.action_date_formatted ?? '—'}
                  </span>
                </li>
              ))}
            </ul>
          )}
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle className="font-brand-heading text-lg">{t('books.copies.sections.timestamps')}</CardTitle>
        </CardHeader>
        <CardContent>
          <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Field label={t('books.copies.createdAt')} value={copy.created_at} />
            <Field label={t('books.copies.updatedAt')} value={copy.updated_at} />
          </dl>
        </CardContent>
      </Card>

      {editOpen ? (
        <BookCopyEditModal
          open
          copy={copy}
          bookId={copy.book_id}
          manual={manual}
          onClose={() => setEditOpen(false)}
          onSuccess={refresh}
        />
      ) : null}

      {writeOffOpen ? (
        <BookCopyWriteOffDialog
          open
          copy={copy}
          bookId={copy.book_id}
          onClose={() => setWriteOffOpen(false)}
          onSuccess={refresh}
        />
      ) : null}

      {confirmOpen ? (
        <BookCopyConfirmationDialog
          open
          copy={copy}
          bookId={copy.book_id}
          onClose={() => setConfirmOpen(false)}
          onSuccess={refresh}
        />
      ) : null}

      {recErrorOpen ? (
        <BookCopyRecErrorDialog
          open
          copy={copy}
          bookId={copy.book_id}
          onClose={() => setRecErrorOpen(false)}
          onSuccess={refresh}
        />
      ) : null}

      <AlertDialog open={deleteOpen} onOpenChange={(value) => !value && setDeleteOpen(false)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{t('books.copies.deleteConfirmTitle')}</AlertDialogTitle>
            <AlertDialogDescription>
              {t('books.copies.deleteConfirmText', { number: copy.order_number ?? '' })}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={isDeleting}>{t('common.cancel')}</AlertDialogCancel>
            <AlertDialogAction variant="destructive" disabled={isDeleting} onClick={() => void confirmDelete()}>
              {t('common.delete')}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      {printOpen ? (
        <BookCopyBarcodePrintModal open copyIds={[copy.id]} onClose={() => setPrintOpen(false)} />
      ) : null}

      {issueOpen ? (
        <IssueLoanModal
          open
          copy={copy}
          onClose={() => setIssueOpen(false)}
          onSuccess={() => {
            void queryClient.invalidateQueries({ queryKey: ['book-copy', copyId] })
            void queryClient.invalidateQueries({ queryKey: ['book-copies'] })
            void queryClient.invalidateQueries({ queryKey: ['book-copy-history', copyId] })
          }}
        />
      ) : null}

      {quickAddOpen ? (
        <BookCopyQuickAddModal
          open
          initialIsbn={copy.isbn ?? undefined}
          onClose={() => setQuickAddOpen(false)}
          onSuccess={() => {
            refresh()
            void queryClient.invalidateQueries({ queryKey: ['book', copy.book_id] })
          }}
        />
      ) : null}
    </div>
  )
}
