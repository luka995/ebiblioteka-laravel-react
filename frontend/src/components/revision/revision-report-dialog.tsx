import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { FileDown } from 'lucide-react'
import { toast } from 'sonner'
import { api, apiPaths, ApiError } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { DateInput } from '@/components/ui/date-input'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'

interface RevisionReportDialogProps {
  open: boolean
  onClose: () => void
  onSuccess?: () => void
}

function defaultFrom(): string {
  const date = new Date()
  date.setFullYear(date.getFullYear() - 1)
  return date.toISOString().slice(0, 10)
}

function today(): string {
  return new Date().toISOString().slice(0, 10)
}

export function RevisionReportDialog({ open, onClose, onSuccess }: RevisionReportDialogProps) {
  const { t } = useTranslation()
  const [from, setFrom] = useState(defaultFrom)
  const [to, setTo] = useState(today)
  const [isGenerating, setIsGenerating] = useState(false)

  useEffect(() => {
    if (open) {
      setFrom(defaultFrom())
      setTo(today())
    }
  }, [open])

  const generate = async () => {
    if (!from || !to) return
    setIsGenerating(true)

    try {
      await api.post(apiPaths.revisionReports, { from, to })
      toast.success(t('revision.reportStarted'))
      onSuccess?.()
      onClose()
    } catch (error) {
      if (error instanceof ApiError) toast.error(error.messageText ?? t('errors.unexpected'))
    } finally {
      setIsGenerating(false)
    }
  }

  return (
    <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle className="font-brand-heading text-xl">{t('revision.reportTitle')}</DialogTitle>
          <DialogDescription>{t('revision.reportSubtitle')}</DialogDescription>
        </DialogHeader>

        <div className="grid gap-4 sm:grid-cols-2">
          <div className="space-y-1.5">
            <Label htmlFor="revision-report-from">{t('revision.reportFrom')}</Label>
            <DateInput id="revision-report-from" value={from} onChange={setFrom} />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="revision-report-to">{t('revision.reportTo')}</Label>
            <DateInput id="revision-report-to" value={to} onChange={setTo} />
          </div>
        </div>

        <DialogFooter>
          <Button type="button" variant="outline" onClick={onClose}>
            {t('common.cancel')}
          </Button>
          <Button type="button" variant="brand" onClick={() => void generate()} disabled={isGenerating || !from || !to}>
            <FileDown />
            {t('revision.reportGenerate')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
