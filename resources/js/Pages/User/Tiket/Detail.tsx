import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import UserLayout from '@/Layouts/UserLayout';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { StatusBadge } from '@/Components/StatusBadge';
import { TicketTimeline } from '@/Components/TicketTimeline';
import { TicketWorkHoursNotice, type WorkHoursInfo } from '@/Components/TicketWorkHoursNotice';
import { TicketEditHistory } from '@/Components/TicketEditHistory';
import { TicketAttachmentList, type Attachment } from '@/Components/TicketAttachmentList';
import { formatDateId, formatTicketId } from '@/lib/utils';
import {
  LocalAttachmentImage,
  MAX_TICKET_ATTACHMENTS,
  TICKET_ATTACHMENT_ACCEPT,
  extractPastedFiles,
  fitEditedAttachment,
  getFirstFieldError,
  hasDraggedFiles,
  validateTicketAttachments,
} from '@/lib/localAttachment';
import { ArrowLeft, XCircle, Eye, CheckCircle2, Clock, Paperclip, Info, MessageSquare, UploadCloud, Maximize2 } from 'lucide-react';
import {
  SubmissionDataReaderDialog,
  renderSubmissionFieldValue,
  shouldIgnoreSubmissionClick,
} from '@/Components/SubmissionDataReaderDialog';
import { navigateBackFromTicketDetail } from '@/lib/ticketReturnNavigation';
import type { FormField } from '@/types';
import { TicketChatBox } from '@/Components/TicketChatBox';
import { CsatDialog } from '@/Components/CsatDialog';
import { ConfirmDialog } from '@/Components/ConfirmDialog';
import { EquipmentLoanCard } from '@/Components/EquipmentLoanCard';
import { BookingConfirmationSection } from '@/Components/BookingConfirmationSection';
import ImageEditorModal from '@/Components/FormBuilder/ImageEditorModal';
import { Tabs, TabsList, TabsTrigger, TabsContent } from '@/Components/ui/tabs';
import { useTicketRealtime } from '@/hooks/useTicketRealtime';
import type { BookingSummary, EquipmentLoanSummary } from '@/types';


interface DetailProps {
 ticket: any;
 formFields: any[];
 maxRevisions: number;
 work_hours?: WorkHoursInfo | null;
 isEquipmentLoan?: boolean;
 canReportReturn?: boolean;
 loanSummary?: EquipmentLoanSummary | null;
 loanAttachments?: { serah: Attachment[]; pengajuan_kembali?: Attachment[]; kembali: Attachment[] } | null;
 bookingSummary?: BookingSummary | null;
 canFinishBookingEarly?: boolean;
}

type AttachmentSelection = { file: File; index: number; form: 'reply' | 'rev' };

export default function Detail({ ticket, formFields, maxRevisions, work_hours, isEquipmentLoan = false, canReportReturn = false, loanSummary = null, loanAttachments = null, bookingSummary = null, canFinishBookingEarly = false }: DetailProps) {

 // SAFETY: general_attachments holds uploaded File instances for replies.
 const { data: replyData, setData: setReplyData, post: postReply, processing: processingReply, errors: errorsReply, reset: resetReply } = useForm({ catatan: '', general_attachments: [] as File[], _method: 'post' });
 // SAFETY: general_attachments holds uploaded File instances for revision submissions.
 const { data: revData, setData: setRevData, post: postRev, processing: processingRev, errors: errorsRev, reset: resetRev } = useForm({ catatan: '', general_attachments: [] as File[], _method: 'post' });
 const revAttachmentError = getFirstFieldError(errorsRev, 'general_attachments');
 const replyAttachmentError = getFirstFieldError(errorsReply, 'general_attachments');
 const [showRevForm, setShowRevForm] = useState(false);
 const [readerOpen, setReaderOpen] = useState(false);
 const [readerFieldId, setReaderFieldId] = useState<number | null>(null);
 const [showConfirm, setShowConfirm] = useState(false);
 const [showFinishBookingConfirm, setShowFinishBookingConfirm] = useState(false);
 const [editorOpen, setEditorOpen] = useState(false);
 const [fileToEdit, setFileToEdit] = useState<AttachmentSelection | null>(null);
 const [previewFile, setPreviewFile] = useState<AttachmentSelection | null>(null);
 const [replyAttachmentWarning, setReplyAttachmentWarning] = useState<string>('');
 const [revAttachmentWarning, setRevAttachmentWarning] = useState<string>('');
 const [draggingDropzone, setDraggingDropzone] = useState<'rev' | 'reply' | null>(null);
 const dragDepthRef = useRef<{ rev: number; reply: number }>({ rev: 0, reply: 0 });
 const attachmentDialogRef = useRef<HTMLDialogElement>(null);
 const editSessionRef = useRef<AbortController | null>(null);
 const [tab, setTab] = useState('chat');
 const chatPanelRef = useRef<HTMLDivElement>(null);
 const showCsat = ['solve', 'selesai'].includes(String(ticket.status || '').toLowerCase());
 const isQueued = Boolean(ticket.assignment_queued_at);
 const isWorkHoursPaused = Boolean(work_hours?.resume_status) && !isQueued;

 useEffect(() => {
   if (!work_hours) return;

   const timer = window.setInterval(() => {
     if (document.visibilityState === 'visible') {
       router.reload({ only: ['ticket', 'work_hours'] });
     }
   }, 30000);

   return () => window.clearInterval(timer);
 }, [work_hours]);

 const handleMetaChanged = useCallback(() => {
   router.reload({
     only: ['ticket', 'work_hours', 'loanSummary', 'loanAttachments', 'bookingSummary', 'canFinishBookingEarly'],
   });
 }, []);

 const { liveLogs, applyEditedLog } = useTicketRealtime({
   ticketId: ticket?.id ?? null,
   initialLogs: ticket?.logs ?? [],
   initialStatus: ticket?.status ?? null,
   initialAssignedAdminId: ticket?.assigned_admin_id ?? null,
   pollUrl: ticket?.id ? route('tiket.logs.poll', ticket.id) : null,
   enabled: Boolean(ticket?.id),
   onMetaChanged: handleMetaChanged,
 });

 const ticketWithLiveLogs = useMemo(
   () => ({ ...ticket, logs: liveLogs }),
   [ticket, liveLogs]
 );

 const focusChat = () => {
   setTab('chat');
   window.setTimeout(() => {
     chatPanelRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
     chatPanelRef.current?.focus({ preventScroll: true });
   }, 0);
 };

 const isBooking = Boolean(ticket.booking);

 const bookingServiceTitle = (() => {
   const rawName = ticket.sub_unit?.nama_layanan || ticket.booking?.tipe || 'Aset';

   if (/^peminjaman\s+/i.test(rawName)) {
     return rawName;
   }

   if (/^penggunaan\s+/i.test(rawName)) {
     return rawName.replace(/^penggunaan\s+/i, 'Peminjaman ');
   }

   return `Peminjaman ${rawName}`;
 })();

 const isBookingPast = Boolean(
   isBooking &&
   ticket.booking?.tanggal_selesai &&
   new Date(ticket.booking.tanggal_selesai) <= new Date()
 );

 const bookingNotStarted = isBooking && ticket.booking?.tanggal_mulai && new Date(ticket.booking.tanggal_mulai) > new Date();
 const bookingActive = isBooking && !['dibatalkan', 'reject', 'selesai'].includes(ticket.booking?.status) && !isBookingPast;
 const canCancelAfterHours = isWorkHoursPaused && work_hours?.resume_status === 'open';

 const canCancel = !isBookingPast
   && (ticket.status === 'open' || canCancelAfterHours || (bookingNotStarted && bookingActive))
   && ticket.status !== 'dibatalkan' && ticket.status !== 'reject';

 useEffect(() => {
   if (previewFile) attachmentDialogRef.current?.showModal();
 }, [previewFile]);

 const clearAttachmentPreview = () => {
   editSessionRef.current?.abort();
   editSessionRef.current = null;
   setEditorOpen(false);
   setFileToEdit(null);
   setPreviewFile(null);
 };

 const openAttachment = (attachment: AttachmentSelection, isImage: boolean) => {
   if (isImage) {
     setPreviewFile(attachment);

     return;
   }

   const { file } = attachment;
   const mime = /\.pdf$/i.test(file.name) ? 'application/pdf' : 'application/octet-stream';
   const url = URL.createObjectURL(file.slice(0, file.size, mime));
   setTimeout(() => URL.revokeObjectURL(url), 10_000);
   window.open(url, '_blank', 'noopener,noreferrer');
 };

 const saveEditedAttachment = async (editedFile: File) => {
   const session = editSessionRef.current;

   if (!fileToEdit || !session) return;

   let file: File | null = null;

   try {
     file = await fitEditedAttachment(editedFile);
   } catch {
     // Keep the original if decoding or encoding the edit fails.
   }

   if (session.signal.aborted || !attachmentDialogRef.current?.open) return;

   const isReply = fileToEdit.form === 'reply';
   const setWarning = isReply ? setReplyAttachmentWarning : setRevAttachmentWarning;

   if (file) {
     const attachments = isReply ? replyData.general_attachments : revData.general_attachments;
     const setData = isReply ? setReplyData : setRevData;
     setData('general_attachments', attachments.map((attachment, index) => index === fileToEdit.index ? file : attachment));
     setWarning('');
   } else {
     setWarning(`Edit ${editedFile.name} melebihi 3MB atau tidak dapat diperkecil. File asli tetap digunakan.`);
   }

   attachmentDialogRef.current.close();
 };

 const appendFormAttachments = (form: AttachmentSelection['form'], incoming: File[]) => {
   if (incoming.length === 0) return;

   const isReply = form === 'reply';
   const existing = isReply ? replyData.general_attachments : revData.general_attachments;
   const setData = isReply ? setReplyData : setRevData;
   const setWarning = isReply ? setReplyAttachmentWarning : setRevAttachmentWarning;

   const { nextFiles, addedCount, warning } = validateTicketAttachments(incoming, existing);

   if (addedCount > 0) {
     setData('general_attachments', nextFiles);
   }

   setWarning(warning);
 };

 const createDropHandlers = (form: AttachmentSelection['form'], disabled: boolean) => ({
   onDragEnter: (e: React.DragEvent<HTMLLabelElement>) => {
     if (disabled || !hasDraggedFiles(e.dataTransfer)) return;
     e.preventDefault();
     e.stopPropagation();
     dragDepthRef.current[form] += 1;
     setDraggingDropzone(form);
   },
   onDragOver: (e: React.DragEvent<HTMLLabelElement>) => {
     if (disabled || !hasDraggedFiles(e.dataTransfer)) return;
     e.preventDefault();
     e.stopPropagation();
     e.dataTransfer.dropEffect = 'copy';
   },
   onDragLeave: (e: React.DragEvent<HTMLLabelElement>) => {
     if (disabled || !hasDraggedFiles(e.dataTransfer)) return;
     e.preventDefault();
     e.stopPropagation();
     dragDepthRef.current[form] = Math.max(0, dragDepthRef.current[form] - 1);

     if (dragDepthRef.current[form] === 0) {
       setDraggingDropzone((prev) => (prev === form ? null : prev));
     }
   },
   onDrop: (e: React.DragEvent<HTMLLabelElement>) => {
     if (disabled || !hasDraggedFiles(e.dataTransfer)) return;
     e.preventDefault();
     e.stopPropagation();
     dragDepthRef.current[form] = 0;
     setDraggingDropzone((prev) => (prev === form ? null : prev));
     appendFormAttachments(form, Array.from(e.dataTransfer.files || []));
   },
 });

 const renderAttachments = (form: AttachmentSelection['form']) => {
   const isReply = form === 'reply';
   const attachments = isReply ? replyData.general_attachments : revData.general_attachments;
   const setData = isReply ? setReplyData : setRevData;
   const warning = isReply ? replyAttachmentWarning : revAttachmentWarning;
   const setWarning = isReply ? setReplyAttachmentWarning : setRevAttachmentWarning;

   if (attachments.length === 0 && !warning) return null;

   return (
     <div className="mt-2 space-y-2">
       {attachments.map((file, index) => {
         const isImage = file.type.startsWith('image/') || /\.(jpg|jpeg|png|webp|gif)$/i.test(file.name);
         const label = isImage ? `Pratinjau ${file.name}` : `Buka ${file.name} di tab baru`;

         return (
           <div key={index} className="flex items-center justify-between gap-3 rounded border bg-slate-50 p-2 text-sm">
             <button
               type="button"
               title={label}
               aria-label={label}
               aria-haspopup={isImage ? 'dialog' : undefined}
               disabled={isReply ? processingReply : processingRev}
               onClick={() => openAttachment({ file, index, form }, isImage)}
               className="flex min-h-11 min-w-0 items-center gap-2 rounded-sm text-left text-slate-800 hover:underline focus-visible:outline-2 focus-visible:outline-blue-700"
             >
               {isImage
                 ? <LocalAttachmentImage file={file} alt="" className="size-8 shrink-0 rounded object-cover" />
                 : <Paperclip className="size-4 shrink-0 text-blue-700" />}
               <span className="truncate">{file.name}</span>
             </button>
             <button
               type="button"
               aria-label={`Hapus ${file.name}`}
               onClick={() => {
                 setData('general_attachments', attachments.filter((_, i) => i !== index));
                 setWarning('');
               }}
               className="min-h-11 shrink-0 rounded-sm px-1 text-red-700 hover:underline focus-visible:outline-2 focus-visible:outline-blue-700"
             >
               Hapus
             </button>
           </div>
         );
       })}
       {warning && <p role="status" className="text-red-500 text-sm">{warning}</p>}
     </div>
   );
 };

 const handleCancel = () => {
   router.patch(route('tiket.batal', ticket.id));
 };

 const renderFormValue = (field: FormField) =>
   renderSubmissionFieldValue(field, {
     formData: ticket.form_data,
     attachments: ticket.attachments,
     viewRoute: 'tiket.view',
     downloadRoute: 'tiket.download',
     previewRoute: 'tiket.preview',
   });

  const handleBack = () => {
    navigateBackFromTicketDetail('user', route('tiket.riwayat'));
  };

  const openSubmissionReader = (fieldId: number | null = null) => {
    setReaderFieldId(fieldId);
    setReaderOpen(true);
  };

  const chatReplyCount = useMemo(
    () => liveLogs.filter((l) => String(l.aksi || '').toLowerCase() === 'balasan').length,
    [liveLogs]
  );

  const systemLogCount = useMemo(
    () => liveLogs.filter((l) => String(l.aksi || '').toLowerCase() !== 'balasan').length,
    [liveLogs]
  );

  return (
   <UserLayout title={`Tiket #TKT-${formatTicketId(ticket.id)}`}>
     <div className="max-w-4xl mx-auto py-8 px-4">
       <Head title={`Tiket #TKT-${formatTicketId(ticket.id)}`} />

       {work_hours && (
         <div className="mb-6">
           <TicketWorkHoursNotice workHours={work_hours} isAdmin={false} onContact={focusChat} />
         </div>
       )}
       <div className="flex flex-wrap items-start justify-between gap-3 mb-6">
         <div className="min-w-0">
           <h1 className="text-xl sm:text-2xl font-bold flex flex-wrap items-center gap-2 sm:gap-3">
             <span className="whitespace-nowrap">#TKT-{formatTicketId(ticket.id)}</span>
             <StatusBadge status={ticket.status} />
           </h1>
           <p className="text-slate-500 mt-1">Dibuat pada {formatDateId(ticket.created_at)}</p>
         </div>
         <div className="flex flex-wrap items-center gap-2">
           <Button
             type="button"
             variant="outline"
             onClick={() => openSubmissionReader(null)}
             className="border-sky-200 bg-sky-50/70 text-sky-800 hover:bg-sky-100"
           >
             <Maximize2 className="h-4 w-4 mr-1.5" /> Baca Pengajuan
           </Button>
           {showCsat && (
             <CsatDialog ticketId={ticket.id} existingRating={ticket.csat?.rating} existingKomentar={ticket.csat?.komentar} />
           )}
           {canCancel && (
             <Button variant="destructive" onClick={() => setShowConfirm(true)}>
               <XCircle className="h-4 w-4 mr-1" /> Batalkan
             </Button>
           )}
           <Button type="button" variant="outline" onClick={handleBack}>
             <ArrowLeft className="h-4 w-4 mr-1" /> Kembali
           </Button>
         </div>
       </div>

       <div className="mb-6">
         <TicketEditHistory histories={ticket.edit_histories} />
       </div>

       <ConfirmDialog
         open={showConfirm}
         onOpenChange={setShowConfirm}
         title={isBooking ? `Batalkan ${bookingServiceTitle}?` : "Batalkan Tiket?"}
         message={isBooking ? `${bookingServiceTitle} ini akan dibatalkan dan akan langsung dibebaskan di Live Monitor. Yakin ingin membatalkan?` : "Tiket yang dibatalkan tidak bisa dikembalikan lagi. Yakin ingin membatalkan?"}
         confirmText="Ya, Batalkan"
         cancelText="Tidak"
         onConfirm={handleCancel}
       />

       {ticket.status === 'solve' && ticket.sub_unit?.is_revision_enabled && !ticket.is_result_accepted && (
         <div className="mb-6 p-4 bg-blue-50 border border-blue-200 text-blue-700 rounded-lg flex flex-col gap-4">
           <div>
             <p className="font-semibold text-lg flex items-center gap-2"><Eye className="w-5 h-5"/> Review Hasil</p>
             <p className="text-sm">Tiket ini sudah diselesaikan. Silakan periksa hasil pekerjaan. Kamu dapat menerima hasil akhir atau meminta revisi. Sisa revisi kamu: {maxRevisions - (ticket.revision_count || 0)} kali.</p>
           </div>
           <div className="flex gap-3">
             <Button 
               variant="default" 
               className="bg-green-600 hover:bg-green-700 text-white"
               onClick={() => {
                 if(confirm('Yakin ingin menerima hasil akhir ini?')) {
                   router.post(route('tiket.accept-result', ticket.id));
                 }
               }}
             >
               Terima Hasil Akhir
             </Button>
             {(ticket.revision_count || 0) < maxRevisions && (
               <Button variant="outline" className="border-red-500 text-red-600 hover:bg-red-50" onClick={() => setShowRevForm(!showRevForm)}>
                 Minta Revisi ({maxRevisions - (ticket.revision_count || 0)} sisa)
               </Button>
             )}
           </div>
           
           {showRevForm && (
             <div className="mt-4 p-4 bg-white border rounded-lg shadow-sm">
               <h3 className="font-semibold mb-2">Form Permintaan Revisi</h3>
               <form onSubmit={(e) => {
                 e.preventDefault();
                 postRev(route('tiket.request-revision', ticket.id), { onSuccess: () => { resetRev(); setShowRevForm(false); } });
               }} className="space-y-4">
                 <div className="space-y-2">
                   <label className="text-sm font-medium">Catatan Revisi <span className="text-red-500">*</span></label>
                   <textarea
                     className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm min-h-[100px]"
                     value={revData.catatan}
                     onChange={e => setRevData('catatan', e.target.value)}
                     onPaste={(e) => {
                       const pastedFiles = extractPastedFiles(e.clipboardData);

                       if (pastedFiles.length > 0) {
                         appendFormAttachments('rev', pastedFiles);

                         if (!e.clipboardData.getData('text/plain')) {
                           e.preventDefault();
                         }
                       }
                     }}
                     placeholder="Tuliskan bagian mana yang perlu direvisi..."
                     required
                   />
                   {errorsRev.catatan && <p className="text-red-500 text-sm">{errorsRev.catatan}</p>}
                 </div>
                 <div className="space-y-2">
                   <div className="flex items-center justify-between gap-2">
                     <label className="text-sm font-medium">Lampiran Pendukung Revisi (Opsional)</label>
                     <span className="text-xs text-slate-500">
                       {revData.general_attachments.length}/{MAX_TICKET_ATTACHMENTS} berkas dipilih
                     </span>
                   </div>
                   <p className="text-xs text-slate-500">Maks. {MAX_TICKET_ATTACHMENTS} file, 3MB/file (JPG, PNG, WEBP, PDF, Word, Excel, PowerPoint, CSV, ZIP).</p>
                   {(() => {
                     const isLimitReached = revData.general_attachments.length >= MAX_TICKET_ATTACHMENTS;
                     const isDraggingRev = draggingDropzone === 'rev';

                     return (
                       <label
                         {...createDropHandlers('rev', isLimitReached)}
                         className={`flex flex-col items-center justify-center gap-1.5 rounded-xl border-2 border-dashed p-4 text-center transition-colors ${
                           isLimitReached
                             ? 'border-slate-200 bg-slate-50 text-slate-400 cursor-not-allowed'
                             : isDraggingRev
                               ? 'border-blue-500 bg-blue-50/70 text-blue-700 ring-2 ring-blue-200 cursor-pointer'
                               : 'border-slate-300 bg-slate-50/60 text-slate-600 hover:border-blue-400 hover:bg-blue-50/40 cursor-pointer'
                         }`}
                       >
                         <UploadCloud className={`w-5 h-5 ${isDraggingRev ? 'text-blue-600' : 'text-slate-400'}`} />
                         <span className="text-sm font-medium">
                           {isLimitReached
                             ? `Batas maksimal ${MAX_TICKET_ATTACHMENTS} berkas tercapai`
                             : isDraggingRev
                               ? 'Lepas file atau gambar di sini'
                               : 'Klik untuk pilih berkas atau seret & lepas di sini'}
                         </span>
                         <input
                           type="file"
                           multiple
                           accept={TICKET_ATTACHMENT_ACCEPT}
                           disabled={isLimitReached}
                           className="hidden"
                           onChange={e => {
                             appendFormAttachments('rev', Array.from(e.target.files || []));
                             e.target.value = '';
                           }}
                         />
                       </label>
                     );
                   })()}
                   {revAttachmentError && <p className="text-red-500 text-sm">{revAttachmentError}</p>}
                   {renderAttachments('rev')}
                 </div>
                 <div className="flex justify-end gap-2">
                   <Button type="button" variant="ghost" onClick={() => setShowRevForm(false)}>Batal</Button>
                   <Button type="submit" disabled={processingRev}>Kirim Permintaan Revisi</Button>
                 </div>
               </form>
             </div>
           )}
         </div>
       )}

       {ticket.status === 'solve' && ticket.sub_unit?.is_revision_enabled && ticket.is_result_accepted && (
         <div className="mb-6 p-4 bg-green-50 border border-green-200 text-green-700 rounded-lg flex items-center gap-3">
           <CheckCircle2 className="w-5 h-5 flex-shrink-0" />
           <p className="font-medium">Kamu telah menerima hasil akhir tiket ini.</p>
         </div>
       )}

       {Boolean(isEquipmentLoan || ticket.sub_unit?.wajib_kembali) && (
         <div className="mb-6">
           <EquipmentLoanCard
             ticket={ticket}
             loanSummary={loanSummary}
             loanAttachments={loanAttachments}
             downloadRoute="tiket.download"
             canManage={false}
             canReportReturn={Boolean(canReportReturn)}
             reportReturnRoute="tiket.lapor-kembali-alat"
           />
         </div>
       )}

       {ticket.booking && (
         <Card className="mb-6 border-blue-200 bg-blue-50/25">
           <CardHeader className="pb-3">
             <CardTitle className="text-base flex flex-wrap items-center justify-between gap-2">
               <span className="flex items-center gap-2">
                 <Clock className="w-4 h-4 text-blue-600" /> {bookingServiceTitle}
               </span>
               <span className={`text-xs px-2.5 py-0.5 rounded-full font-semibold border ${
                 ['dibatalkan', 'reject'].includes(String(ticket.booking.status))
                   ? 'bg-red-100 text-red-700 border-red-200'
                   : ticket.booking.status === 'selesai'
                   ? 'bg-emerald-100 text-emerald-700 border-emerald-200'
                   : 'bg-sky-100 text-sky-700 border-sky-200'
               }`}>
                 {bookingSummary?.status_label || ticket.booking.status}
               </span>
             </CardTitle>
           </CardHeader>
           <CardContent className="space-y-3 text-sm">
             <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
               <div className="space-y-1">
                 <p className="font-semibold text-slate-900">
                   {ticket.booking.nama_aset} ({ticket.booking.tipe})
                 </p>
                 <p className="text-xs text-slate-600">
                   Jadwal: {bookingSummary?.waktu || `${formatDateId(ticket.booking.tanggal_mulai)} s/d ${formatDateId(ticket.booking.tanggal_selesai)}`}
                 </p>
               </div>
               {canFinishBookingEarly && (
                 <Button
                   type="button"
                   size="sm"
                   className="bg-emerald-600 hover:bg-emerald-700 text-white shrink-0"
                   onClick={() => setShowFinishBookingConfirm(true)}
                 >
                   <CheckCircle2 className="w-4 h-4 mr-1.5" />
                   Selesaikan Pemakaian Ruangan
                 </Button>
               )}
             </div>
             <BookingConfirmationSection
               bookingSummary={bookingSummary}
               confirmPostUrl={route('tiket.konfirmasi-booking', ticket.id)}
               assetName={ticket.booking.nama_aset}
             />
           </CardContent>
         </Card>
       )}

       <ConfirmDialog
         open={showFinishBookingConfirm}
         onOpenChange={setShowFinishBookingConfirm}
         variant="default"
         title="Selesaikan Pemakaian Ruangan?"
         message={`Ruangan ${ticket.booking?.nama_aset || ''} akan ditandai selesai sekarang dan statusnya di Live Monitor langsung kembali Tersedia. Lanjutkan?`}
         confirmText="Ya, Selesaikan Ruangan"
         cancelText="Batal"
         onConfirm={() => {
           router.post(route('tiket.selesaikan-booking', ticket.id), {}, { preserveScroll: true });
         }}
       />

       {/* Tabs Navigation for Ticket Details */}
       <Tabs value={tab} onValueChange={setTab} className="w-full space-y-6">
         <TabsList className="grid grid-cols-4 w-full max-w-lg bg-zinc-100 p-1 rounded-xl">
           <TabsTrigger value="chat" className="text-xs font-semibold gap-1.5 rounded-lg data-[state=active]:bg-white data-[state=active]:text-sky-700 shadow-2xs">
             <MessageSquare className="h-3.5 w-3.5 text-sky-600" />
             <span>Pesan Chat</span>
             {chatReplyCount > 0 && (
               <span className="rounded-full bg-sky-100 px-1.5 py-0.5 text-[10px] font-bold leading-none text-sky-700">
                 {chatReplyCount}
               </span>
             )}
           </TabsTrigger>
           <TabsTrigger value="informasi" className="text-xs font-semibold gap-1.5 rounded-lg data-[state=active]:bg-white shadow-2xs">
             <Info className="h-3.5 w-3.5" />
             <span>Informasi</span>
           </TabsTrigger>
           <TabsTrigger value="timeline" className="text-xs font-semibold gap-1.5 rounded-lg data-[state=active]:bg-white shadow-2xs">
             <Clock className="h-3.5 w-3.5" />
             <span>Jejak Tiket</span>
             {systemLogCount > 0 && (
               <span className="rounded-full bg-slate-200 px-1.5 py-0.5 text-[10px] font-bold leading-none text-slate-700">
                 {systemLogCount}
               </span>
             )}
           </TabsTrigger>
           <TabsTrigger value="lampiran" className="text-xs font-semibold gap-1.5 rounded-lg data-[state=active]:bg-white shadow-2xs">
             <Paperclip className="h-3.5 w-3.5" />
             <span>Lampiran</span>
           </TabsTrigger>
         </TabsList>

         {/* TAB 0: CHAT & DISKUSI */}
         <TabsContent value="chat" id="chat-tiket" className="space-y-6" ref={chatPanelRef} tabIndex={-1}>
           <TicketChatBox
             ticket={ticketWithLiveLogs}
             isAdmin={false}
             replyRoute="tiket.reply"
             editReplyRoute="tiket.reply.update"
             downloadRoute="tiket.download"
             viewRoute="tiket.view"
             previewRoute="tiket.preview"
             canReply={['solve', 'reject', 'dibatalkan', 'waiting_approval'].indexOf(ticket.status) === -1}
             chatUrl={`/chat?ticket=${ticket.id}`}
             managedRealtime
             onLogEdited={applyEditedLog}
           />
         </TabsContent>

         {/* TAB 1: INFORMASI */}
         <TabsContent value="informasi" className="space-y-6">
           <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
             <Card>
               <CardHeader>
                 <CardTitle>Data Pengaju</CardTitle>
               </CardHeader>
               <CardContent className="space-y-2">
                 <div>
                   <span className="text-sm text-slate-500">Divisi:</span>
                   <p className="font-medium">{ticket.org_divisi?.nama_divisi || '-'}</p>
                 </div>
                 <div>
                   <span className="text-sm text-slate-500">Unit Organisasi:</span>
                   <p className="font-medium">{ticket.org_unit?.nama_unit_organisasi || '-'}</p>
                 </div>
                 <div>
                   <span className="text-sm text-slate-500">Jabatan:</span>
                   <p className="font-medium">{ticket.jabatan?.nama_jabatan || '-'}</p>
                 </div>
               </CardContent>
             </Card>

             <Card>
               <CardHeader>
                 <CardTitle>Layanan Tujuan</CardTitle>
               </CardHeader>
               <CardContent className="space-y-2">
                 <div>
                   <span className="text-sm text-slate-500">Unit:</span>
                   <p className="font-medium">{ticket.unit?.nama_unit || '-'}</p>
                 </div>
                 <div>
                   <span className="text-sm text-slate-500">Sub Unit:</span>
                   <p className="font-medium">{ticket.sub_unit?.nama_layanan || '-'}</p>
                 </div>
               </CardContent>
             </Card>

             <Card
               className="md:col-span-2 transition-colors hover:border-sky-300"
               onClick={(e) => {
                 if (!shouldIgnoreSubmissionClick(e.target)) {
                   openSubmissionReader(null);
                 }
               }}
             >
               <CardHeader className="flex flex-row items-center justify-between gap-3 space-y-0">
                 <div className="space-y-0.5">
                   <CardTitle>Data Pengajuan</CardTitle>
                   <p className="text-xs text-slate-400">Klik baris pengajuan untuk membaca lebih jelas</p>
                 </div>
                 <Button
                   type="button"
                   variant="outline"
                   size="sm"
                   onClick={(e) => {
                     e.stopPropagation();
                     openSubmissionReader(null);
                   }}
                   className="h-8 shrink-0 gap-1.5 text-xs"
                 >
                   <Maximize2 className="h-3.5 w-3.5" />
                   Perbesar
                 </Button>
               </CardHeader>
               <CardContent className="space-y-2">
                 {formFields?.length > 0 ? (
                   <dl className="divide-y divide-slate-100">
                     {formFields.map((field: FormField) => (
                       <div
                         key={field.id}
                         role="button"
                         tabIndex={0}
                         onClick={(e) => {
                           e.stopPropagation();

                           if (!shouldIgnoreSubmissionClick(e.target)) {
                             openSubmissionReader(field.id);
                           }
                         }}
                         onKeyDown={(e) => {
                           if (e.key === 'Enter' || e.key === ' ') {
                             e.preventDefault();
                             e.stopPropagation();
                             openSubmissionReader(field.id);
                           }
                         }}
                         className="group -mx-2 cursor-pointer rounded-lg px-2 py-3 transition-colors hover:bg-sky-50/60 focus-visible:outline-2 focus-visible:outline-sky-600"
                       >
                         <dt className="text-sm text-slate-500">{field.label}:</dt>
                         <dd className="mt-1 flex items-start justify-between gap-3 font-medium text-slate-900 whitespace-pre-wrap wrap-anywhere">
                           <div className="min-w-0 flex-1">{renderFormValue(field)}</div>
                           <Maximize2 className="mt-1 h-3.5 w-3.5 shrink-0 text-slate-300 opacity-0 transition-opacity group-hover:text-sky-600 group-hover:opacity-100" />
                         </dd>
                       </div>
                     ))}
                   </dl>
                 ) : (
                   <p className="text-slate-500">Tidak ada data form yang diisi.</p>
                 )}
               </CardContent>
             </Card>

             {ticket.status !== 'solve' && ticket.status !== 'reject' && ticket.status !== 'dibatalkan' && ticket.status !== 'waiting_approval' && (
               <Card className="md:col-span-2">
                 <CardHeader>
                   <CardTitle>Balas Tiket</CardTitle>
                 </CardHeader>
                 <CardContent>
                   <form onSubmit={(e) => {
                     e.preventDefault();
                     postReply(route('tiket.reply', ticket.id), { onSuccess: () => resetReply() });
                   }} className="space-y-4">
                     <div className="space-y-2">
                       <label className="text-sm font-medium">Catatan <span className="text-red-500">*</span></label>
                       <textarea
                         className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm min-h-[100px]"
                         value={replyData.catatan}
                         onChange={e => setReplyData('catatan', e.target.value)}
                         onPaste={(e) => {
                           const pastedFiles = extractPastedFiles(e.clipboardData);

                           if (pastedFiles.length > 0) {
                             appendFormAttachments('reply', pastedFiles);

                             if (!e.clipboardData.getData('text/plain')) {
                               e.preventDefault();
                             }
                           }
                         }}
                         placeholder="Tulis balasan kamu di sini..."
                         required
                       />
                       {errorsReply.catatan && <p className="text-red-500 text-sm">{errorsReply.catatan}</p>}
                     </div>
                     <div className="space-y-2">
                       <div className="flex items-center justify-between gap-2">
                         <label className="text-sm font-medium">Lampiran Tambahan (Opsional)</label>
                         <span className="text-xs text-slate-500">
                           {replyData.general_attachments.length}/{MAX_TICKET_ATTACHMENTS} berkas dipilih
                         </span>
                       </div>
                       <p className="text-xs text-slate-500">Maks. {MAX_TICKET_ATTACHMENTS} file, 3MB/file (JPG, PNG, WEBP, PDF, Word, Excel, PowerPoint, CSV, ZIP).</p>
                       {(() => {
                         const isLimitReached = replyData.general_attachments.length >= MAX_TICKET_ATTACHMENTS;
                         const isDraggingReply = draggingDropzone === 'reply';

                         return (
                           <label
                             {...createDropHandlers('reply', isLimitReached)}
                             className={`flex flex-col items-center justify-center gap-1.5 rounded-xl border-2 border-dashed p-4 text-center transition-colors ${
                               isLimitReached
                                 ? 'border-slate-200 bg-slate-50 text-slate-400 cursor-not-allowed'
                                 : isDraggingReply
                                   ? 'border-blue-500 bg-blue-50/70 text-blue-700 ring-2 ring-blue-200 cursor-pointer'
                                   : 'border-slate-300 bg-slate-50/60 text-slate-600 hover:border-blue-400 hover:bg-blue-50/40 cursor-pointer'
                             }`}
                           >
                             <UploadCloud className={`w-5 h-5 ${isDraggingReply ? 'text-blue-600' : 'text-slate-400'}`} />
                             <span className="text-sm font-medium">
                               {isLimitReached
                                 ? `Batas maksimal ${MAX_TICKET_ATTACHMENTS} berkas tercapai`
                                 : isDraggingReply
                                   ? 'Lepas file atau gambar di sini'
                                   : 'Klik untuk pilih berkas atau seret & lepas di sini'}
                             </span>
                             <input
                               type="file"
                               multiple
                               accept={TICKET_ATTACHMENT_ACCEPT}
                               disabled={isLimitReached}
                               className="hidden"
                               onChange={e => {
                                 appendFormAttachments('reply', Array.from(e.target.files || []));
                                 e.target.value = '';
                               }}
                             />
                           </label>
                         );
                       })()}
                       {replyAttachmentError && <p className="text-red-500 text-sm">{replyAttachmentError}</p>}
                       {renderAttachments('reply')}
                     </div>
                     <Button type="submit" disabled={processingReply}>Kirim Balasan</Button>
                   </form>
                 </CardContent>
               </Card>
             )}
           </div>
         </TabsContent>

         {/* TAB 2: TIMELINE */}
         <TabsContent value="timeline">
           <Card>
             <CardHeader>
               <CardTitle className="flex items-center gap-2">
                 <Clock className="h-5 w-5" />
                 Timeline Respon Tiket
               </CardTitle>
             </CardHeader>
             <CardContent>
               {liveLogs.length > 0 ? (
                 <TicketTimeline logs={liveLogs} excludeChatReplies />
               ) : (
                 <p className="text-xs text-slate-500">Belum ada aktivitas timeline.</p>
               )}
             </CardContent>
           </Card>
         </TabsContent>

         {/* TAB 3: LAMPIRAN */}
         <TabsContent value="lampiran">
           <Card>
             <CardHeader>
               <CardTitle className="flex items-center gap-2">
                 <Paperclip className="h-5 w-5" />
                 Daftar Lampiran Tiket
               </CardTitle>
             </CardHeader>
             <CardContent>
               {ticket.attachments?.length > 0 ? (
                 <TicketAttachmentList attachments={ticket.attachments} downloadRoute="tiket.download" grouped={true} />
               ) : (
                 <p className="text-xs text-slate-500">Tidak ada lampiran file pada tiket ini.</p>
               )}
             </CardContent>
           </Card>
         </TabsContent>


       </Tabs>
     </div>
     
     <dialog
       ref={attachmentDialogRef}
       aria-label={previewFile ? `${editorOpen ? 'Edit' : 'Pratinjau'} ${previewFile.file.name}` : 'Pratinjau lampiran'}
       onClose={clearAttachmentPreview}
       onCancel={clearAttachmentPreview}
       className={`m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-4xl rounded-xl text-slate-800 backdrop:bg-slate-900/60 ${editorOpen ? 'bg-transparent' : 'bg-white'}`}
     >
       {fileToEdit ? (
         <ImageEditorModal
           isOpen={editorOpen}
           onClose={() => attachmentDialogRef.current?.close()}
           imageFile={fileToEdit.file}
           onSave={saveEditedAttachment}
         />
       ) : previewFile && (
         <div className="space-y-4 p-4">
           <h3 className="wrap-anywhere text-sm font-semibold">{previewFile.file.name}</h3>
           <LocalAttachmentImage file={previewFile.file} alt={previewFile.file.name} className="mx-auto max-h-[70dvh] max-w-full object-contain" />
           <div className="flex flex-wrap justify-end gap-2">
             <Button type="button" variant="outline" onClick={() => attachmentDialogRef.current?.close()}>
               Tutup
             </Button>
             <Button type="button" className="bg-blue-700 text-white hover:bg-blue-800" onClick={() => {
               editSessionRef.current = new AbortController();
               setFileToEdit(previewFile);
               setEditorOpen(true);
             }}>
               Edit / Coret
             </Button>
           </div>
         </div>
       )}
     </dialog>
     <SubmissionDataReaderDialog
       open={readerOpen}
       onOpenChange={setReaderOpen}
       ticket={ticket}
       formFields={formFields || []}
       viewRoute="tiket.view"
       downloadRoute="tiket.download"
       previewRoute="tiket.preview"
       focusedFieldId={readerFieldId}
       showRequesterMeta={false}
     />
   </UserLayout>
 );
}
