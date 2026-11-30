import { useState } from 'react'
import type { AxiosError } from 'axios'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import {
  pengajuanRisikoService,
  type ForwardToAuditorPayload,
  type PengajuanPenilaianRisiko,
} from '@/services/pengajuan-risiko-service'
import type { ViewerTier } from './review-step-status'

export type RejectMode = 'reject' | 'delegate_operator' | 'forward_kepala'

interface UseReviewWizardActionsOptions {
  submissionId: string
  submission?: PengajuanPenilaianRisiko
  viewerTier: ViewerTier
  onSuccess?: () => void
}

export function useReviewWizardActions({
  submissionId,
  submission,
  viewerTier,
  onSuccess,
}: UseReviewWizardActionsOptions) {
  const queryClient = useQueryClient()
  const isKepalaViewer = viewerTier === 'kepala_opd'
  const isAuditorViewer = viewerTier === 'auditor'
  const isPengawasViewer = viewerTier === 'pengawas'

  const [isRejectDialogOpen, setIsRejectDialogOpen] = useState(false)
  const [rejectionNote, setRejectionNote] = useState('')
  const [targetFormCode, setTargetFormCode] = useState<string>('')
  const [rejectMode, setRejectMode] = useState<RejectMode>('reject')

  const [isResubmitModalOpen, setIsResubmitModalOpen] = useState(false)
  const [resubmitFormCode, setResubmitFormCode] = useState<string>('')
  const [resubmitNotes, setResubmitNotes] = useState('')

  const [isForwardConfirmOpen, setIsForwardConfirmOpen] = useState(false)
  const [isHistoryModalOpen, setIsHistoryModalOpen] = useState(false)

  function invalidateAllReviewQueries() {
    queryClient.invalidateQueries({
      queryKey: ['pengawasan', 'review-detail', submissionId],
    })
    queryClient.invalidateQueries({ queryKey: ['pengawasan'] })
    queryClient.invalidateQueries({
      queryKey: ['risiko-pengajuan-readiness'],
    })
    queryClient.invalidateQueries({ queryKey: ['risiko-pending-counts'] })
  }

  const reviewMutation = useMutation({
    mutationFn: async ({
      formCode,
      status,
      catatan,
      mode = 'reject',
    }: {
      formCode: string
      status: 'approved' | 'rejected'
      catatan?: string
      mode?: RejectMode
    }) => {
      if (status === 'rejected' && mode === 'delegate_operator') {
        return pengajuanRisikoService.delegateToOperator(submissionId, {
          form_code: formCode,
          catatan,
        })
      }
      if (status === 'rejected' && mode === 'forward_kepala') {
        return pengajuanRisikoService.forwardRevisionFromAuditor(submissionId, {
          form_code: formCode,
          catatan,
        })
      }

      if (isKepalaViewer) {
        return pengajuanRisikoService.reviewByKepalaOpd(submissionId, {
          form_code: formCode,
          status,
          catatan,
        })
      }
      if (isPengawasViewer) {
        return pengajuanRisikoService.reviewByPengawas(submissionId, {
          form_code: formCode,
          status,
          catatan_revisi: catatan,
        })
      }
      return pengajuanRisikoService.reviewItem(submissionId, {
        form_code: formCode,
        status,
        catatan_revisi: catatan,
      })
    },
    onSuccess: (res, vars) => {
      toast.success(
        res.message ||
          (vars.status === 'approved'
            ? `Form ${vars.formCode.toUpperCase()} berhasil disetujui.`
            : `Form ${vars.formCode.toUpperCase()} dikembalikan dengan catatan revisi.`)
      )
      setIsRejectDialogOpen(false)
      setRejectionNote('')
      invalidateAllReviewQueries()
      onSuccess?.()
    },
    onError: (
      err: AxiosError<{ message?: string; errors?: Record<string, string[]> }>
    ) => {
      const msg =
        err.response?.data?.message ||
        err.response?.data?.errors?.catatan_revisi?.[0] ||
        err.response?.data?.errors?.catatan?.[0] ||
        err.response?.data?.errors?.form_code?.[0] ||
        'Gagal memproses keputusan form.'
      toast.error(msg)
    },
  })

  const resubmitPengawasMutation = useMutation({
    mutationFn: () =>
      pengajuanRisikoService.resubmitToPengawas(submissionId, {
        form_code: resubmitFormCode || undefined,
        catatan: resubmitNotes.trim() || undefined,
      }),
    onSuccess: (res) => {
      toast.success(
        res.message || 'Klarifikasi berhasil dikirimkan kembali ke Pengawas.'
      )
      setIsResubmitModalOpen(false)
      setResubmitNotes('')
      setResubmitFormCode('')
      invalidateAllReviewQueries()
      onSuccess?.()
    },
    onError: (err: AxiosError<{ message?: string }>) => {
      toast.error(
        err.response?.data?.message || 'Gagal mengirimkan klarifikasi.'
      )
    },
  })

  const forwardTierMutation = useMutation({
    mutationFn: async (kepalaSignaturePayload?: ForwardToAuditorPayload) => {
      if (isKepalaViewer) {
        if (!kepalaSignaturePayload) {
          throw new Error('Tanda tangan Kepala SKPD wajib disertakan.')
        }
        return pengajuanRisikoService.forwardToAuditor(
          submissionId,
          kepalaSignaturePayload
        )
      }
      if (isAuditorViewer) {
        return pengajuanRisikoService.forwardToPengawas(submissionId)
      }
      return pengajuanRisikoService.finalizeByPengawas(submissionId)
    },
    onSuccess: (res) => {
      toast.success(res.message || 'Berkas berhasil diteruskan ke tahap berikutnya.')
      setIsForwardConfirmOpen(false)
      invalidateAllReviewQueries()
      onSuccess?.()
    },
    onError: (
      err: AxiosError<{ message?: string; errors?: Record<string, string[]> }>
    ) => {
      const errors = err.response?.data?.errors
      const firstError = errors
        ? Object.values(errors).flat().find(Boolean)
        : undefined
      toast.error(
        firstError ||
          err.response?.data?.message ||
          'Gagal meneruskan berkas.'
      )
    },
  })

  function handleApprove(formCode: string) {
    reviewMutation.mutate({ formCode, status: 'approved' })
  }

  function handleOpenReject(formCode: string) {
    const existing = submission?.items?.find(
      (i) => i.form_code.toLowerCase() === formCode.toLowerCase()
    )
    setTargetFormCode(formCode)

    if (isAuditorViewer && existing?.status_pengawas === 'rejected') {
      setRejectMode('forward_kepala')
      setRejectionNote(
        existing.catatan_pengawas || existing.catatan_revisi || ''
      )
    } else if (isKepalaViewer && existing?.status_auditor === 'rejected') {
      setRejectMode('delegate_operator')
      setRejectionNote(
        existing.catatan_auditor || existing.catatan_revisi || ''
      )
    } else {
      setRejectMode('reject')
      const existingNote = isKepalaViewer
        ? existing?.catatan_kepala_opd
        : isPengawasViewer
          ? existing?.catatan_pengawas
          : existing?.catatan_auditor
      setRejectionNote(existingNote || '')
    }

    setIsRejectDialogOpen(true)
  }

  function handleConfirmReject() {
    if (!rejectionNote || rejectionNote.trim().length < 5) {
      toast.error('Catatan revisi wajib diisi minimal 5 karakter.')
      return
    }

    reviewMutation.mutate({
      formCode: targetFormCode,
      status: 'rejected',
      catatan: rejectionNote.trim(),
      mode: rejectMode,
    })
  }

  function openResubmitForForm(formCode: string) {
    setResubmitFormCode(formCode)
    setResubmitNotes('')
    setIsResubmitModalOpen(true)
  }

  return {
    isRejectDialogOpen,
    setIsRejectDialogOpen,
    rejectionNote,
    setRejectionNote,
    targetFormCode,
    isResubmitModalOpen,
    setIsResubmitModalOpen,
    resubmitFormCode,
    resubmitNotes,
    setResubmitNotes,
    isForwardConfirmOpen,
    setIsForwardConfirmOpen,
    isHistoryModalOpen,
    setIsHistoryModalOpen,
    reviewMutation,
    resubmitPengawasMutation,
    forwardTierMutation,
    handleApprove,
    handleOpenReject,
    handleConfirmReject,
    openResubmitForForm,
  }
}
