import { useEffect, useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { api, apiPaths, ApiError } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import type { UserImportRow } from '@/types'

interface UserImportRowEditModalProps {
  open: boolean
  importId: number
  row: UserImportRow | null
  onClose: () => void
  onSaved: (row: UserImportRow) => void
}

interface FormState {
  first_name: string
  last_name: string
  username: string
  email: string
  jmbg: string
  address: string
  city: string
  post_code: string
  class: string
  tags: string
}

function stringValue(value: unknown): string {
  if (value === null || value === undefined) return ''
  if (Array.isArray(value)) return value.map(String).join(', ')
  return String(value)
}

function getErrorMessage(error: unknown, fallback: string): string {
  if (!(error instanceof ApiError)) return fallback
  const validationMessage = Object.values(error.validationErrors ?? {}).flat()[0]
  return error.messageText ?? validationMessage ?? fallback
}

export function UserImportRowEditModal({
  open,
  importId,
  row,
  onClose,
  onSaved,
}: UserImportRowEditModalProps) {
  const { t } = useTranslation()
  const [form, setForm] = useState<FormState>({
    first_name: '',
    last_name: '',
    username: '',
    email: '',
    jmbg: '',
    address: '',
    city: '',
    post_code: '',
    class: '',
    tags: '',
  })
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    if (!row) return
    const source = row.effective_input

    setForm({
      first_name: stringValue(source.first_name),
      last_name: stringValue(source.last_name),
      username: stringValue(source.username),
      email: stringValue(source.email),
      jmbg: stringValue(source.jmbg),
      address: stringValue(source.address),
      city: stringValue(source.city),
      post_code: stringValue(source.post_code),
      class: stringValue(source.class),
      tags: stringValue(source.tags),
    })
  }, [row])

  if (!row) return null

  const update = (field: keyof FormState, value: string) => {
    setForm((current) => ({ ...current, [field]: value }))
  }

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setSaving(true)

    try {
      const response = await api.patch<{ data: UserImportRow }>(
        apiPaths.userImportRow(importId, row.id),
        {
          input_version: row.input_version,
          changes: {
            ...form,
            tags: form.tags
              .split(',')
              .map((tag) => tag.trim())
              .filter(Boolean),
          },
        },
      )
      toast.success(t('userImports.rows.saved'))
      onSaved(response.data)
      onClose()
    } catch (error) {
      toast.error(getErrorMessage(error, t('errors.unexpected')))
    } finally {
      setSaving(false)
    }
  }

  const fields: Array<{ key: keyof FormState; label: string; required?: boolean; type?: string }> = [
    { key: 'first_name', label: t('userImports.fields.first_name'), required: true },
    { key: 'last_name', label: t('userImports.fields.last_name'), required: true },
    { key: 'username', label: t('userImports.fields.username'), required: true },
    { key: 'email', label: t('userImports.fields.email'), type: 'email' },
    { key: 'jmbg', label: t('userImports.fields.jmbg') },
    { key: 'address', label: t('userImports.fields.address') },
    { key: 'city', label: t('userImports.fields.city') },
    { key: 'post_code', label: t('userImports.fields.post_code') },
    { key: 'class', label: t('userImports.fields.class') },
    { key: 'tags', label: t('userImports.fields.tags') },
  ]

  return (
    <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
      <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
        <form onSubmit={submit} className="space-y-4">
          <DialogHeader>
            <DialogTitle>{t('userImports.rows.editTitle', { row: row.row_number })}</DialogTitle>
            <DialogDescription>{t('userImports.rows.editDescription')}</DialogDescription>
          </DialogHeader>

          <div className="grid gap-4 sm:grid-cols-2">
            {fields.map((field) => (
              <label key={field.key} className="grid gap-1 text-sm">
                <span>
                  {field.label}
                  {field.required ? <span className="ml-0.5 text-destructive">*</span> : null}
                </span>
                <Input
                  type={field.type ?? 'text'}
                  value={form[field.key]}
                  onChange={(event) => update(field.key, event.target.value)}
                  required={field.required}
                />
              </label>
            ))}
          </div>

          <p className="text-xs text-muted-foreground">{t('userImports.rows.tagsHint')}</p>

          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose} disabled={saving}>
              {t('common.cancel')}
            </Button>
            <Button type="submit" variant="brand" disabled={saving}>
              {saving ? t('common.saving') : t('common.save')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
