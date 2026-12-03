import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { RotateCcw, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { api, apiPaths, ApiError } from '@/lib/api'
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
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { DateInput } from '@/components/ui/date-input'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/loader'
import { Textarea } from '@/components/ui/textarea'
import type { BookCopy, BookCopyConfirmation } from '@/types'

interface DialogProps {
  open: boolean
  copy: BookCopy | null
  bookId?: number
  onClose: () => void
  onSuccess: () => void
}

function invalidate(queryClient: ReturnType<typeof useQueryClient>, copyId?: number, bookId?: number) {
  void queryClient.invalidateQueries({ queryKey: ['book-copies'] })
  if (copyId) void queryClient.invalidateQueries({ queryKey: ['book-copy', copyId] })
  if (copyId) void queryClient.invalidateQueries({ queryKey: ['book-copy-history', copyId] })
  if (copyId) void queryClient.invalidateQueries({ queryKey: ['book-copy-confirmations', copyId] })
  if (bookId) void queryClient.invalidateQueries({ queryKey: ['book', bookId] })
}

export function BookCopyWriteOffDialog({ open, copy, bookId, onClose, onSuccess }: DialogProps) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const [outOfDate, setOutOfDate] = useState(true)
  const [unusable, setUnusable] = useState(false)
  const [occurredAt, setOccurredAt] = useState('')
  const [notice, setNotice] = useState('')
  const [isSaving, setIsSaving] = useState(false)
  const [cancelOpen, setCancelOpen] = useState(false)
  const editing = Boolean(copy?.active_write_off)

  useEffect(() => {
    if (open) {
      setOutOfDate(copy?.active_write_off?.out_of_date ?? true)
      setUnusable(copy?.active_write_off?.unusable ?? false)
      setOccurredAt(copy?.active_write_off?.occurred_at_iso ?? new Date().toISOString().slice(0, 10))
      setNotice(copy?.active_write_off?.notice ?? '')
      setCancelOpen(false)
    }
  }, [open, copy])

  const submit = async () => {
    if (!copy) return
    setIsSaving(true)
    try {
      const path = apiPaths.bookCopyWriteOff(copy.id)
      const payload = {
        out_of_date: outOfDate,
        unusable,
        occurred_at: occurredAt || null,
        notice: notice.trim() || null,
      }

      if (editing) {
        await api.patch(path, payload)
      } else {
        await api.post(path, payload)
      }

      invalidate(queryClient, copy.id, bookId)
      toast.success(t(editing ? 'books.copies.writeOffUpdated' : 'books.copies.writtenOff'))
      onSuccess()
      onClose()
    } catch (error) {
      if (error instanceof ApiError) toast.error(error.messageText ?? t('errors.unexpected'))
    } finally {
      setIsSaving(false)
    }
  }

  const cancelWriteOff = async () => {
    if (!copy) return
    setIsSaving(true)
    try {
      await api.post(apiPaths.bookCopyWriteOffCancel(copy.id))
      invalidate(queryClient, copy.id, bookId)
      toast.success(t('books.copies.writeOffCancelled'))
      setCancelOpen(false)
      onSuccess()
      onClose()
    } catch (error) {
      if (error instanceof ApiError) toast.error(error.messageText ?? t('errors.unexpected'))
    } finally {
      setIsSaving(false)
    }
  }

  return (
    <>
      <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle className="font-brand-heading text-xl">
              {t(editing ? 'books.copies.editWriteOffTitle' : 'books.copies.writeOffTitle')}
            </DialogTitle>
            <DialogDescription>{copy?.book_name ?? ''}</DialogDescription>
          </DialogHeader>

          <div className="space-y-4">
            <div className="space-y-1.5">
              <Label>{t('books.copies.reason')}</Label>
              <label className="flex items-center gap-2 text-sm font-medium">
                <Checkbox checked={outOfDate} onCheckedChange={(value) => setOutOfDate(value === true)} />
                {t('books.writeOffReasons.out_of_date')}
              </label>
              <label className="flex items-center gap-2 text-sm font-medium">
                <Checkbox checked={unusable} onCheckedChange={(value) => setUnusable(value === true)} />
                {t('books.writeOffReasons.unusable')}
              </label>
              {!outOfDate && !unusable ? (
                <p className="text-xs text-destructive">{t('books.copies.selectWriteOffReason')}</p>
              ) : null}
            </div>
            <div className="space-y-1.5">
              <Label>{t('books.copies.occurredAt')}</Label>
              <DateInput value={occurredAt} onChange={(value) => setOccurredAt(value)} />
            </div>
            <div className="space-y-1.5">
              <Label>{t('books.fields.notice')}</Label>
              <Textarea rows={2} value={notice} onChange={(event) => setNotice(event.target.value)} />
            </div>
          </div>

          <div className="flex flex-wrap items-center justify-end gap-2 pt-2">
            {editing ? (
              <Button
                type="button"
                variant="ghost"
                className="mr-auto text-destructive"
                onClick={() => setCancelOpen(true)}
                disabled={isSaving}
              >
                <RotateCcw />
                {t('books.copies.cancelWriteOff')}
              </Button>
            ) : null}
            <Button type="button" variant="outline" onClick={onClose}>
              {t('common.cancel')}
            </Button>
            <Button
              type="button"
              variant="destructive"
              onClick={() => void submit()}
              disabled={isSaving || (!outOfDate && !unusable)}
            >
              {t(editing ? 'common.save' : 'books.copies.writeOffConfirm')}
            </Button>
          </div>
        </DialogContent>
      </Dialog>

      <AlertDialog open={cancelOpen} onOpenChange={setCancelOpen}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{t('books.copies.cancelWriteOffConfirmTitle')}</AlertDialogTitle>
            <AlertDialogDescription>{t('books.copies.cancelWriteOffConfirmDescription')}</AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={isSaving}>{t('common.cancel')}</AlertDialogCancel>
            <AlertDialogAction variant="destructive" onClick={() => void cancelWriteOff()} disabled={isSaving}>
              {t('books.copies.cancelWriteOff')}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  )
}

export function BookCopyConfirmationDialog({ open, copy, bookId, onClose, onSuccess }: DialogProps) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const [confirmedOn, setConfirmedOn] = useState('')
  const [isSaving, setIsSaving] = useState(false)
  const [confirmationToDelete, setConfirmationToDelete] = useState<BookCopyConfirmation | null>(null)
  const [isDeleting, setIsDeleting] = useState(false)
  const copyId = copy?.id

  const confirmationsQuery = useQuery({
    queryKey: ['book-copy-confirmations', copyId],
    queryFn: () => api.get<{ data: BookCopyConfirmation[] }>(apiPaths.bookCopyConfirmations(copyId as number)),
    enabled: open && copyId !== undefined,
  })

  useEffect(() => {
    if (open) setConfirmedOn(new Date().toISOString().slice(0, 10))
  }, [open, copy])

  const submit = async () => {
    if (!copy) return
    setIsSaving(true)
    try {
      await api.post(apiPaths.bookCopyConfirmations(copy.id), {
        confirmed_on: confirmedOn || undefined,
      })
      invalidate(queryClient, copy.id, bookId)
      toast.success(t('books.copies.confirmed'))
      onSuccess()
      onClose()
    } catch (error) {
      if (error instanceof ApiError) toast.error(error.messageText ?? t('errors.unexpected'))
    } finally {
      setIsSaving(false)
    }
  }

  const previousConfirmations = confirmationsQuery.data?.data ?? []

  const removeConfirmation = async () => {
    if (!copy || !confirmationToDelete) return
    setIsDeleting(true)
    try {
      await api.delete(apiPaths.bookCopyConfirmation(copy.id, confirmationToDelete.id))
      invalidate(queryClient, copy.id, bookId)
      toast.success(t('books.copies.confirmationRemoved'))
      setConfirmationToDelete(null)
      onSuccess()
    } catch (error) {
      if (error instanceof ApiError) toast.error(error.messageText ?? t('errors.unexpected'))
    } finally {
      setIsDeleting(false)
    }
  }

  const canDeleteConfirmation = copy?.can?.deleteConfirmation === true

  return (
    <>
      <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle className="font-brand-heading text-xl">{t('books.copies.confirmTitle')}</DialogTitle>
            <DialogDescription>{copy?.book_name ?? ''}</DialogDescription>
          </DialogHeader>

          <div className="space-y-1.5">
            <Label>{t('books.copies.confirmDate')}</Label>
            <DateInput value={confirmedOn} onChange={setConfirmedOn} />
          </div>

          <div className="space-y-2 border-t pt-3">
            <div className="flex items-center justify-between gap-2">
              <p className="text-sm font-medium">{t('books.copies.previousConfirmations')}</p>
              {confirmationsQuery.isSuccess ? (
                <span className="text-xs text-muted-foreground">{previousConfirmations.length}</span>
              ) : null}
            </div>
            {confirmationsQuery.isPending ? (
              <Spinner className="size-4 text-muted-foreground" />
            ) : confirmationsQuery.isError ? (
              <p className="text-xs text-destructive">{t('errors.unexpected')}</p>
            ) : previousConfirmations.length === 0 ? (
              <p className="text-xs text-muted-foreground">{t('books.copies.previousConfirmationsEmpty')}</p>
            ) : (
              <ul className="max-h-44 space-y-1.5 overflow-y-auto pr-1">
                {previousConfirmations.map((confirmation) => (
                  <li
                    key={confirmation.id}
                    className="flex items-center justify-between gap-3 rounded-md border px-3 py-2 text-sm"
                  >
                    <div className="min-w-0">
                      <p className="font-medium">{confirmation.confirmed_on_formatted}</p>
                      <p className="truncate text-xs text-muted-foreground">{confirmation.created_by ?? '—'}</p>
                    </div>
                    {canDeleteConfirmation ? (
                      <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        className="text-destructive"
                        onClick={() => setConfirmationToDelete(confirmation)}
                        aria-label={t('books.copies.removeConfirmation')}
                        title={t('books.copies.removeConfirmation')}
                      >
                        <Trash2 />
                      </Button>
                    ) : null}
                  </li>
                ))}
              </ul>
            )}
          </div>

          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="outline" onClick={onClose}>
              {t('common.cancel')}
            </Button>
            <Button type="button" variant="brand" onClick={() => void submit()} disabled={isSaving}>
              {t('books.copies.confirmAction')}
            </Button>
          </div>
        </DialogContent>
      </Dialog>

      <AlertDialog
        open={confirmationToDelete !== null}
        onOpenChange={(value) => !value && setConfirmationToDelete(null)}
      >
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{t('books.copies.removeConfirmationTitle')}</AlertDialogTitle>
            <AlertDialogDescription>
              {t('books.copies.removeConfirmationDescription', {
                date: confirmationToDelete?.confirmed_on_formatted ?? '',
              })}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={isDeleting}>{t('common.cancel')}</AlertDialogCancel>
            <AlertDialogAction
              variant="destructive"
              disabled={isDeleting}
              onClick={() => void removeConfirmation()}
            >
              {t('books.copies.removeConfirmation')}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  )
}

export function BookCopyRecErrorDialog({ open, copy, bookId, onClose, onSuccess }: DialogProps) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const [recError, setRecError] = useState(false)
  const [notice, setNotice] = useState('')
  const [isSaving, setIsSaving] = useState(false)

  useEffect(() => {
    if (open) {
      setRecError(copy?.rec_error ?? false)
      setNotice(copy?.rec_error_notice ?? '')
    }
  }, [open, copy])

  const submit = async () => {
    if (!copy) return
    setIsSaving(true)
    try {
      await api.put(apiPaths.bookCopyRecError(copy.id), {
        rec_error: recError,
        rec_error_notice: recError ? notice.trim() || null : null,
      })
      invalidate(queryClient, copy.id, bookId)
      toast.success(t('books.copies.recErrorSaved'))
      onSuccess()
      onClose()
    } catch (error) {
      if (error instanceof ApiError) toast.error(error.messageText ?? t('errors.unexpected'))
    } finally {
      setIsSaving(false)
    }
  }

  return (
    <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle className="font-brand-heading text-xl">{t('books.copies.recErrorTitle')}</DialogTitle>
          <DialogDescription>{copy?.book_name ?? ''}</DialogDescription>
        </DialogHeader>

        <div className="space-y-4">
          <label className="flex items-center gap-2 text-sm font-medium">
            <Checkbox checked={recError} onCheckedChange={(value) => setRecError(value === true)} />
            {t('books.copies.recErrorFlag')}
          </label>
          {recError ? (
            <div className="space-y-1.5">
              <Label>{t('books.copies.recErrorNotice')}</Label>
              <Textarea rows={2} value={notice} onChange={(event) => setNotice(event.target.value)} />
            </div>
          ) : null}
        </div>

        <div className="flex justify-end gap-2 pt-2">
          <Button type="button" variant="outline" onClick={onClose}>
            {t('common.cancel')}
          </Button>
          <Button type="button" variant="brand" onClick={() => void submit()} disabled={isSaving}>
            {t('common.save')}
          </Button>
        </div>
      </DialogContent>
    </Dialog>
  )
}
