import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/Components/ui/dialog';
import { formatDateId } from '@/lib/utils';
import type { BookingSummary } from '@/types';
import { AlertTriangle, CheckCircle2 } from 'lucide-react';

type ConfirmationType = 'confirmed_use' | 'confirmed_cancel';

interface BookingConfirmationSectionProps {
  bookingSummary?: BookingSummary | null;
  confirmPostUrl?: string | null;
  assetName?: string | null;
  compact?: boolean;
}

export function BookingConfirmationSection({
  bookingSummary,
  confirmPostUrl,
  assetName,
  compact = false,
}: BookingConfirmationSectionProps) {
  const [pendingType, setPendingType] = useState<ConfirmationType | null>(null);
  const [noteInput, setNoteInput] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [errorMessage, setErrorMessage] = useState('');

  const status = bookingSummary?.user_confirmation_status ?? null;
  const label = bookingSummary?.user_confirmation_label ?? null;
  const note = bookingSummary?.user_confirmation_note ?? null;
  const confirmedAt = bookingSummary?.user_confirmed_at ?? null;
  const confirmedBy = bookingSummary?.user_confirmed_by ?? null;
  const canConfirmUse = Boolean(confirmPostUrl && bookingSummary?.can_confirm_use);
  const canConfirmCancel = Boolean(confirmPostUrl && bookingSummary?.can_confirm_cancel);

  if (!status && !canConfirmUse && !canConfirmCancel) {
    return null;
  }

  const isCancelInfo = status === 'confirmed_cancel';

  const openModal = (type: ConfirmationType) => {
    setErrorMessage('');
    setNoteInput('');
    setPendingType(type);
  };

  const closeModal = () => {
    if (submitting) return;

    setPendingType(null);
    setErrorMessage('');
  };

  const handleSubmit = () => {
    if (!confirmPostUrl || !pendingType || submitting) return;

    setSubmitting(true);
    setErrorMessage('');

    const trimmedNote = noteInput.trim();

    router.post(
      confirmPostUrl,
      {
        confirmation_type: pendingType,
        catatan: trimmedNote !== '' ? trimmedNote : null,
      },
      {
        preserveScroll: true,
        onSuccess: () => {
          setPendingType(null);
          setNoteInput('');
        },
        onError: (errors) => {
          setErrorMessage(
            errors.confirmation_type?.trim()
            || errors.catatan?.trim()
            || Object.values(errors)[0]
            || 'Gagal mengirim konfirmasi. Silakan coba lagi.'
          );
        },
        onFinish: () => {
          setSubmitting(false);
        },
      }
    );
  };

  return (
    <div className="space-y-2.5 pt-2 border-t border-blue-100">
      {status && (
        <div
          className={`rounded-lg border px-3 py-2.5 text-xs ${
            isCancelInfo
              ? 'border-amber-200 bg-amber-50 text-amber-900'
              : 'border-emerald-200 bg-emerald-50 text-emerald-900'
          }`}
        >
          <div className="flex items-start gap-2">
            {isCancelInfo ? (
              <AlertTriangle className="h-4 w-4 shrink-0 text-amber-600 mt-0.5" />
            ) : (
              <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-600 mt-0.5" />
            )}
            <div className="min-w-0 space-y-1">
              <p className="font-semibold">{label || status}</p>
              {(confirmedBy || confirmedAt) && (
                <p className="text-[11px] opacity-85">
                  {confirmedBy ? `Oleh ${confirmedBy}` : ''}
                  {confirmedBy && confirmedAt ? ' • ' : ''}
                  {confirmedAt ? formatDateId(confirmedAt) : ''}
                </p>
              )}
              {note && (
                <p className="break-words text-[11px]">
                  {isCancelInfo ? 'Alasan: ' : 'Catatan: '}
                  {note}
                </p>
              )}
              <p className="text-[11px] opacity-75">
                Bersifat informasi untuk petugas / Admin GA & Superadmin (tidak mengubah status tiket).
              </p>
            </div>
          </div>
        </div>
      )}

      {(canConfirmUse || canConfirmCancel) && (
        <div className={compact ? 'flex flex-col gap-2' : 'flex flex-wrap items-center gap-2'}>
          {canConfirmUse && (
            <Button
              type="button"
              size="sm"
              variant="outline"
              className={`border-emerald-300 bg-emerald-50 text-emerald-800 hover:bg-emerald-100 hover:text-emerald-900 text-xs ${
                compact ? 'w-full justify-center' : ''
              }`}
              onClick={() => openModal('confirmed_use')}
            >
              <CheckCircle2 className="h-3.5 w-3.5 mr-1.5 shrink-0" />
              {status === 'confirmed_use' ? 'Perbarui Konfirmasi Pemakaian' : 'Konfirmasi Pemakaian'}
            </Button>
          )}
          {canConfirmCancel && (
            <Button
              type="button"
              size="sm"
              variant="outline"
              className={`border-amber-300 bg-amber-50 text-amber-900 hover:bg-amber-100 hover:text-amber-950 text-xs ${
                compact ? 'w-full justify-center' : ''
              }`}
              onClick={() => openModal('confirmed_cancel')}
            >
              <AlertTriangle className="h-3.5 w-3.5 mr-1.5 shrink-0" />
              {status === 'confirmed_cancel' ? 'Perbarui Info Pembatalan' : 'Info Pembatalan'}
            </Button>
          )}
        </div>
      )}

      <Dialog open={pendingType !== null} onOpenChange={(open) => { if (!open) closeModal(); }}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>
              {pendingType === 'confirmed_cancel'
                ? 'Informasikan Pembatalan Jadwal'
                : 'Konfirmasi Pemakaian'}
            </DialogTitle>
            <DialogDescription>
              {pendingType === 'confirmed_cancel'
                ? `Kirim pemberitahuan bahwa ${assetName || 'aset ini'} batal digunakan. Informasi diteruskan ke petugas / Admin GA dan Superadmin tanpa mengubah status tiket.`
                : `Konfirmasikan bahwa ${assetName || 'aset ini'} jadi/sedang digunakan sesuai jadwal. Informasi diteruskan ke petugas / Admin GA dan Superadmin tanpa mengubah status tiket.`}
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-2">
            <label htmlFor="booking-confirmation-note" className="block text-xs font-medium text-slate-700">
              {pendingType === 'confirmed_cancel' ? 'Alasan Pembatalan (Opsional)' : 'Catatan Tambahan (Opsional)'}
            </label>
            <textarea
              id="booking-confirmation-note"
              rows={3}
              maxLength={500}
              value={noteInput}
              onChange={(e) => setNoteInput(e.target.value)}
              placeholder={
                pendingType === 'confirmed_cancel'
                  ? 'Contoh: Agenda dipindahkan ke minggu depan...'
                  : 'Contoh: Sudah mulai menggunakan ruangan / unit kendaraan...'
              }
              className="w-full rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 placeholder:text-slate-400 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500"
            />
            {errorMessage && (
              <p className="text-xs font-medium text-red-600">{errorMessage}</p>
            )}
          </div>

          <DialogFooter>
            <Button type="button" variant="outline" onClick={closeModal} disabled={submitting}>
              Batal
            </Button>
            <Button
              type="button"
              onClick={handleSubmit}
              disabled={submitting}
              className={
                pendingType === 'confirmed_cancel'
                  ? 'bg-amber-600 hover:bg-amber-700 text-white'
                  : 'bg-emerald-600 hover:bg-emerald-700 text-white'
              }
            >
              {submitting ? 'Mengirim...' : 'Kirim Informasi'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
