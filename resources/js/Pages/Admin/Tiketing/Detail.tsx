import React, { useState, useEffect, useRef, useMemo, useCallback } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { StatusBadge } from '@/Components/StatusBadge';
import { Button } from '@/Components/ui/button';
import { TicketTimeline } from '@/Components/TicketTimeline';
import { TicketWorkHoursNotice, type WorkHoursInfo } from '@/Components/TicketWorkHoursNotice';
import { TicketAttachmentList, type Attachment } from '@/Components/TicketAttachmentList';
import { formatDateId, formatTicketId, normalizePriorityLabel } from '@/lib/utils';
import { type TicketLogEntry } from '@/lib/realtime';
import { useTicketRealtime } from '@/hooks/useTicketRealtime';
import type { BookingSummary, EquipmentLoanSummary, FormField, FormFieldValue, TicketAdminActor } from '@/types';
import { FileText, ArrowLeft, Timer, AlertTriangle, PauseCircle, Play, CheckCircle2, XCircle, Shield, Clock, Edit2, Paperclip, Info, MessageSquare, UserCheck, Maximize2 } from 'lucide-react';
import {
  SubmissionDataReaderDialog,
  renderSubmissionFieldValue,
  shouldIgnoreSubmissionClick,
} from '@/Components/SubmissionDataReaderDialog';
import { navigateBackFromTicketDetail } from '@/lib/ticketReturnNavigation';
import EditTicketFormDialog from '@/Components/EditTicketFormDialog';
import { TicketEditHistory, type EditHistoryEntry } from '@/Components/TicketEditHistory';
import { Tabs, TabsList, TabsTrigger, TabsContent } from '@/Components/ui/tabs';
import { TicketChatBox } from '@/Components/TicketChatBox';
import { CsatDialog } from '@/Components/CsatDialog';
import { ConfirmDialog } from '@/Components/ConfirmDialog';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/Components/ui/dialog';
import { EquipmentLoanCard } from '@/Components/EquipmentLoanCard';
import { BookingConfirmationSection } from '@/Components/BookingConfirmationSection';

const validTransitions = {
  open: ['on_proses', 'reject', 'pending'],
  on_proses: ['solve', 'pending', 'reject'],
  pending: ['on_proses'],
  need_revision: ['solve', 'pending', 'reject'],
} satisfies Record<string, string[]>;

const statusLabels = {
  open: 'Baru', on_proses: 'Diproses', pending: 'Tertunda', solve: 'Selesai', reject: 'Ditolak', dibatalkan: 'Dibatalkan', need_revision: 'Butuh Revisi', accepted: 'Diterima User',
} satisfies Record<string, string>;

interface TicketDetailData {
  id: number;
  formatted_id?: string;
  status: string;
  priority?: string | null;
  user_id?: number | null;
  created_by_admin_id?: number | null;
  assigned_admin_id?: number | null;
  assignment_queued_at?: string | null;
  created_at?: string | null;
  diserahkan_at?: string | null;
  penerima_alat?: string | null;
  catatan_serah?: string | null;
  diserahkan_oleh_admin?: TicketAdminActor | null;
  dikembalikan_at?: string | null;
  diterima_kembali_oleh_admin?: TicketAdminActor | null;
  kondisi_kembali?: string | null;
  catatan_kembali?: string | null;
  form_data?: Record<string, FormFieldValue>;
  user?: { id?: number; username?: string; name?: string; email?: string; no_wa?: string } | null;
  created_by_admin?: { id?: number; username?: string; name?: string; email?: string; no_wa?: string } | null;
  assigned_admin?: { id?: number; username?: string; name?: string } | null;
  csat?: { id?: number; rating: number; komentar?: string | null } | null;
  unit?: { id?: number; nama_unit?: string } | null;
  sub_unit?: { id?: number; nama_layanan?: string; wajib_kembali?: boolean } | null;
  org_divisi?: { nama_divisi?: string } | null;
  org_unit?: { nama_unit_organisasi?: string } | null;
  jabatan?: { nama_jabatan?: string } | null;
  booking?: {
    id?: number;
    status: string;
    tipe?: string;
    nama_aset?: string;
    tanggal_mulai: string;
    tanggal_selesai: string;
  } | null;
  attachments?: Attachment[];
  edit_histories?: EditHistoryEntry[];
  logs?: TicketLogEntry[];
  sla_tracking?: {
    sla_response_deadline?: string | null;
    sla_resolution_deadline?: string | null;
    sla_resolution_starts_at?: string | null;
    responded_at?: string | null;
    resolved_at?: string | null;
    is_response_breached?: boolean;
    is_resolution_breached?: boolean;
    paused_at?: string | null;
    total_paused_minutes: number;
  } | null;
}

interface TicketDetailProps {
  ticket: TicketDetailData;
  formFields?: FormField[];
  operators?: Array<{ id: number; name?: string; username?: string }>;
  isSubmittedByMe?: boolean;
  isAssignedToMe?: boolean;
  canManage?: boolean;
  canCancelTicket?: boolean;
  canEditForm?: boolean;
  canActivateFromQueue?: boolean;
  work_hours?: WorkHoursInfo | null;
  isEquipmentLoan?: boolean;
  canManageEquipmentLoan?: boolean;
  canReportEquipmentReturn?: boolean;
  loanSummary?: EquipmentLoanSummary | null;
  loanAttachments?: { serah: Attachment[]; pengajuan_kembali?: Attachment[]; kembali: Attachment[] } | null;
  bookingSummary?: BookingSummary | null;
  canFinishBookingEarly?: boolean;
}

interface AdminDetailPageProps {
  auth?: { is_super_admin?: boolean; permissions?: string[]; admin?: { id?: number } };
  errors?: Record<string, string>;
}

export default function TicketDetail({ ticket, formFields, operators, isSubmittedByMe, isAssignedToMe: isAssignedToMeProp, canManage = false, canCancelTicket: canCancelTicketProp, canEditForm, canActivateFromQueue = false, work_hours, isEquipmentLoan = false, canManageEquipmentLoan, canReportEquipmentReturn = false, loanSummary = null, loanAttachments = null, bookingSummary = null, canFinishBookingEarly = false }: TicketDetailProps) {
  // SAFETY: Inertia page props contain auth user and validation errors.
  const { auth, errors: pageErrors } = usePage().props as AdminDetailPageProps;

  const canAssignOperator = auth?.permissions?.includes('akses-assign-operator');
  const slaPaused = ticket.sla_tracking?.paused_at != null || ticket.status.toLowerCase() === 'pending';
  const slaNow = Math.floor(Date.now() / 1000) * 1000;
  const resolutionStartsAt = ticket.sla_tracking?.sla_resolution_starts_at;
  const resolutionNotStarted = resolutionStartsAt && slaNow < Date.parse(resolutionStartsAt);

  const [editFormOpen, setEditFormOpen] = useState(false);
  const [readerOpen, setReaderOpen] = useState(false);
  const [readerFieldId, setReaderFieldId] = useState<number | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [showCancelBookingConfirm, setShowCancelBookingConfirm] = useState(false);
  const [showFinishBookingConfirm, setShowFinishBookingConfirm] = useState(false);
  const [showCancelTicketConfirm, setShowCancelTicketConfirm] = useState(false);
  const [confirmProcessOnAssignOpen, setConfirmProcessOnAssignOpen] = useState(false);

  const isCreator = isSubmittedByMe !== undefined
    ? isSubmittedByMe
    : (ticket.created_by_admin_id != null && ticket.created_by_admin_id === auth?.admin?.id);

  const isAssignedToMe = isAssignedToMeProp !== undefined
    ? Boolean(isAssignedToMeProp)
    : Boolean(auth?.admin?.id && ticket.assigned_admin_id != null && Number(ticket.assigned_admin_id) === Number(auth.admin.id));

  const showCsat = Boolean(isCreator)
    && ['solve', 'selesai'].includes(String(ticket.status || '').toLowerCase());

  const handleBack = () => {
    navigateBackFromTicketDetail('admin', route('admin.tiket.index'));
  };

  const openSubmissionReader = (fieldId: number | null = null) => {
    setReaderFieldId(fieldId);
    setReaderOpen(true);
  };

  const [tab, setTab] = useState(canManage ? 'chat' : 'informasi');
  const [resuming, setResuming] = useState(false);
  const [enqueuing, setEnqueuing] = useState(false);
  const [swapDialogOpen, setSwapDialogOpen] = useState(false);
  const [swapping, setSwapping] = useState(false);
  const chatPanelRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!canManage || !work_hours) return;

    const timer = window.setInterval(() => {
      if (document.visibilityState === 'visible') {
        router.reload({ only: ['ticket', 'work_hours'] });
      }
    }, 30000);

    return () => window.clearInterval(timer);
  }, [canManage, work_hours]);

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
    pollUrl: ticket?.id ? route('admin.tiket.logs.poll', ticket.id) : null,
    enabled: Boolean(ticket?.id),
    subscribeChannel: canManage,
    onMetaChanged: handleMetaChanged,
  });

  const ticketWithLiveLogs = useMemo(
    () => ({ ...ticket, logs: liveLogs }),
    [ticket, liveLogs]
  );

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
    ticket.booking?.tanggal_selesai && new Date(ticket.booking.tanggal_selesai) <= new Date()
  );

  const isTerminalStatus = ['selesai', 'solve', 'dibatalkan', 'reject'].includes(
    String(ticket.status || '').toLowerCase()
  );

  const canCancelTicket = canCancelTicketProp !== undefined
    ? Boolean(canCancelTicketProp)
    : (!isTerminalStatus
      && !isBookingPast
      && (isCreator || (Boolean(auth?.is_super_admin) && (
        ticket.status === 'open'
        || (ticket.status === 'pending' && work_hours?.reason === 'paused' && work_hours.resume_status === 'open')
      ))));

  const canCancelBooking = Boolean(
    canManage && ticket.booking &&
    !['dibatalkan', 'reject', 'selesai'].includes(ticket.booking.status) &&
    !isBookingPast
  );

  const { data: statusData, setData: setStatusData, patch: patchStatus, processing: processingStatus, errors: errorsStatus, reset: resetStatus } = useForm({ status: '', catatan: '' });
  const normalizedTicketPriority = ticket.priority ? normalizePriorityLabel(ticket.priority) : '';
  const { data: priorityData, setData: setPriorityData, patch: patchPriority, processing: processingPriority, errors: errorsPriority } = useForm({ priority: normalizedTicketPriority });
  const { data: assignData, setData: setAssignData, errors: errorsAssign } = useForm({ assigned_admin_id: ticket.assigned_admin_id || '' });
  const isQueued = Boolean(ticket.assignment_queued_at);
  const isWorkHoursPaused = Boolean(work_hours?.resume_status) && !isQueued;
  const hideStatusPicker = isQueued;
  const effectiveStatus = isWorkHoursPaused && work_hours?.resume_status ? work_hours.resume_status : ticket?.status;
  // SAFETY: Look up ticket transitions by status using keyof; fallback to empty array if unknown.
  const baseTransitions = (effectiveStatus ? validTransitions[effectiveStatus as keyof typeof validTransitions] : undefined) || [];

  const transitions = isWorkHoursPaused
    ? Array.from(new Set([
        ...(['open', 'on_proses', 'need_revision'].includes(String(effectiveStatus || '').toLowerCase()) ? [String(effectiveStatus)] : []),
        ...baseTransitions.filter((status) => status !== 'pending'),
      ]))
    : baseTransitions;

  const canReply = !['solve', 'selesai', 'reject', 'dibatalkan'].includes(
    String(ticket.status || '').toLowerCase()
  );

  const focusChat = () => {
    setTab('chat');
    window.setTimeout(() => {
      chatPanelRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
      chatPanelRef.current?.focus({ preventScroll: true });
    }, 0);
  };

  const resumeWork = () => {
    setResuming(true);
    router.post(route('admin.tiket.resume-work', ticket.id), {}, {
      preserveScroll: true,
      preserveState: true,
      onFinish: () => setResuming(false),
    });
  };

  const enqueueTicket = () => {
    if (enqueuing) return;

    setEnqueuing(true);
    router.post(route('admin.tiket.enqueue', ticket.id), {}, {
      preserveScroll: true,
      preserveState: true,
      onFinish: () => setEnqueuing(false),
    });
  };

  useEffect(() => {
    if (isQueued) setStatusData('status', '');
  }, [isQueued, setStatusData]);

  useEffect(() => {
    setAssignData('assigned_admin_id', ticket.assigned_admin_id || '');
  }, [ticket.assigned_admin_id]);

  useEffect(() => {
    setPriorityData('priority', normalizedTicketPriority);
  }, [normalizedTicketPriority]);

  const handlePrioritySubmit = (e: React.FormEvent) => {
    e.preventDefault();
    patchPriority(route('admin.tiket.priority', ticket.id), {
      preserveScroll: true,
    });
  };

  const handleCancelBooking = () => {
    router.patch(route('admin.tiket.cancel-booking', ticket.id), {}, {
      preserveScroll: true,
      onSuccess: () => setShowCancelBookingConfirm(false),
    });
  };

  const handleCancelTicket = () => {
    router.patch(route('admin.tiket.cancel', ticket.id), {}, {
      preserveScroll: true,
      onSuccess: () => setShowCancelTicketConfirm(false),
    });
  };

  const submitMainForm = (selectedStatus: string, autoProcessDecision?: 'yes' | 'no') => {
    if (isSubmitting) return;

    const currentAssignedId = ticket.assigned_admin_id ? String(ticket.assigned_admin_id) : '';
    const selectedAssignedId = assignData.assigned_admin_id ? String(assignData.assigned_admin_id) : '';
    const isOperatorChanged = canAssignOperator && selectedAssignedId !== '' && selectedAssignedId !== currentAssignedId;

    const currentPriority = ticket.priority || '';
    const selectedPriority = priorityData.priority || '';
    const isPriorityChanged = selectedPriority !== '' && selectedPriority !== currentPriority;

    if (!selectedStatus && !isOperatorChanged && !isPriorityChanged) {
      alert('Silakan pilih status, operator, atau prioritas yang ingin diubah terlebih dahulu.');

      return;
    }

    setIsSubmitting(true);
    const stop = () => setIsSubmitting(false);

    const afterSuccess = (next: (updatedTicket?: TicketDetailData, nextWorkHours?: WorkHoursInfo | null) => void) => (page: { props: unknown }) => {
      // SAFETY: Inertia response props carry flash messages and updated ticket payload.
      const { flash, ticket: updatedTicket, work_hours: nextWorkHours } = page.props as {
        flash?: { error?: string };
        ticket?: TicketDetailData;
        work_hours?: WorkHoursInfo | null;
      };

      if (flash?.error) {
        stop();
      } else {
        next(updatedTicket, nextWorkHours);
      }
    };

    const savePriority = () => {
      if (!isPriorityChanged) {
        stop();

        return;
      }

      router.patch(route('admin.tiket.priority', ticket.id), { priority: selectedPriority }, {
        preserveScroll: true,
        onFinish: stop,
      });
    };

    const saveAssignment = (next: (updatedTicket?: TicketDetailData, nextWorkHours?: WorkHoursInfo | null) => void) => {
      const payload = autoProcessDecision
        ? { assigned_admin_id: selectedAssignedId, auto_process_decision: autoProcessDecision }
        : { assigned_admin_id: selectedAssignedId };

      router.patch(route('admin.tiket.assign', ticket.id), payload, {
        preserveScroll: true,
        onSuccess: afterSuccess(next),
        onError: stop,
      });
    };

    const saveStatus = (next: () => void, overrideStatus?: string) => {
      const onSuccess = afterSuccess(() => {
        resetStatus();
        next();
      });

      if (overrideStatus) {
        const payload = autoProcessDecision === 'yes'
          ? { ...statusData, status: overrideStatus, from_assign_prompt: true }
          : { ...statusData, status: overrideStatus };

        router.patch(route('admin.tiket.status', ticket.id), payload, {
          preserveScroll: true,
          onSuccess,
          onError: stop,
        });

        return;
      }

      patchStatus(route('admin.tiket.status', ticket.id), {
        preserveScroll: true,
        onSuccess,
        onError: stop,
      });
    };

    if (selectedStatus === 'on_proses' && isOperatorChanged) {
      saveAssignment((updatedTicket, nextWorkHours) => {
        if (!updatedTicket) {
          stop();
        } else if (updatedTicket.assignment_queued_at && (nextWorkHours?.is_open ?? true)) {
          setStatusData('status', '');
          savePriority();
        } else {
          saveStatus(savePriority, selectedStatus);
        }
      });
    } else if (selectedStatus) {
      saveStatus(() => isOperatorChanged ? saveAssignment(savePriority) : savePriority());
    } else if (isOperatorChanged) {
      saveAssignment(savePriority);
    } else {
      savePriority();
    }
  };

  const handleMainSubmit = (e: React.FormEvent) => {
    e.preventDefault();

    const currentAssignedId = ticket.assigned_admin_id ? String(ticket.assigned_admin_id) : '';
    const selectedAssignedId = assignData.assigned_admin_id ? String(assignData.assigned_admin_id) : '';
    const isOperatorChanged = canAssignOperator && selectedAssignedId !== '' && selectedAssignedId !== currentAssignedId;
    const selectedStatus = isQueued ? '' : statusData.status;
    const isOpenTicket = String(ticket.status || '').toLowerCase() === 'open';

    if (isOperatorChanged && !selectedStatus && !isQueued && isOpenTicket && transitions.includes('on_proses')) {
      setConfirmProcessOnAssignOpen(true);

      return;
    }

    submitMainForm(selectedStatus);
  };

  const handleConfirmProcessOnAssign = (shouldProcess: boolean) => {
    setConfirmProcessOnAssignOpen(false);
    submitMainForm(shouldProcess ? 'on_proses' : '', shouldProcess ? 'yes' : 'no');
  };

  const selectedOperator = operators?.find((op) => String(op.id) === String(assignData.assigned_admin_id));
  const selectedOperatorName = selectedOperator?.name || selectedOperator?.username || '';

 const renderFormValue = (field: FormField) =>
   renderSubmissionFieldValue(field, {
     formData: ticket.form_data,
     attachments: ticket.attachments,
     viewRoute: 'admin.tiket.view',
     downloadRoute: 'admin.tiket.download',
     previewRoute: 'admin.tiket.preview',
   });

 const renderOperatorAssignmentField = (optionalLabel: boolean) => (
   <div className="space-y-2">
     <label className="text-sm font-medium">
       Tugaskan ke Operator {optionalLabel && <span className="text-xs text-slate-400 font-normal">(Opsional)</span>}
     </label>
     <select
       className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm"
       value={assignData.assigned_admin_id}
       onChange={e => setAssignData('assigned_admin_id', e.target.value)}
     >
       <option value="">-- Pilih Operator --</option>
       {operators?.map((op) => (
         <option key={op.id} value={op.id}>{op.name || op.username}</option>
       ))}
     </select>
     {(errorsAssign.assigned_admin_id || pageErrors?.assigned_admin_id) && (
       <p className="text-red-500 text-sm">{errorsAssign.assigned_admin_id || pageErrors?.assigned_admin_id}</p>
     )}
     {ticket.assigned_admin && (
       <p className="flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
         <span>Saat ini ditugaskan ke:</span>
         <span className="font-semibold text-slate-700">{ticket.assigned_admin.name || ticket.assigned_admin.username}</span>
         {isAssignedToMe && (
           <span className="inline-flex items-center gap-1 rounded-full border border-indigo-200 bg-indigo-100 px-2 py-0.5 text-[11px] font-semibold text-indigo-700">
             Saya
           </span>
         )}
       </p>
     )}
   </div>
 );

  const chatReplyCount = useMemo(
    () => liveLogs.filter((l) => String(l.aksi || '').toLowerCase() === 'balasan').length,
    [liveLogs]
  );

  const systemLogCount = useMemo(
    () => liveLogs.filter((l) => String(l.aksi || '').toLowerCase() !== 'balasan').length,
    [liveLogs]
  );

  return (
    <AdminLayout title={`Detail Tiket #TKT-${formatTicketId(ticket.id)}`}>
     <Head title={`Tiket #TKT-${formatTicketId(ticket.id)}`} />

     <div className="flex flex-wrap items-center gap-3 mb-6">
       <Button type="button" variant="outline" size="sm" onClick={handleBack}>
         <ArrowLeft className="w-4 h-4 mr-1" /> Kembali
       </Button>
       <div className="flex min-w-0 flex-wrap items-center gap-2">
         <h1 className="text-xl sm:text-2xl font-bold whitespace-nowrap">#TKT-{formatTicketId(ticket.id)}</h1>
         <StatusBadge status={ticket.status} />
         {isAssignedToMe && (
           <span className="inline-flex items-center gap-1 rounded-full border border-indigo-200 bg-indigo-100 px-2.5 py-0.5 text-xs font-semibold text-indigo-700">
             <UserCheck className="h-3.5 w-3.5" />
             Ditugaskan ke Saya
           </span>
         )}
         {(ticket.edit_histories?.length ?? 0) > 0 && (
           <span className="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">Diedit Admin</span>
         )}
       </div>
       <div className="sm:ml-auto flex flex-wrap items-center gap-2">
         <Button
           type="button"
           variant="outline"
           size="sm"
           onClick={() => openSubmissionReader(null)}
           className="border-sky-200 bg-sky-50/70 text-sky-800 hover:bg-sky-100"
         >
           <Maximize2 className="w-3.5 h-3.5 mr-1.5" /> Baca Data Pengajuan
         </Button>
         {showCsat && (
           <CsatDialog
             ticketId={ticket.id}
             storeUrl={route('admin.tiket.csat.store', ticket.id)}
             existingRating={ticket.csat?.rating}
             existingKomentar={ticket.csat?.komentar}
           />
         )}
         {canEditForm && (
           <Button variant="outline" size="sm" onClick={() => setEditFormOpen(true)}>
             <Edit2 className="w-4 h-4 mr-1" /> Edit Formulir
           </Button>
         )}
         {canCancelTicket && isCreator && (
           <Button type="button" variant="destructive" size="sm" onClick={() => setShowCancelTicketConfirm(true)}>
             <XCircle className="w-4 h-4 mr-1" /> Batalkan Tiket
           </Button>
         )}
       </div>
     </div>

     {!canManage && (
       <p className="mb-6 rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm text-slate-700">
         Anda dapat melihat tiket ini. Pengelolaan tetap dilakukan oleh tim penangan.
       </p>
     )}

     {canManage && work_hours && (
       <div className="mb-6">
         <TicketWorkHoursNotice
           workHours={work_hours}
           isAdmin
           onContact={focusChat}
           onResume={resumeWork}
           resumeProcessing={resuming}
         />
       </div>
     )}

     <div className="mb-6">
       <TicketEditHistory histories={ticket.edit_histories} />
     </div>

     <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
       <div className="lg:col-span-2 space-y-6">
        <Tabs value={tab} onValueChange={setTab} className="w-full space-y-6">
          <TabsList className={`grid ${canManage ? 'grid-cols-4' : 'grid-cols-3'} w-full max-w-xl bg-zinc-100 p-1 rounded-xl mb-6`}>
            {canManage && (
              <TabsTrigger value="chat" className="text-xs font-semibold gap-1.5 rounded-lg data-[state=active]:bg-white data-[state=active]:text-sky-700 shadow-2xs">
                <MessageSquare className="h-3.5 w-3.5 text-sky-600" />
                <span>Pesan Tiket</span>
                {chatReplyCount > 0 && (
                  <span className="rounded-full bg-sky-100 px-1.5 py-0.5 text-[10px] font-bold leading-none text-sky-700">
                    {chatReplyCount}
                  </span>
                )}
              </TabsTrigger>
            )}
            <TabsTrigger value="informasi" className="text-xs font-semibold gap-1.5 rounded-lg data-[state=active]:bg-white shadow-2xs">
              <Info className="h-3.5 w-3.5" />
              <span>Informasi</span>
            </TabsTrigger>
            <TabsTrigger value="timeline" className="text-xs font-semibold gap-1.5 rounded-lg data-[state=active]:bg-white shadow-2xs">
              <Clock className="h-3.5 w-3.5" />
              <span>Riwayat</span>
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

          {/* TAB 0: CHAT & DISKUSI INTERAKTIF */}
          {canManage && <TabsContent value="chat" id="chat-tiket" className="space-y-6 mt-0" ref={chatPanelRef} tabIndex={-1}>
            <TicketChatBox
              ticket={ticketWithLiveLogs}
              isAdmin={true}
              currentAdminId={auth?.admin?.id ?? null}
              replyRoute="admin.tiket.reply"
              editReplyRoute="admin.tiket.reply.update"
              downloadRoute="admin.tiket.download"
              viewRoute="admin.tiket.view"
              previewRoute="admin.tiket.preview"
              canReply={canReply}
              chatUrl={`/admin/chat?ticket_id=${ticket.id}`}
              managedRealtime
              onLogEdited={applyEditedLog}
            />
          </TabsContent>}

           {/* TAB 1: INFORMASI */}
           <TabsContent value="informasi" className="mt-0">
             <div className="grid grid-cols-1 xl:grid-cols-3 gap-6">
               <Card
                 className="min-w-0 self-start overflow-visible xl:col-span-2 transition-colors hover:border-sky-300"
                 onClick={(e) => {
                   if (!shouldIgnoreSubmissionClick(e.target)) {
                     openSubmissionReader(null);
                   }
                 }}
               >
                 <CardHeader className="flex flex-row items-center justify-between gap-3 space-y-0">
                   <div className="space-y-0.5">
                     <CardTitle className="text-sm">Data Pengajuan</CardTitle>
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
                 <CardContent className="space-y-4">
                   <div>
                     <h2 className="text-lg sm:text-xl font-semibold text-slate-900 break-words">
                       {ticket.sub_unit?.nama_layanan || 'Layanan tidak tercatat'}
                     </h2>
                     <p className="mt-1 text-sm text-slate-500 break-words">
                       {ticket.unit?.nama_unit || '-'}
                     </p>
                   </div>

                   <dl className="border-b border-slate-100 pb-4">
                     <div className="flex flex-wrap items-baseline gap-x-4 gap-y-1">
                       <dt className="text-sm text-slate-500">Tanggal Pengajuan</dt>
                       <dd className="text-sm font-medium text-slate-900 break-words">
                         {formatDateId(ticket.created_at)}
                       </dd>
                     </div>
                   </dl>

                   {!formFields || formFields.length === 0 ? (
                     <p className="rounded-xl border border-dashed border-slate-200 bg-slate-50/60 p-6 text-sm text-slate-500">
                       Tidak ada data formulir pada tiket ini.
                     </p>
                   ) : (
                     <dl className="divide-y divide-slate-100">
                       {formFields.map((field) => (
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
                           className="group -mx-2 grid cursor-pointer grid-cols-1 gap-1 rounded-lg px-2 py-3 transition-colors hover:bg-sky-50/60 focus-visible:outline-2 focus-visible:outline-sky-600 sm:grid-cols-[minmax(0,12rem)_1fr] sm:gap-6"
                         >
                           <dt className="flex items-start justify-between gap-2 text-sm text-slate-500 break-words">
                             <span>{field.label}</span>
                           </dt>
                           <dd className="flex min-w-0 items-start justify-between gap-3 text-base font-medium text-slate-900 break-words whitespace-pre-wrap [&_button>span.truncate]:overflow-visible [&_button>span.truncate]:whitespace-normal">
                             <div className="min-w-0 flex-1">{renderFormValue(field)}</div>
                             <Maximize2 className="mt-1 h-3.5 w-3.5 shrink-0 text-slate-300 opacity-0 transition-opacity group-hover:text-sky-600 group-hover:opacity-100" />
                           </dd>
                         </div>
                       ))}
                     </dl>
                   )}
                 </CardContent>
               </Card>

               <Card className="min-w-0 self-start overflow-visible">
                 <CardHeader><CardTitle className="text-sm">Data Pengaju</CardTitle></CardHeader>
                 <CardContent>
                   <dl className="divide-y divide-slate-100">
                     <div className="py-2.5 first:pt-0 last:pb-0">
                       <dt className="text-xs font-medium text-slate-500">Nama</dt>
                       <dd className="text-base font-semibold text-slate-900 break-words">
                         {ticket.user ? (ticket.user.username || '-') : (ticket.created_by_admin ? `${ticket.created_by_admin.name || ticket.created_by_admin.username} (Admin)` : '-')}
                       </dd>
                     </div>
                     <div className="py-2.5 first:pt-0 last:pb-0">
                       <dt className="text-xs font-medium text-slate-500">Email</dt>
                       <dd className="text-sm font-semibold text-slate-900 break-words">
                         {(ticket.user ? ticket.user.email : ticket.created_by_admin?.email) || '-'}
                       </dd>
                     </div>
                     <div className="py-2.5 first:pt-0 last:pb-0">
                       <dt className="text-xs font-medium text-slate-500">No. WA</dt>
                       <dd className="text-sm font-semibold text-slate-900 break-words">
                         {(ticket.user ? ticket.user.no_wa : ticket.created_by_admin?.no_wa) || '-'}
                       </dd>
                     </div>
                     <div className="py-2.5 first:pt-0 last:pb-0">
                       <dt className="text-xs font-medium text-slate-500">Divisi</dt>
                       <dd className="text-sm font-semibold text-slate-900 break-words">
                         {ticket.org_divisi?.nama_divisi || '-'}
                       </dd>
                     </div>
                     <div className="py-2.5 first:pt-0 last:pb-0">
                       <dt className="text-xs font-medium text-slate-500">Unit Organisasi</dt>
                       <dd className="text-sm font-semibold text-slate-900 break-words">
                         {ticket.org_unit?.nama_unit_organisasi || '-'}
                       </dd>
                     </div>
                     <div className="py-2.5 first:pt-0 last:pb-0">
                       <dt className="text-xs font-medium text-slate-500">Jabatan</dt>
                       <dd className="text-sm font-semibold text-slate-900 break-words">
                         {ticket.jabatan?.nama_jabatan || '-'}
                       </dd>
                     </div>
                   </dl>
                 </CardContent>
               </Card>
             </div>
           </TabsContent>

           {/* TAB 2: TIMELINE */}
           <TabsContent value="timeline" className="space-y-6 mt-0">
             <Card>
               <CardHeader><CardTitle className="flex items-center gap-2"><FileText className="w-5 h-5" /> Timeline</CardTitle></CardHeader>
               <CardContent>
                {liveLogs.length > 0 ? (
                  <TicketTimeline logs={liveLogs} downloadRoute="admin.tiket.download" excludeChatReplies />
                ) : (
                   <p className="text-xs text-slate-500">Belum ada aktivitas timeline.</p>
                 )}
               </CardContent>
            </Card>

          </TabsContent>

           {/* TAB 3: LAMPIRAN */}
           <TabsContent value="lampiran" className="space-y-6 mt-0">
             <Card>
               <CardHeader><CardTitle className="flex items-center gap-2"><Paperclip className="w-5 h-5" /> Daftar Lampiran Tiket</CardTitle></CardHeader>
               <CardContent>
                {ticket.attachments && ticket.attachments.length > 0 ? (
                  <TicketAttachmentList attachments={ticket.attachments} downloadRoute="admin.tiket.download" grouped={true} />
                ) : (
                   <p className="text-xs text-slate-500">Tidak ada lampiran file pada tiket ini.</p>
                 )}
               </CardContent>
             </Card>
           </TabsContent>
         </Tabs>
       </div>

       <div className="space-y-6">
              {ticket.booking && (
                <Card className="border-blue-200 bg-blue-50/20">
                  <CardHeader className="pb-3">
                    <CardTitle className="text-base flex items-center justify-between">
                      <span className="flex items-center gap-2">
                        <Clock className="w-4 h-4 text-blue-600" /> {bookingServiceTitle}
                      </span>
                      <span className={`text-xs px-2.5 py-0.5 rounded-full font-bold uppercase ${
                        ['dibatalkan', 'reject'].includes(ticket.booking.status) ? 'bg-red-100 text-red-700' :
                        ticket.booking.status === 'selesai' ? 'bg-slate-100 text-slate-700' :
                        'bg-emerald-100 text-emerald-700'
                      }`}>
                        {bookingSummary?.status_label || ticket.booking.status}
                      </span>
                    </CardTitle>
                  </CardHeader>
                  <CardContent className="space-y-3 text-sm">
                    <div>
                      <span className="text-xs text-slate-500">Aset:</span>
                      <p className="font-semibold text-slate-800">{ticket.booking.nama_aset} ({ticket.booking.tipe})</p>
                    </div>
                    <div>
                      <span className="text-xs text-slate-500">Jadwal Penggunaan:</span>
                      <p className="text-xs font-medium text-slate-700">
                        {bookingSummary?.waktu || `${formatDateId(ticket.booking.tanggal_mulai)} s/d ${formatDateId(ticket.booking.tanggal_selesai)}`}
                      </p>
                    </div>

                    <BookingConfirmationSection
                      bookingSummary={bookingSummary}
                      confirmPostUrl={route('admin.tiket.konfirmasi-booking', ticket.id)}
                      assetName={ticket.booking.nama_aset}
                      compact
                    />

                    {canFinishBookingEarly && (
                      <div className="pt-2 border-t border-blue-100">
                        <Button
                          type="button"
                          size="sm"
                          className="w-full text-xs bg-emerald-600 hover:bg-emerald-700 text-white flex items-center justify-center gap-1.5"
                          onClick={() => setShowFinishBookingConfirm(true)}
                        >
                          <CheckCircle2 className="w-3.5 h-3.5" /> Selesaikan Pemakaian Ruangan
                        </Button>
                      </div>
                    )}

                    {canCancelBooking && (
                      <div className="pt-2 border-t border-blue-100">
                        <Button
                          type="button"
                          variant="destructive"
                          size="sm"
                          className="w-full text-xs flex items-center justify-center gap-1.5"
                          onClick={() => setShowCancelBookingConfirm(true)}
                        >
                          <XCircle className="w-3.5 h-3.5" /> Batalkan {bookingServiceTitle}
                        </Button>
                      </div>
                    )}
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
                  router.post(route('admin.tiket.selesaikan-booking', ticket.id), {}, { preserveScroll: true });
                }}
              />

              <ConfirmDialog
                open={showCancelBookingConfirm}
                onOpenChange={setShowCancelBookingConfirm}
                title={isCreator ? `Batalkan ${bookingServiceTitle}?` : `Tolak ${bookingServiceTitle}?`}
                message={
                  isCreator
                    ? `${bookingServiceTitle} ini akan dibatalkan seketika dan aset akan langsung berstatus 'Tersedia' di Live Monitor. Yakin ingin membatalkan?`
                    : `Karena Anda bukan pembuat tiket, ${bookingServiceTitle} ini akan berstatus 'Ditolak' dan aset langsung berstatus 'Tersedia' di Live Monitor. Lanjutkan?`
                }
                confirmText={isCreator ? 'Ya, Batalkan Booking' : 'Ya, Tolak Booking'}
                cancelText="Tutup"
                onConfirm={handleCancelBooking}
              />

              {canCancelTicket && !isCreator && (
                <Button
                  type="button"
                  variant="destructive"
                  className="w-full flex items-center justify-center gap-1.5"
                  onClick={() => setShowCancelTicketConfirm(true)}
                >
                  <XCircle className="w-4 h-4" /> Tolak / Batalkan Tiket
                </Button>
              )}

              {canCancelTicket && (
                <ConfirmDialog
                  open={showCancelTicketConfirm}
                  onOpenChange={setShowCancelTicketConfirm}
                  title={isCreator ? 'Batalkan Tiket?' : 'Tolak Tiket?'}
                  message={
                    isCreator
                      ? (ticket.booking
                        ? `Tiket beserta jadwal ${bookingServiceTitle} akan dibatalkan dan aset akan kembali tersedia di Live Monitor. Yakin ingin membatalkan?`
                        : 'Tiket yang dibatalkan tidak dapat diproses lagi oleh tim penangan. Yakin ingin membatalkan?')
                      : 'Karena Anda bukan pembuat tiket ini, membatalkan akan mengubah status tiket menjadi Ditolak. Yakin ingin melanjutkan?'
                  }
                  confirmText={isCreator ? 'Ya, Batalkan Tiket' : 'Ya, Tolak Tiket'}
                  cancelText="Tutup"
                  onConfirm={handleCancelTicket}
                />
              )}

              {Boolean(isEquipmentLoan || ticket.sub_unit?.wajib_kembali) && (
                <EquipmentLoanCard
                  ticket={ticket}
                  loanSummary={loanSummary}
                  loanAttachments={loanAttachments}
                  downloadRoute="admin.tiket.download"
                  canManage={Boolean(canManageEquipmentLoan ?? false)}
                  canReportReturn={Boolean(canReportEquipmentReturn)}
                  reportReturnRoute="admin.tiket.lapor-kembali-alat"
                />
              )}

              {canManage && (
              <Card>
                <CardHeader>
                  <CardTitle>Aksi Tiket</CardTitle>
                </CardHeader>
                <CardContent className="space-y-5">
                  {canManage && ticket.status === 'pending' && !isQueued && !isWorkHoursPaused && Boolean(ticket.assigned_admin_id) && (
                    <div className="rounded-lg border border-amber-200 bg-amber-50 p-3 space-y-2">
                      <p className="text-xs text-amber-900">
                        Tiket ini berstatus tertunda dan belum berada dalam antrean petugas. Masukkan ke antrean agar otomatis diproses saat giliran tiba.
                      </p>
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={enqueuing}
                        className="w-full border-amber-300 bg-white text-amber-800 hover:bg-amber-100"
                        onClick={enqueueTicket}
                      >
                        {enqueuing ? 'Memasukkan ke Antrean...' : 'Masuk Antrean Petugas'}
                      </Button>
                    </div>
                  )}

                  {canActivateFromQueue && isQueued && Boolean(ticket.assigned_admin_id) && (
                    <div className="rounded-lg border border-blue-200 bg-blue-50 p-3 space-y-2">
                      <p className="text-xs text-blue-900">
                        Tiket ini sedang berada dalam antrean petugas. Aktifkan sekarang untuk memprioritaskan dan menjeda sementara tiket aktif petugas ke antrean terdepan.
                      </p>
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={swapping}
                        className="w-full border-blue-300 bg-white text-blue-700 hover:bg-blue-100"
                        onClick={() => setSwapDialogOpen(true)}
                      >
                        <Play className="mr-1.5 h-3.5 w-3.5" />
                        {swapping ? 'Memproses...' : 'Kerjakan Sekarang (Tukar Tiket Aktif)'}
                      </Button>
                    </div>
                  )}

                  <form onSubmit={handleMainSubmit} className="space-y-4">
                    <div className="space-y-2">
                      <span className="text-sm text-slate-500">Status Saat Ini:</span>
                      <div><StatusBadge status={ticket.status} /></div>
                    </div>

                    {ticket.assigned_admin && !canAssignOperator && (
                      <div className="space-y-1">
                        <span className="text-sm text-slate-500">Ditugaskan ke:</span>
                        <div className="flex flex-wrap items-center gap-1.5">
                          <span className="text-sm font-semibold text-slate-800">
                            {ticket.assigned_admin.name || ticket.assigned_admin.username}
                          </span>
                          {isAssignedToMe && (
                            <span className="inline-flex items-center gap-1 rounded-full border border-indigo-200 bg-indigo-100 px-2 py-0.5 text-[11px] font-semibold text-indigo-700">
                              <UserCheck className="h-3 w-3" />
                              Saya
                            </span>
                          )}
                        </div>
                      </div>
                    )}

                    {transitions.length > 0 ? (
                      <>
                        {!hideStatusPicker && (
                          <div className="space-y-2">
                            <label className="text-sm font-medium">Ubah Status</label>
                            <select
                              className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm"
                              value={statusData.status}
                              disabled={isQueued}
                              onChange={e => setStatusData('status', e.target.value)}
                            >
                              <option value="">Pilih status baru (opsional jika hanya tugaskan operator)</option>
                              {transitions.map((s: string) => (
                                <option key={s} value={s}>
                                  {
                                    // SAFETY: Look up human status label by status code using keyof; fallback to raw status code.
                                    statusLabels[s as keyof typeof statusLabels] || s
                                  }
                                </option>
                              ))}
                            </select>
                            {(errorsStatus.status || pageErrors?.status) && (
                              <p className="text-red-500 text-sm">{errorsStatus.status || pageErrors?.status}</p>
                            )}
                          </div>
                        )}

                        {canAssignOperator && renderOperatorAssignmentField(true)}

                        <div className="space-y-2">
                          <label className="text-sm font-medium">
                            Catatan Admin <span className="text-slate-400 font-normal">(Opsional)</span>
                          </label>
                          <textarea
                            className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm min-h-[90px]"
                            value={statusData.catatan}
                            onChange={e => setStatusData('catatan', e.target.value)}
                            placeholder="Catatan admin (opsional)..."
                          />
                          {(errorsStatus.catatan || pageErrors?.catatan) && (
                            <p className="text-red-500 text-sm">{errorsStatus.catatan || pageErrors?.catatan}</p>
                          )}
                          <p className="text-xs text-slate-500">
                            Lampiran tambahan dikirim melalui tab Pesan.
                          </p>
                        </div>

                        <Button type="submit" className="w-full" disabled={isSubmitting || processingStatus}>
                          {isSubmitting || processingStatus ? 'Menyimpan...' : 'Simpan'}
                        </Button>
                      </>
                    ) : (
                      <>
                        <p className="text-sm text-slate-500">Tidak ada transisi status yang tersedia.</p>
                        {canAssignOperator && (
                          <div className="space-y-3">
                            {renderOperatorAssignmentField(false)}
                            <Button type="submit" className="w-full" disabled={isSubmitting}>
                              {isSubmitting ? 'Menyimpan...' : 'Simpan Penugasan'}
                            </Button>
                          </div>
                        )}
                      </>
                    )}
                  </form>

                  {/* Divider & SLA Priority Section */}
                  <div className="pt-4 border-t border-slate-200">
                    <form onSubmit={handlePrioritySubmit} className="space-y-3">
                      <div className="space-y-2">
                        <label className="text-sm font-medium">Prioritas SLA</label>
                        <select
                          className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm"
                          value={priorityData.priority}
                          onChange={e => setPriorityData('priority', e.target.value)}
                        >
                          <option value="">Pilih Prioritas (Default: Sedang)</option>
                          <option value="Rendah">Rendah</option>
                          <option value="Sedang">Sedang</option>
                          <option value="Tinggi">Tinggi</option>
                          <option value="Urgen">Urgen</option>
                        </select>
                        {errorsPriority.priority && <p className="text-red-500 text-sm">{errorsPriority.priority}</p>}
                      </div>
                      <Button
                        type="submit"
                        variant="secondary"
                        className="w-full"
                        disabled={processingPriority || isSubmitting}
                      >
                        {processingPriority ? 'Menyimpan...' : 'Set Prioritas'}
                      </Button>
                    </form>
                  </div>
                </CardContent>
              </Card>
              )}

             {/* SLA Tracking Card */}
             {ticket.sla_tracking && (
               <Card>
                 <CardHeader>
                   <CardTitle className="flex items-center gap-2">
                     <Shield className="w-5 h-5" /> Status SLA
                   </CardTitle>
                 </CardHeader>
                 <CardContent className="space-y-4">
                   <div className="flex items-center justify-between">
                     <span className="text-sm text-slate-500">Prioritas Saat Ini</span>
                     <span className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold ${
                       normalizedTicketPriority === 'Urgen' ? 'bg-red-100 text-red-700' :
                       normalizedTicketPriority === 'Tinggi' ? 'bg-orange-100 text-orange-700' :
                       normalizedTicketPriority === 'Sedang' ? 'bg-yellow-100 text-yellow-700' :
                       'bg-green-100 text-green-700'
                     }`}>
                       <AlertTriangle className="w-3 h-3" />
                       {normalizedTicketPriority || 'Belum Diset'}
                     </span>
                   </div>

                   <div className="space-y-1">
                     <div className="flex items-center justify-between">
                       <span className="text-sm text-slate-500">SLA Respon</span>
                       {ticket.sla_tracking.is_response_breached || (
                         ticket.sla_tracking.responded_at && ticket.sla_tracking.sla_response_deadline
                         && Date.parse(ticket.sla_tracking.responded_at) > Date.parse(ticket.sla_tracking.sla_response_deadline)
                       ) ? (
                         <span className="inline-flex items-center gap-1 text-xs text-red-600 font-medium">
                           <XCircle className="w-3 h-3" /> Terlanggar
                         </span>
                       ) : ticket.sla_tracking.responded_at ? (
                         <span className="inline-flex items-center gap-1 text-xs text-green-600 font-medium">
                           <CheckCircle2 className="w-3 h-3" /> Tercapai
                         </span>
                       ) : slaPaused ? (
                         ticket.status === 'pending' ? (
                           <span className="inline-flex items-center gap-1 text-xs text-slate-600 font-medium">
                             <PauseCircle className="w-3 h-3" /> Menunggu
                           </span>
                         ) : (
                           <span className="inline-flex items-center gap-1 text-xs text-amber-700 font-medium">
                             <PauseCircle className="w-3 h-3" /> Dijeda
                           </span>
                         )
                       ) : !ticket.sla_tracking.sla_response_deadline ? (
                         <span className="inline-flex items-center gap-1 text-xs text-slate-500 font-medium">
                           <Clock className="w-3 h-3" /> Belum Dimulai
                         </span>
                       ) : slaNow > Date.parse(ticket.sla_tracking.sla_response_deadline) ? (
                         <span className="inline-flex items-center gap-1 text-xs text-red-600 font-medium">
                           <XCircle className="w-3 h-3" /> Terlanggar
                         </span>
                       ) : (
                         <span className="inline-flex items-center gap-1 text-xs text-blue-600 font-medium">
                           <Timer className="w-3 h-3" /> Berjalan
                         </span>
                       )}
                     </div>
                     {ticket.sla_tracking.sla_response_deadline ? (
                       <p className="text-xs text-slate-400">
                         Deadline: {formatDateId(ticket.sla_tracking.sla_response_deadline)}
                       </p>
                     ) : (
                       <p className="text-xs text-slate-400">
                         SLA akan dimulai saat status diubah ke Proses
                       </p>
                     )}
                     {ticket.sla_tracking.responded_at && (
                       <div className="text-xs mt-1 text-slate-500">
                         Direspon: {formatDateId(ticket.sla_tracking.responded_at)}
                       </div>
                     )}
                   </div>

                   <div className="space-y-1">
                     <div className="flex items-center justify-between">
                       <span className="text-sm text-slate-500">SLA Penyelesaian</span>
                       {ticket.sla_tracking.is_resolution_breached || (
                         ticket.sla_tracking.resolved_at && ticket.sla_tracking.sla_resolution_deadline
                         && Date.parse(ticket.sla_tracking.resolved_at) > Date.parse(ticket.sla_tracking.sla_resolution_deadline)
                       ) ? (
                         <span className="inline-flex items-center gap-1 text-xs text-red-600 font-medium">
                           <XCircle className="w-3 h-3" /> Terlanggar
                         </span>
                       ) : ticket.sla_tracking.resolved_at ? (
                         <span className="inline-flex items-center gap-1 text-xs text-green-600 font-medium">
                           <CheckCircle2 className="w-3 h-3" /> Tercapai
                         </span>
                       ) : slaPaused ? (
                         ticket.status === 'pending' ? (
                           <span className="inline-flex items-center gap-1 text-xs text-slate-600 font-medium">
                             <PauseCircle className="w-3 h-3" /> Menunggu
                           </span>
                         ) : (
                           <span className="inline-flex items-center gap-1 text-xs text-amber-700 font-medium">
                             <PauseCircle className="w-3 h-3" /> Dijeda
                           </span>
                         )
                       ) : resolutionNotStarted || !ticket.sla_tracking.sla_resolution_deadline ? (
                         <span className="inline-flex items-center gap-1 text-xs text-slate-500 font-medium">
                           <Clock className="w-3 h-3" /> Belum Dimulai
                         </span>
                       ) : slaNow > Date.parse(ticket.sla_tracking.sla_resolution_deadline) ? (
                         <span className="inline-flex items-center gap-1 text-xs text-red-600 font-medium">
                           <XCircle className="w-3 h-3" /> Terlanggar
                         </span>
                       ) : (
                         <span className="inline-flex items-center gap-1 text-xs text-blue-600 font-medium">
                           <Timer className="w-3 h-3" /> Berjalan
                         </span>
                       )}
                     </div>
                     {resolutionNotStarted && !ticket.sla_tracking.resolved_at ? (
                       <p className="text-xs text-slate-400">
                         Mulai: {formatDateId(resolutionStartsAt)}
                       </p>
                     ) : ticket.sla_tracking.sla_resolution_deadline ? (
                       <p className="text-xs text-slate-400">
                         Deadline: {formatDateId(ticket.sla_tracking.sla_resolution_deadline)}
                       </p>
                     ) : (
                       <p className="text-xs text-slate-400">
                         SLA akan dimulai saat status diubah ke Proses
                       </p>
                     )}
                     {ticket.sla_tracking.resolved_at && (
                       <div className="text-xs mt-1 text-slate-500">
                         Diselesaikan: {formatDateId(ticket.sla_tracking.resolved_at)}
                       </div>
                     )}
                   </div>

                   {ticket.sla_tracking.paused_at && (
                     <div className="flex items-center gap-2 p-2 bg-amber-50 rounded-md border border-amber-200">
                       <PauseCircle className="w-4 h-4 text-amber-600" />
                       <span className="text-xs text-amber-700 font-medium">SLA sedang di-pause</span>
                     </div>
                   )}

                   {ticket.sla_tracking.total_paused_minutes > 0 && (
                     <div className="text-xs text-slate-400">
                       Total waktu di-pause: {ticket.sla_tracking.total_paused_minutes} menit
                     </div>
                   )}
                 </CardContent>
               </Card>
             )}
       </div>
     </div>
     
     {canEditForm && editFormOpen && (
       <EditTicketFormDialog
         open={editFormOpen}
         onOpenChange={setEditFormOpen}
         ticket={ticket}
         formFields={formFields || []}
       />
     )}

     <SubmissionDataReaderDialog
       open={readerOpen}
       onOpenChange={setReaderOpen}
       ticket={ticket}
       formFields={formFields || []}
       viewRoute="admin.tiket.view"
       downloadRoute="admin.tiket.download"
       previewRoute="admin.tiket.preview"
       focusedFieldId={readerFieldId}
       showRequesterMeta
     />

     <ConfirmDialog
       open={swapDialogOpen}
       variant="default"
       onOpenChange={(open) => {
         if (!open && !swapping) setSwapDialogOpen(false);
       }}
       title="Kerjakan Tiket Ini Sekarang?"
       message={`Tiket yang sedang dikerjakan petugas akan dijeda sementara ke antrean terdepan, dan tiket #TKT-${formatTicketId(ticket.id)} akan langsung menjadi tiket aktif. Lanjutkan?`}
       confirmText={swapping ? 'Memproses...' : 'Ya, Kerjakan Sekarang'}
       cancelText="Batal"
       onConfirm={() => {
         if (swapping) return;

         setSwapping(true);
         router.post(route('admin.tiket.activate-from-queue', ticket.id), {}, {
           preserveScroll: true,
           preserveState: true,
           onSuccess: () => setSwapDialogOpen(false),
           onFinish: () => setSwapping(false),
         });
       }}
     />

     <Dialog open={confirmProcessOnAssignOpen} onOpenChange={setConfirmProcessOnAssignOpen}>
       <DialogContent className="sm:max-w-sm">
         <DialogHeader>
           <DialogTitle>Langsung jadi Proses?</DialogTitle>
           <DialogDescription className="pt-1">
             {selectedOperatorName
               ? `Operator ${selectedOperatorName} akan ditugaskan ke tiket ini. Apakah status tiket langsung diubah menjadi Diproses?`
               : 'Operator akan ditugaskan ke tiket ini. Apakah status tiket langsung diubah menjadi Diproses?'}
             {' '}Jika operator masih menangani tiket lain, tiket akan masuk antrean.
           </DialogDescription>
         </DialogHeader>
         <DialogFooter>
           <Button type="button" variant="outline" onClick={() => handleConfirmProcessOnAssign(false)}>
             Tidak
           </Button>
           <Button type="button" onClick={() => handleConfirmProcessOnAssign(true)}>
             Ya
           </Button>
         </DialogFooter>
       </DialogContent>
     </Dialog>
   </AdminLayout>
 );
}
