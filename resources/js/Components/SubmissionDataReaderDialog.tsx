import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  Check,
  Copy,
  Eye,
  FileText,
  Filter,
  Search,
  X,
} from 'lucide-react';
import { AttachmentViewer } from '@/Components/AttachmentViewer';
import { StatusBadge } from '@/Components/StatusBadge';
import { Button } from '@/Components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from '@/Components/ui/dialog';
import { type Attachment } from '@/Components/TicketAttachmentList';
import { formatDateId, formatTicketId } from '@/lib/utils';
import type { FormField, FormFieldValue } from '@/types';

type TextScale = 'normal' | 'large' | 'xlarge';

const SCALE_STORAGE_KEY = 'haloapu:submission_reader_scale';

const SCALE_ORDER: TextScale[] = ['normal', 'large', 'xlarge'];

const SCALE_LABELS: Record<TextScale, string> = {
  normal: 'Normal',
  large: 'Besar',
  xlarge: 'Ekstra',
};

const VALUE_TEXT_CLASSES: Record<TextScale, string> = {
  normal: 'text-base leading-relaxed',
  large: 'text-lg leading-relaxed',
  xlarge: 'text-xl leading-relaxed',
};

const LABEL_TEXT_CLASSES: Record<TextScale, string> = {
  normal: 'text-xs',
  large: 'text-sm',
  xlarge: 'text-sm',
};

export interface SubmissionTicketSummary {
  id: number;
  status: string;
  created_at?: string | null;
  form_data?: Record<string, FormFieldValue>;
  unit?: { nama_unit?: string } | null;
  sub_unit?: { nama_layanan?: string } | null;
  user?: { username?: string; name?: string; email?: string; no_wa?: string } | null;
  created_by_admin?: { username?: string; name?: string; email?: string; no_wa?: string } | null;
  org_divisi?: { nama_divisi?: string } | null;
  org_unit?: { nama_unit_organisasi?: string } | null;
  jabatan?: { nama_jabatan?: string } | null;
  attachments?: Attachment[];
}

export interface SubmissionFieldRenderOptions {
  formData?: Record<string, FormFieldValue>;
  attachments?: Attachment[];
  viewRoute: string;
  downloadRoute: string;
  previewRoute?: string;
  chipMode?: boolean;
}

function readStoredScale(): TextScale {
  if (typeof window === 'undefined') {
    return 'large';
  }

  try {
    const saved = window.localStorage.getItem(SCALE_STORAGE_KEY);

    if (saved === 'normal' || saved === 'large' || saved === 'xlarge') {
      return saved;
    }
  } catch {
    // Ignore storage access errors.
  }

  return 'large';
}

async function copyTextToClipboard(text: string): Promise<boolean> {
  if (!text) {
    return false;
  }

  if (typeof navigator !== 'undefined' && navigator.clipboard?.writeText) {
    try {
      await navigator.clipboard.writeText(text);

      return true;
    } catch {
      // Fall through to legacy textarea fallback when clipboard API is blocked.
    }
  }

  if (typeof document === 'undefined') {
    return false;
  }

  try {
    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.setAttribute('readonly', '');
    textarea.style.position = 'fixed';
    textarea.style.opacity = '0';
    document.body.appendChild(textarea);
    textarea.select();
    const ok = document.execCommand('copy');
    document.body.removeChild(textarea);

    return ok;
  } catch {
    return false;
  }
}

export function shouldIgnoreSubmissionClick(target: EventTarget | null): boolean {
  if (typeof window !== 'undefined') {
    const selectedText = window.getSelection()?.toString() ?? '';

    if (selectedText.trim().length > 0) {
      return true;
    }
  }

  if (target instanceof Element) {
    return Boolean(target.closest('a, button, input, textarea, select, [role="dialog"]'));
  }

  return false;
}

export function hasSubmissionFieldValue(
  field: FormField,
  formData?: Record<string, FormFieldValue>,
  attachments?: Attachment[]
): boolean {
  if (field.tipe_field === 'upload_gambar' || field.tipe_field === 'upload_file') {
    return Boolean(attachments?.some((a) => Number(a.field_id) === Number(field.id)));
  }

  const value = formData?.[String(field.id)];

  if (value === undefined || value === null || value === '') {
    return false;
  }

  if (Array.isArray(value)) {
    return value.length > 0;
  }

  return true;
}

export function extractSubmissionFieldPlainText(
  field: FormField,
  formData?: Record<string, FormFieldValue>,
  attachments?: Attachment[]
): string {
  if (field.tipe_field === 'upload_gambar' || field.tipe_field === 'upload_file') {
    const fieldAttachments = (attachments ?? []).filter((a) => Number(a.field_id) === Number(field.id));

    if (fieldAttachments.length === 0) {
      return '-';
    }

    const names: string[] = [];

    for (const item of fieldAttachments) {
      names.push(item.original_name);
    }

    return names.join(', ');
  }

  const value = formData?.[String(field.id)];

  if (value === undefined || value === null || value === '') {
    return '-';
  }

  if (field.tipe_field === 'nominal_rp') {
    return new Intl.NumberFormat('id-ID', {
      style: 'currency',
      currency: 'IDR',
      maximumFractionDigits: 0,
    }).format(Number(value) || 0);
  }

  if (field.tipe_field === 'checkbox') {
    return value ? 'Ya' : 'Tidak';
  }

  if (field.tipe_field === 'multi_pilih' && Array.isArray(value)) {
    return value.length > 0 ? value.join(', ') : '-';
  }

  return String(value);
}

export function renderSubmissionFieldValue(
  field: FormField,
  options: SubmissionFieldRenderOptions
): React.ReactNode {
  const { formData, attachments, viewRoute, downloadRoute, previewRoute, chipMode = false } = options;

  if (field.tipe_field === 'upload_gambar' || field.tipe_field === 'upload_file') {
    const fieldAttachments = (attachments ?? []).filter((a) => Number(a.field_id) === Number(field.id));

    if (fieldAttachments.length === 0) {
      return <span className="text-slate-400">-</span>;
    }

    return (
      <div className="mt-1 flex flex-col gap-2">
        {fieldAttachments.map((attachment) => (
          <AttachmentViewer
            key={attachment.id}
            attachment={attachment}
            viewRoute={viewRoute}
            downloadRoute={downloadRoute}
            previewRoute={previewRoute}
          >
            <button
              type="button"
              className="inline-flex items-center gap-1.5 text-left text-sm font-medium text-blue-600 hover:text-blue-700 hover:underline"
            >
              <Eye className="h-4 w-4 shrink-0" />
              <span className="break-words">{attachment.original_name}</span>
            </button>
          </AttachmentViewer>
        ))}
      </div>
    );
  }

  const value = formData?.[String(field.id)];

  if (value === undefined || value === null || value === '') {
    return <span className="text-slate-400">-</span>;
  }

  if (field.tipe_field === 'nominal_rp') {
    return new Intl.NumberFormat('id-ID', {
      style: 'currency',
      currency: 'IDR',
      maximumFractionDigits: 0,
    }).format(Number(value) || 0);
  }

  if (field.tipe_field === 'checkbox') {
    return value ? 'Ya' : 'Tidak';
  }

  if (field.tipe_field === 'multi_pilih' && Array.isArray(value)) {
    if (value.length === 0) {
      return <span className="text-slate-400">-</span>;
    }

    if (chipMode) {
      return (
        <div className="flex flex-wrap gap-1.5 pt-0.5">
          {value.map((item, idx) => (
            <span
              key={`${item}-${idx}`}
              className="inline-flex items-center rounded-md border border-slate-200 bg-slate-100 px-2.5 py-0.5 text-sm font-medium text-slate-800"
            >
              {item}
            </span>
          ))}
        </div>
      );
    }

    return value.join(', ');
  }

  const stringValue = String(value);
  const urlRegex = /(https?:\/\/[^\s]+)/g;

  if (urlRegex.test(stringValue)) {
    const parts = stringValue.split(urlRegex);

    return (
      <>
        {parts.map((part, idx) => {
          if (/^https?:\/\//.test(part)) {
            return (
              <a
                key={idx}
                href={part}
                target="_blank"
                rel="noopener noreferrer"
                className="break-all text-blue-600 hover:underline"
              >
                {part}
              </a>
            );
          }

          return <span key={idx}>{part}</span>;
        })}
      </>
    );
  }

  return stringValue;
}

export interface SubmissionDataReaderDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  ticket: SubmissionTicketSummary;
  formFields: FormField[];
  viewRoute: string;
  downloadRoute: string;
  previewRoute?: string;
  focusedFieldId?: number | null;
  showRequesterMeta?: boolean;
}

export function SubmissionDataReaderDialog({
  open,
  onOpenChange,
  ticket,
  formFields,
  viewRoute,
  downloadRoute,
  previewRoute,
  focusedFieldId = null,
  showRequesterMeta = false,
}: SubmissionDataReaderDialogProps) {
  const [scale, setScale] = useState<TextScale>(readStoredScale);
  const [query, setQuery] = useState('');
  const [filledOnly, setFilledOnly] = useState(false);
  const [copiedKey, setCopiedKey] = useState<string | null>(null);
  const [highlightedFieldId, setHighlightedFieldId] = useState<number | null>(null);

  const fieldRefs = useRef<Map<number, HTMLElement>>(new Map());
  const copyTimerRef = useRef<number | null>(null);
  const highlightTimerRef = useRef<number | null>(null);

  const updateScale = useCallback((delta: -1 | 1) => {
    setScale((current) => {
      const idx = SCALE_ORDER.indexOf(current);
      const nextIdx = Math.min(SCALE_ORDER.length - 1, Math.max(0, idx + delta));
      const next = SCALE_ORDER[nextIdx];

      try {
        window.localStorage.setItem(SCALE_STORAGE_KEY, next);
      } catch {
        // Ignore storage errors.
      }

      return next;
    });
  }, []);

  useEffect(() => {
    if (!open) {
      setQuery('');
      setHighlightedFieldId(null);

      return;
    }

    if (focusedFieldId === null || focusedFieldId === undefined) {
      return;
    }

    // Ensure clicked field stays visible even if filledOnly was toggled earlier.
    setFilledOnly(false);
    setHighlightedFieldId(focusedFieldId);

    const scrollTimer = window.setTimeout(() => {
      const targetEl = fieldRefs.current.get(focusedFieldId);

      if (targetEl) {
        targetEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    }, 90);

    if (highlightTimerRef.current !== null) {
      window.clearTimeout(highlightTimerRef.current);
    }

    highlightTimerRef.current = window.setTimeout(() => {
      setHighlightedFieldId(null);
    }, 2200);

    return () => {
      window.clearTimeout(scrollTimer);
    };
  }, [open, focusedFieldId]);

  useEffect(() => {
    return () => {
      if (copyTimerRef.current !== null) {
        window.clearTimeout(copyTimerRef.current);
      }

      if (highlightTimerRef.current !== null) {
        window.clearTimeout(highlightTimerRef.current);
      }
    };
  }, []);

  const visibleFields = useMemo(() => {
    const needle = query.trim().toLowerCase();
    const matched: FormField[] = [];

    for (const field of formFields) {
      if (filledOnly && !hasSubmissionFieldValue(field, ticket.form_data, ticket.attachments)) {
        continue;
      }

      if (needle) {
        const labelMatch = field.label.toLowerCase().includes(needle);
        const textVal = extractSubmissionFieldPlainText(field, ticket.form_data, ticket.attachments).toLowerCase();

        if (!labelMatch && !textVal.includes(needle)) {
          continue;
        }
      }

      matched.push(field);
    }

    return matched;
  }, [formFields, filledOnly, query, ticket.form_data, ticket.attachments]);

  const filledCount = useMemo(() => {
    let count = 0;

    for (const field of formFields) {
      if (hasSubmissionFieldValue(field, ticket.form_data, ticket.attachments)) {
        count += 1;
      }
    }

    return count;
  }, [formFields, ticket.form_data, ticket.attachments]);

  const markCopied = useCallback((key: string) => {
    setCopiedKey(key);

    if (copyTimerRef.current !== null) {
      window.clearTimeout(copyTimerRef.current);
    }

    copyTimerRef.current = window.setTimeout(() => {
      setCopiedKey(null);
    }, 1800);
  }, []);

  const handleCopyField = async (field: FormField) => {
    const textValue = extractSubmissionFieldPlainText(field, ticket.form_data, ticket.attachments);

    if (await copyTextToClipboard(textValue)) {
      markCopied(`field-${field.id}`);
    }
  };

  const handleCopyAll = async () => {
    const lines: string[] = [
      `Tiket #TKT-${formatTicketId(ticket.id)}`,
      `Layanan: ${ticket.sub_unit?.nama_layanan || '-'}${ticket.unit?.nama_unit ? ` (${ticket.unit.nama_unit})` : ''}`,
      `Tanggal Pengajuan: ${formatDateId(ticket.created_at)}`,
    ];

    if (showRequesterMeta) {
      const requesterName = ticket.user
        ? (ticket.user.name || ticket.user.username || '-')
        : (ticket.created_by_admin ? `${ticket.created_by_admin.name || ticket.created_by_admin.username} (Admin)` : '-');

      lines.push(`Pengaju: ${requesterName}`);

      if (ticket.org_divisi?.nama_divisi) {
        lines.push(`Divisi: ${ticket.org_divisi.nama_divisi}`);
      }
    }

    lines.push('');

    for (const field of visibleFields) {
      const val = extractSubmissionFieldPlainText(field, ticket.form_data, ticket.attachments);
      lines.push(`${field.label}: ${val}`);
    }

    if (await copyTextToClipboard(lines.join('\n'))) {
      markCopied('all');
    }
  };

  const requesterName = ticket.user
    ? (ticket.user.username || ticket.user.name || '-')
    : (ticket.created_by_admin
        ? `${ticket.created_by_admin.name || ticket.created_by_admin.username} (Admin)`
        : '-');

  const requesterEmail = (ticket.user ? ticket.user.email : ticket.created_by_admin?.email) || '-';
  const requesterWa = (ticket.user ? ticket.user.no_wa : ticket.created_by_admin?.no_wa) || '-';

  const showFilterToolbar = formFields.length >= 4 || filledCount < formFields.length;
  const scaleIdx = SCALE_ORDER.indexOf(scale);

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="flex max-h-[88vh] w-[95vw] max-w-4xl flex-col gap-0 overflow-hidden bg-white p-0 sm:max-w-4xl">
        <DialogHeader className="shrink-0 border-b border-slate-200 bg-slate-50/90 px-5 py-4 pr-12">
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div className="min-w-0 space-y-1">
              <div className="flex flex-wrap items-center gap-2">
                <span className="inline-flex items-center gap-1.5 rounded-md bg-sky-100 px-2 py-0.5 text-xs font-semibold text-sky-800">
                  <FileText className="h-3.5 w-3.5" />
                  Data Pengajuan
                </span>
                <span className="font-mono text-xs font-semibold text-slate-600">
                  #TKT-{formatTicketId(ticket.id)}
                </span>
                <StatusBadge status={ticket.status} />
              </div>
              <DialogTitle className="break-words text-base font-bold text-slate-900 sm:text-lg">
                {ticket.sub_unit?.nama_layanan || 'Layanan tidak tercatat'}
              </DialogTitle>
              <p className="text-xs text-slate-500">
                {ticket.unit?.nama_unit || '-'} • Diajukan {formatDateId(ticket.created_at)}
              </p>
            </div>

            <div className="flex flex-wrap items-center gap-2">
              <div
                className="inline-flex items-center rounded-lg border border-slate-200 bg-white p-0.5 shadow-2xs"
                role="group"
                aria-label="Kontrol ukuran huruf"
              >
                <button
                  type="button"
                  onClick={() => updateScale(-1)}
                  disabled={scaleIdx <= 0}
                  title="Perkecil ukuran teks"
                  className="rounded-md px-2 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-40"
                >
                  A-
                </button>
                <span className="px-1.5 text-[11px] font-medium text-slate-500">
                  {SCALE_LABELS[scale]}
                </span>
                <button
                  type="button"
                  onClick={() => updateScale(1)}
                  disabled={scaleIdx >= SCALE_ORDER.length - 1}
                  title="Perbesar ukuran teks"
                  className="rounded-md px-2 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-40"
                >
                  A+
                </button>
              </div>

              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => void handleCopyAll()}
                disabled={visibleFields.length === 0}
                className="h-8 gap-1.5 bg-white text-xs"
              >
                {copiedKey === 'all' ? (
                  <>
                    <Check className="h-3.5 w-3.5 text-emerald-600" />
                    <span className="text-emerald-700">Tersalin</span>
                  </>
                ) : (
                  <>
                    <Copy className="h-3.5 w-3.5" />
                    <span>Salin Semua</span>
                  </>
                )}
              </Button>
            </div>
          </div>

          {showRequesterMeta && (
            <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border border-slate-200/80 bg-white px-3 py-2 text-xs text-slate-600">
              <span>
                Pengaju: <strong className="text-slate-900">{requesterName}</strong>
              </span>
              {ticket.org_divisi?.nama_divisi && (
                <span>
                  Divisi: <strong className="text-slate-800">{ticket.org_divisi.nama_divisi}</strong>
                </span>
              )}
              {ticket.org_unit?.nama_unit_organisasi && (
                <span>
                  Unit: <strong className="text-slate-800">{ticket.org_unit.nama_unit_organisasi}</strong>
                </span>
              )}
              {ticket.jabatan?.nama_jabatan && (
                <span>
                  Jabatan: <strong className="text-slate-800">{ticket.jabatan.nama_jabatan}</strong>
                </span>
              )}
              {requesterEmail !== '-' && <span>Email: {requesterEmail}</span>}
              {requesterWa !== '-' && <span>WA: {requesterWa}</span>}
            </div>
          )}

          {showFilterToolbar && (
            <div className="mt-3 flex flex-wrap items-center gap-2">
              <div className="relative min-w-[200px] flex-1">
                <Search className="absolute top-1/2 left-2.5 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
                <input
                  type="text"
                  value={query}
                  onChange={(e) => setQuery(e.target.value)}
                  placeholder="Cari nama kolom atau isi pengajuan..."
                  className="w-full rounded-lg border border-slate-200 bg-white py-1.5 pr-8 pl-8 text-xs text-slate-800 focus:border-sky-500 focus:outline-none focus:ring-1 focus:ring-sky-500"
                />
                {query && (
                  <button
                    type="button"
                    onClick={() => setQuery('')}
                    aria-label="Hapus pencarian"
                    className="absolute top-1/2 right-2 -translate-y-1/2 text-slate-400 hover:text-slate-700"
                  >
                    <X className="h-3.5 w-3.5" />
                  </button>
                )}
              </div>

              <button
                type="button"
                onClick={() => setFilledOnly((v) => !v)}
                aria-pressed={filledOnly}
                className={`inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-medium transition-colors ${
                  filledOnly
                    ? 'border-sky-600 bg-sky-600 text-white'
                    : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-100'
                }`}
              >
                <Filter className="h-3.5 w-3.5" />
                <span>Hanya yang terisi ({filledCount}/{formFields.length})</span>
              </button>
            </div>
          )}
        </DialogHeader>

        <div className="flex-1 overflow-y-auto px-5 py-4">
          {formFields.length === 0 ? (
            <div className="rounded-xl border border-dashed border-slate-200 bg-slate-50/70 p-8 text-center text-sm text-slate-500">
              Tidak ada data formulir pada tiket ini.
            </div>
          ) : visibleFields.length === 0 ? (
            <div className="rounded-xl border border-dashed border-slate-200 bg-slate-50/70 p-8 text-center text-sm text-slate-500">
              Tidak ada kolom pengajuan yang cocok dengan filter saat ini.
            </div>
          ) : (
            <div className="space-y-3">
              {visibleFields.map((field) => {
                const isFocused = highlightedFieldId === field.id;
                const isCopied = copiedKey === `field-${field.id}`;
                const plainText = extractSubmissionFieldPlainText(field, ticket.form_data, ticket.attachments);

                return (
                  <article
                    key={field.id}
                    ref={(el) => {
                      if (el) {
                        fieldRefs.current.set(field.id, el);
                      } else {
                        fieldRefs.current.delete(field.id);
                      }
                    }}
                    className={`rounded-xl border p-4 transition-all ${
                      isFocused
                        ? 'border-sky-400 bg-sky-50/70 ring-2 ring-sky-300'
                        : 'border-slate-200/80 bg-slate-50/40 hover:border-slate-300 hover:bg-white'
                    }`}
                  >
                    <div className="mb-1.5 flex items-start justify-between gap-2">
                      <h3 className={`font-semibold tracking-wide text-slate-500 uppercase ${LABEL_TEXT_CLASSES[scale]}`}>
                        {field.label}
                      </h3>
                      {plainText !== '-' && (
                        <button
                          type="button"
                          onClick={() => void handleCopyField(field)}
                          title={`Salin ${field.label}`}
                          className="inline-flex shrink-0 items-center gap-1 rounded-md border border-slate-200 bg-white px-2 py-0.5 text-[11px] font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900"
                        >
                          {isCopied ? (
                            <>
                              <Check className="h-3 w-3 text-emerald-600" />
                              <span className="text-emerald-700">Tersalin</span>
                            </>
                          ) : (
                            <>
                              <Copy className="h-3 w-3" />
                              <span>Salin</span>
                            </>
                          )}
                        </button>
                      )}
                    </div>
                    <div
                      className={`min-w-0 font-medium text-slate-900 break-words whitespace-pre-wrap select-text ${VALUE_TEXT_CLASSES[scale]}`}
                    >
                      {renderSubmissionFieldValue(field, {
                        formData: ticket.form_data,
                        attachments: ticket.attachments,
                        viewRoute,
                        downloadRoute,
                        previewRoute,
                        chipMode: true,
                      })}
                    </div>
                  </article>
                );
              })}
            </div>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}
