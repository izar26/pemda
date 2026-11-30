import {
  useCallback,
  useEffect,
  useRef,
  useState,
  type ChangeEvent,
  type PointerEvent,
} from 'react'
import { Eraser, PenTool, Upload } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'

interface SignaturePadProps {
  value: string | null
  onChange: (dataUrl: string | null) => void
  disabled?: boolean
  className?: string
  height?: number
}

const LOGICAL_WIDTH = 520

export function SignaturePad({
  value,
  onChange,
  disabled = false,
  className,
  height = 170,
}: SignaturePadProps) {
  const canvasRef = useRef<HTMLCanvasElement | null>(null)
  const fileInputRef = useRef<HTMLInputElement | null>(null)
  const isDrawingRef = useRef(false)
  const lastPointRef = useRef<{ x: number; y: number } | null>(null)
  const [hasStroke, setHasStroke] = useState(Boolean(value))

  const initCanvasResolution = useCallback(() => {
    const canvas = canvasRef.current
    if (!canvas) return null
    const dpr = Math.min(window.devicePixelRatio || 1, 2)
    if (
      canvas.width !== LOGICAL_WIDTH * dpr ||
      canvas.height !== height * dpr
    ) {
      canvas.width = LOGICAL_WIDTH * dpr
      canvas.height = height * dpr
    }
    const ctx = canvas.getContext('2d')
    if (!ctx) return null
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0)
    ctx.lineCap = 'round'
    ctx.lineJoin = 'round'
    ctx.lineWidth = 2.4
    ctx.strokeStyle = '#0f172a'
    ctx.fillStyle = '#0f172a'
    return ctx
  }, [height])

  useEffect(() => {
    initCanvasResolution()
  }, [initCanvasResolution])

  const getCoordinates = (e: PointerEvent<HTMLCanvasElement>) => {
    const canvas = canvasRef.current
    if (!canvas) return { x: 0, y: 0 }
    const rect = canvas.getBoundingClientRect()
    const scaleX = LOGICAL_WIDTH / Math.max(rect.width, 1)
    const scaleY = height / Math.max(rect.height, 1)
    return {
      x: (e.clientX - rect.left) * scaleX,
      y: (e.clientY - rect.top) * scaleY,
    }
  }

  const exportCanvas = () => {
    const canvas = canvasRef.current
    if (!canvas) return
    onChange(canvas.toDataURL('image/png'))
  }

  const handlePointerDown = (e: PointerEvent<HTMLCanvasElement>) => {
    if (disabled) return
    const ctx = initCanvasResolution()
    const canvas = canvasRef.current
    if (!ctx || !canvas) return

    canvas.setPointerCapture?.(e.pointerId)
    const point = getCoordinates(e)
    isDrawingRef.current = true
    lastPointRef.current = point

    ctx.beginPath()
    ctx.arc(point.x, point.y, 1.2, 0, Math.PI * 2)
    ctx.fill()

    if (!hasStroke) {
      setHasStroke(true)
    }
  }

  const handlePointerMove = (e: PointerEvent<HTMLCanvasElement>) => {
    if (disabled || !isDrawingRef.current) return
    const ctx = canvasRef.current?.getContext('2d')
    if (!ctx || !lastPointRef.current) return

    const point = getCoordinates(e)
    ctx.beginPath()
    ctx.moveTo(lastPointRef.current.x, lastPointRef.current.y)
    ctx.lineTo(point.x, point.y)
    ctx.stroke()
    lastPointRef.current = point
  }

  const finishStroke = () => {
    if (!isDrawingRef.current) return
    isDrawingRef.current = false
    lastPointRef.current = null
    setHasStroke(true)
    exportCanvas()
  }

  const handleClear = () => {
    if (disabled) return
    const canvas = canvasRef.current
    if (canvas) {
      const ctx = canvas.getContext('2d')
      ctx?.clearRect(0, 0, canvas.width, canvas.height)
    }
    isDrawingRef.current = false
    lastPointRef.current = null
    setHasStroke(false)
    onChange(null)
    if (fileInputRef.current) {
      fileInputRef.current.value = ''
    }
  }

  const handleFileChange = (e: ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0]
    if (!file) return

    if (!['image/png', 'image/jpeg', 'image/jpg'].includes(file.type)) {
      toast.error('Format gambar harus PNG atau JPG/JPEG.')
      e.target.value = ''
      return
    }
    if (file.size > 2 * 1024 * 1024) {
      toast.error('Ukuran file gambar maksimal 2 MB.')
      e.target.value = ''
      return
    }

    const reader = new FileReader()
    reader.onload = () => {
      const img = new Image()
      img.onload = () => {
        const ctx = initCanvasResolution()
        const canvas = canvasRef.current
        if (!ctx || !canvas) return

        ctx.clearRect(0, 0, canvas.width, canvas.height)
        const scale = Math.min(
          (LOGICAL_WIDTH - 24) / Math.max(img.width, 1),
          (height - 20) / Math.max(img.height, 1),
          1
        )
        const drawWidth = img.width * scale
        const drawHeight = img.height * scale
        const offsetX = (LOGICAL_WIDTH - drawWidth) / 2
        const offsetY = (height - drawHeight) / 2
        ctx.drawImage(img, offsetX, offsetY, drawWidth, drawHeight)

        const dataUrl = canvas.toDataURL('image/png')
        setHasStroke(true)
        onChange(dataUrl)
      }
      img.onerror = () => {
        toast.error('Gagal membaca berkas gambar tanda tangan.')
      }
      if (typeof reader.result === 'string') {
        img.src = reader.result
      }
    }
    reader.readAsDataURL(file)
  }

  return (
    <div className={cn('space-y-2', className)}>
      <div className='relative overflow-hidden rounded-lg border-2 border-dashed border-border bg-white shadow-2xs'>
        <canvas
          ref={canvasRef}
          aria-label='Area tanda tangan manual'
          data-empty={!hasStroke}
          onPointerDown={handlePointerDown}
          onPointerMove={handlePointerMove}
          onPointerUp={finishStroke}
          onPointerCancel={finishStroke}
          style={{ height: `${height}px` }}
          className={cn(
            'block w-full touch-none select-none',
            disabled ? 'cursor-not-allowed opacity-60' : 'cursor-crosshair'
          )}
        />

        {!hasStroke && (
          <div className='pointer-events-none absolute inset-0 flex flex-col items-center justify-center gap-1 text-slate-400'>
            <PenTool className='h-5 w-5 opacity-60' />
            <span className='text-xs font-medium'>
              Goreskan tanda tangan di sini atau unggah gambar PNG/JPG
            </span>
          </div>
        )}
      </div>

      <div className='flex flex-wrap items-center justify-between gap-2'>
        <span className='text-[11px] text-muted-foreground'>
          {hasStroke ? 'Tanda tangan siap disertakan.' : 'Wajib diisi sebelum mengirim ke Evaluator.'}
        </span>
        <div className='flex items-center gap-2'>
          <input
            ref={fileInputRef}
            type='file'
            accept='image/png,image/jpeg'
            aria-label='Unggah file gambar tanda tangan'
            className='hidden'
            onChange={handleFileChange}
            disabled={disabled}
          />
          <Button
            type='button'
            variant='outline'
            size='sm'
            disabled={disabled}
            onClick={() => fileInputRef.current?.click()}
            className='h-7 gap-1.5 text-xs'
          >
            <Upload className='h-3.5 w-3.5' />
            Unggah Gambar TTD
          </Button>
          <Button
            type='button'
            variant='ghost'
            size='sm'
            disabled={disabled || !hasStroke}
            onClick={handleClear}
            className='h-7 gap-1.5 text-xs text-muted-foreground hover:text-destructive'
          >
            <Eraser className='h-3.5 w-3.5' />
            Bersihkan
          </Button>
        </div>
      </div>
    </div>
  )
}
