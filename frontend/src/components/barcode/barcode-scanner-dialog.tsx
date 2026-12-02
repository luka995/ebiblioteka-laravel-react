import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { AlertTriangle, Loader2 } from 'lucide-react'
import type { IScannerControls } from '@zxing/browser'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'

type ScannerError = 'insecure' | 'unsupported' | 'permission' | 'busy' | 'timeout' | 'failed'

const START_TIMEOUT_MS = 20_000
const VIDEO_TIMEOUT_MS = 8_000

interface BarcodeScannerDialogProps {
  open: boolean
  onClose: () => void
  onDetected: (barcode: string) => void
}

function scannerError(cause: unknown): ScannerError {
  const name =
    typeof cause === 'object' && cause !== null && 'name' in cause
      ? String((cause as { name: unknown }).name)
      : ''

  switch (name) {
    case 'NotAllowedError':
    case 'SecurityError':
      return window.isSecureContext ? 'permission' : 'insecure'
    case 'NotFoundError':
    case 'OverconstrainedError':
    case 'DevicesNotFoundError':
      return 'unsupported'
    case 'NotReadableError':
    case 'TrackStartError':
      return 'busy'
    case 'TimeoutError':
      return 'timeout'
    default:
      return 'failed'
  }
}

/**
 * Čeka da video dobije frame i pokrene reprodukciju, sa sopstvenim timeoutom.
 * ZXing-ov `play()` može da ostane zauvek pending u Chrome-u ako se pozove
 * pre nego što je video spreman, pa zato sami kontrolišemo taj korak.
 */
function startVideo(video: HTMLVideoElement): Promise<void> {
  video.muted = true

  return new Promise((resolve, reject) => {
    let settled = false

    const finish = (callback: () => void) => {
      if (settled) return

      settled = true
      window.clearTimeout(timeout)
      video.removeEventListener('canplay', onCanPlay)
      callback()
    }

    const timeout = window.setTimeout(() => {
      finish(() => reject(new DOMException('Video start timed out.', 'TimeoutError')))
    }, VIDEO_TIMEOUT_MS)

    const onCanPlay = () => {
      void video.play().then(
        () => finish(resolve),
        (cause) => finish(() => reject(cause)),
      )
    }

    if (video.readyState >= 2) {
      onCanPlay()
      return
    }

    video.addEventListener('canplay', onCanPlay)
  })
}

export function BarcodeScannerDialog({ open, onClose, onDetected }: BarcodeScannerDialogProps) {
  const { t } = useTranslation()
  const [videoEl, setVideoEl] = useState<HTMLVideoElement | null>(null)
  const handledRef = useRef(false)
  const onDetectedRef = useRef(onDetected)
  const [error, setError] = useState<ScannerError | null>(null)
  const [isStarting, setIsStarting] = useState(false)

  useEffect(() => {
    onDetectedRef.current = onDetected
  }, [onDetected])

  useEffect(() => {
    if (!open || !videoEl) return

    const video = videoEl
    let controls: IScannerControls | null = null
    let stream: MediaStream | null = null
    let cancelled = false
    let startTimeout: number | undefined

    handledRef.current = false
    setError(null)
    setIsStarting(true)

    const stopCamera = () => {
      controls?.stop()
      controls = null
      stream?.getTracks().forEach((track) => track.stop())
      stream = null

      if (video && video.srcObject) {
        video.srcObject = null
      }
    }

    if (!window.isSecureContext) {
      setError('insecure')
      setIsStarting(false)
      return
    }

    if (!navigator.mediaDevices?.getUserMedia) {
      setError('unsupported')
      setIsStarting(false)
      return
    }

    startTimeout = window.setTimeout(() => {
      if (cancelled) return

      cancelled = true
      stopCamera()
      setError('timeout')
      setIsStarting(false)
    }, START_TIMEOUT_MS)

    void (async () => {
      try {
        const { BrowserMultiFormatReader, BarcodeFormat } = await import('@zxing/browser')

        if (cancelled) return

        const reader = new BrowserMultiFormatReader()
        reader.possibleFormats = [BarcodeFormat.EAN_13, BarcodeFormat.UPC_A]

        stream = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: { ideal: 'environment' } },
          audio: false,
        })

        if (cancelled) {
          stopCamera()
          return
        }

        video.srcObject = stream
        await startVideo(video)

        if (cancelled) {
          stopCamera()
          return
        }

        controls = reader.scan(video, (result) => {
          if (!result || handledRef.current) return

          handledRef.current = true
          window.clearTimeout(startTimeout)
          stopCamera()
          navigator.vibrate?.(50)
          onDetectedRef.current(result.getText())
        })

        if (cancelled) {
          controls.stop()
          return
        }

        window.clearTimeout(startTimeout)
        setIsStarting(false)
      } catch (cause) {
        if (cancelled) return

        window.clearTimeout(startTimeout)
        stopCamera()
        console.warn('[barcode-scanner] camera start failed', cause)
        setError(scannerError(cause))
        setIsStarting(false)
      }
    })()

    return () => {
      cancelled = true
      window.clearTimeout(startTimeout)
      stopCamera()
    }
  }, [open, videoEl])

  return (
    <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle className="font-brand-heading text-xl">{t('scanner.title')}</DialogTitle>
          <DialogDescription>{t('scanner.hint')}</DialogDescription>
        </DialogHeader>

        <div className="relative overflow-hidden rounded-md bg-black">
          <video
            ref={setVideoEl}
            className="aspect-[4/3] w-full object-cover"
            muted
            playsInline
            aria-label={t('scanner.title')}
          />

          {!error ? (
            <div className="pointer-events-none absolute inset-0 flex items-center justify-center">
              <div className="h-1/2 w-4/5 rounded-lg border-2 border-white/80 shadow-[0_0_0_9999px_rgba(0,0,0,0.35)]" />
            </div>
          ) : null}

          {isStarting && !error ? (
            <div className="absolute inset-0 flex items-center justify-center gap-2 bg-black/60 text-sm text-white">
              <Loader2 className="size-4 animate-spin" />
              {t('scanner.starting')}
            </div>
          ) : null}
        </div>

        {error ? (
          <div className="flex items-start gap-2 rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive">
            <AlertTriangle className="mt-0.5 size-4 shrink-0" />
            <span>{t(`scanner.errors.${error}`)}</span>
          </div>
        ) : null}

        <div className="flex justify-end">
          <Button type="button" variant="outline" onClick={onClose}>
            {t('common.close')}
          </Button>
        </div>
      </DialogContent>
    </Dialog>
  )
}
