import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import axios from 'axios';
import toast from 'react-hot-toast';
import AdminLayout from '@/Layouts/AdminLayout';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import LazyECharts from '@/Components/Charts/LazyECharts';
import ExternalOutputFormDialog, {
  type OperatorOption,
  type PlatformOption,
} from '@/Components/Laporan/ExternalOutputFormDialog';
import OperatorAvatar from '@/Components/Laporan/OperatorAvatar';
import {
  Activity,
  AlertTriangle,
  ArrowLeft,
  Award,
  CheckCircle2,
  Clock,
  ExternalLink,
  Flame,
  Gauge,
  Globe,
  Layers,
  ListChecks,
  MessageSquare,
  PlusCircle,
  Printer,
  Search,
  ShieldCheck,
  Star,
  Ticket as TicketIcon,
  Trash2,
} from 'lucide-react';

interface FilterState {
  year?: string | null;
  month?: string | null;
  date_from?: string | null;
  date_to?: string | null;
  unit_id?: string | null;
  sub_unit_id?: string | null;
}

interface EvaluationResult {
  status_key: string;
  label: string;
  tone: string;
  summary_text: string;
  reasons: string[];
}

interface TeamBenchmark {
  team_avg_active: number;
  team_avg_solved: number;
  team_avg_external: number;
  team_avg_compliance: number | null;
  team_avg_rating: number | null;
  team_avg_workload_score: number | null;
  active_operators: number;
  total_operators: number;
}

interface SwitcherItem {
  id: number;
  name: string;
  username: string;
  active_tickets: number;
  solved_tickets: number;
  external_publications: number;
  status_tone: string;
  status_label: string;
}

interface QueueTicketItem {
  id: number;
  formatted_id: string;
  service: string;
  status: string;
  urgent: boolean;
  position: number | null;
  is_work_hours_paused: boolean;
}

interface WorkQueuePayload {
  work_hours_open: boolean;
  next_open_at: string | null;
  active: QueueTicketItem | null;
  queue: QueueTicketItem[];
  paused: QueueTicketItem[];
}

interface WorkloadNoteItem {
  ticket_id: number;
  formatted_id: string;
  ticket_title: string;
  score: number;
  effort_hours: number | null;
  note: string | null;
  assessor_name: string;
  assessed_at: string | null;
}

interface CsatReviewItem {
  id: number;
  rating: number;
  komentar: string | null;
  created_at: string;
  ticket_id: string;
  ticket_raw_id: number;
  ticket_title: string;
  unit_nama: string;
  layanan_nama: string;
  user_name: string;
  divisi_nama: string;
}

interface ExternalSourceSummary {
  source: string;
  label: string;
  total: number;
  categories: { category: string; count: number }[];
}

interface ExternalItemDetail {
  id: number;
  source: string;
  source_label: string;
  category: string;
  title: string;
  url: string;
  excerpt: string | null;
  author_name: string | null;
  published_at: string | null;
  match_source: string | null;
  is_manual: boolean;
}

interface TicketRowItem {
  id: number;
  formatted_id: string;
  title: string;
  unit_nama: string;
  layanan_nama: string;
  requester_name: string;
  divisi_nama: string;
  status: string;
  normalized_status: string;
  priority: string;
  revision_count: number;
  created_at: string | null;
  created_at_label: string;
  sla_status: string;
  is_response_breached: boolean;
  is_resolution_breached: boolean;
  workload_score: number | null;
  workload_effort_hours: number | null;
  csat_rating: number | null;
}

interface TrendPoint {
  key: string;
  label: string;
  tickets_total: number;
  tickets_solved: number;
  tickets_active: number;
  external_total: number;
}

interface OperatorDetailPayload {
  filters: FilterState;
  admin: {
    id: number;
    name: string;
    username: string;
    email: string;
    no_wa: string | null;
    avatar_url?: string | null;
    roles: string[];
    units: string[];
    sub_units: string[];
  };
  evaluation: EvaluationResult;
  teamBenchmark: TeamBenchmark;
  operatorSwitcher: SwitcherItem[];
  ticketsSummary: {
    total: number;
    active: number;
    solved: number;
    rejected: number;
    open: number;
    on_proses: number;
    pending: number;
    need_revision: number;
    waiting_approval: number;
    revision_total: number;
    revised_tickets_count: number;
  };
  sla: {
    total_responded: number;
    response_breaches: number;
    response_compliance: number | null;
    avg_response_minutes: number | null;
    total_resolved: number;
    resolution_breaches: number;
    resolution_compliance: number | null;
    avg_resolution_minutes: number | null;
    total_breaches: number;
  };
  csat: {
    avg_rating: number | null;
    total_reviews: number;
    rating_distribution: Record<string, number>;
    reviews: CsatReviewItem[];
  };
  workload: {
    assessed_count: number;
    unassessed_solved_count: number;
    avg_score: number | null;
    heavy_count: number;
    total_effort_hours: number;
    score_distribution: Record<string, number>;
    recent_notes: WorkloadNoteItem[];
  };
  queue: WorkQueuePayload;
  external: {
    total: number;
    sources_count: number;
    by_source: ExternalSourceSummary[];
    items: ExternalItemDetail[];
  };
  breakdowns: {
    by_status: { key: string; label: string; count: number }[];
    by_priority: { label: string; count: number }[];
    by_service: {
      unit: string;
      service: string;
      total: number;
      active: number;
      solved: number;
      avg_workload_score: number | null;
    }[];
  };
  trend: {
    granularity: string;
    points: TrendPoint[];
  };
  benchmarkRadar: {
    axes: { name: string; max: number; unit: string }[];
    individual: number[];
    team: number[];
  };
  tickets: TicketRowItem[];
}

interface Props {
  detail: OperatorDetailPayload;
  units: { id: number; nama_unit: string }[];
  subUnits: { id: number; unit_id: number; nama_layanan: string }[];
  platformOptions: PlatformOption[];
  periodeLabel: string;
  filterLabel: string | null;
}

interface ApiErrorResponse {
  message?: string;
}

interface DeleteItemResponse {
  deleted?: boolean;
}

const ACTIVE_STATUS_SET = new Set([
  'open',
  'on_proses',
  'pending',
  'need_revision',
  'waiting_approval',
]);

const SOLVED_STATUS_SET = new Set(['solve', 'selesai']);

function formatDuration(minutes: number | null): string {
  if (minutes === null) return '-';

  if (minutes < 60) return `${minutes} mnt`;

  const hours = Math.floor(minutes / 60);
  const mins = minutes % 60;

  return mins > 0 ? `${hours}j ${mins}m` : `${hours} jam`;
}

function formatDateInput(date: Date): string {
  const y = date.getFullYear();
  const m = String(date.getMonth() + 1).padStart(2, '0');
  const d = String(date.getDate()).padStart(2, '0');

  return `${y}-${m}-${d}`;
}

function formatShortDate(dateStr: string | null | undefined): string {
  if (!dateStr) return '-';

  const parsed = new Date(`${dateStr}T00:00:00`);

  if (Number.isNaN(parsed.getTime())) return dateStr;

  return parsed.toLocaleDateString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  });
}

function isSafeExternalUrl(raw: string | null | undefined): boolean {
  if (!raw) return false;

  return /^https?:\/\//i.test(raw.trim());
}

function getToneClasses(tone: string) {
  switch (tone) {
    case 'rose':
      return {
        banner: 'border-rose-200 bg-gradient-to-r from-rose-50/90 to-orange-50/70',
        badge: 'bg-rose-600 text-white hover:bg-rose-600',
        iconBg: 'bg-rose-100 text-rose-700',
      };
    case 'amber':
      return {
        banner: 'border-amber-200 bg-gradient-to-r from-amber-50/90 to-yellow-50/70',
        badge: 'bg-amber-600 text-white hover:bg-amber-600',
        iconBg: 'bg-amber-100 text-amber-700',
      };
    case 'emerald':
      return {
        banner: 'border-emerald-200 bg-gradient-to-r from-emerald-50/90 to-teal-50/70',
        badge: 'bg-emerald-600 text-white hover:bg-emerald-600',
        iconBg: 'bg-emerald-100 text-emerald-700',
      };
    case 'sky':
      return {
        banner: 'border-sky-200 bg-gradient-to-r from-sky-50/90 to-blue-50/70',
        badge: 'bg-sky-600 text-white hover:bg-sky-600',
        iconBg: 'bg-sky-100 text-sky-700',
      };
    default:
      return {
        banner: 'border-slate-200 bg-slate-50/80',
        badge: 'bg-slate-600 text-white hover:bg-slate-600',
        iconBg: 'bg-slate-200 text-slate-700',
      };
  }
}

function getPriorityColor(priority: string): string | undefined {
  switch (priority) {
    case 'Urgen':
      return '#e11d48';
    case 'Tinggi':
      return '#f97316';
    case 'Sedang':
      return '#3b82f6';
    case 'Rendah':
      return '#64748b';
    default:
      return undefined;
  }
}

function getTicketStatusBadgeClass(normalized: string): string {
  if (SOLVED_STATUS_SET.has(normalized)) {
    return 'bg-emerald-50 text-emerald-700 border-emerald-200';
  }

  if (normalized === 'open') {
    return 'bg-blue-50 text-blue-700 border-blue-200';
  }

  if (normalized === 'on_proses' || normalized === 'waiting_approval') {
    return 'bg-amber-50 text-amber-800 border-amber-200';
  }

  if (normalized === 'need_revision' || normalized === 'pending') {
    return 'bg-orange-50 text-orange-700 border-orange-200';
  }

  return 'bg-rose-50 text-rose-700 border-rose-200';
}

function formatStatusText(status: string): string {
  const clean = status.toLowerCase();

  switch (clean) {
    case 'open':
      return 'Baru';
    case 'on_proses':
      return 'Diproses';
    case 'pending':
      return 'Tertunda';
    case 'need_revision':
      return 'Butuh Revisi';
    case 'waiting_approval':
      return 'Menunggu Persetujuan';
    case 'solve':
    case 'selesai':
      return 'Selesai';
    case 'reject':
      return 'Ditolak';
    case 'dibatalkan':
      return 'Dibatalkan';
    default:
      return status;
  }
}

export default function KinerjaOperatorDetail({
  detail,
  units,
  subUnits: initialSubUnits,
  platformOptions,
  periodeLabel,
  filterLabel,
}: Props) {
  const { admin, evaluation, teamBenchmark, operatorSwitcher, ticketsSummary, sla, csat, workload, queue, external, breakdowns, trend, benchmarkRadar, tickets, filters } = detail;

  const [year, setYear] = useState(filters?.year || String(new Date().getFullYear()));
  const [month, setMonth] = useState(filters?.month || '');
  const [dateFrom, setDateFrom] = useState(filters?.date_from || '');
  const [dateTo, setDateTo] = useState(filters?.date_to || '');
  const [unitId, setUnitId] = useState(filters?.unit_id || '');
  const [subUnitId, setSubUnitId] = useState(filters?.sub_unit_id || '');
  const [subUnits, setSubUnits] = useState(initialSubUnits || []);

  const [compositionMode, setCompositionMode] = useState<'priority' | 'status'>('priority');
  const [ticketFilterMode, setTicketFilterMode] = useState<'all' | 'active' | 'solved' | 'breached' | 'heavy'>('all');
  const [ticketSearch, setTicketSearch] = useState('');
  const [selectedSource, setSelectedSource] = useState<string>('all');
  const [exportingPdf, setExportingPdf] = useState(false);
  const [outputDialogOpen, setOutputDialogOpen] = useState(false);
  const [deletingItemId, setDeletingItemId] = useState<number | null>(null);

  useEffect(() => {
    setYear(filters?.year || String(new Date().getFullYear()));
    setMonth(filters?.month || '');
    setDateFrom(filters?.date_from || '');
    setDateTo(filters?.date_to || '');
    setUnitId(filters?.unit_id || '');
    setSubUnitId(filters?.sub_unit_id || '');
  }, [
    filters?.year,
    filters?.month,
    filters?.date_from,
    filters?.date_to,
    filters?.unit_id,
    filters?.sub_unit_id,
  ]);

  useEffect(() => {
    if (unitId && (!subUnits || subUnits.length === 0)) {
      fetch(`/api/sub-units/${unitId}`)
        .then((r) => r.json())
        .then(setSubUnits)
        .catch(() => setSubUnits([]));
    }
  }, [unitId]);

  const buildParamsFromValues = (overrides?: Partial<Record<string, string>>): Record<string, string> => {
    const merged = {
      year: year || '',
      month: month || '',
      date_from: dateFrom || '',
      date_to: dateTo || '',
      unit_id: unitId || '',
      sub_unit_id: subUnitId || '',
      ...overrides,
    } satisfies Record<string, string>;

    return Object.fromEntries(
      Object.entries(merged).filter(([, value]) => value !== '')
    );
  };

  const navigateWithParams = (params: Record<string, string>, targetAdminId = admin.id) => {
    router.get(route('admin.laporan.operator.show', targetAdminId), params, {
      preserveState: false,
    });
  };

  const applyFilter = () => {
    navigateWithParams(buildParamsFromValues());
  };

  const applyPreset = (preset: 'this_month' | 'last_month' | 'last_30' | 'this_year' | 'all_years') => {
    const now = new Date();

    if (preset === 'this_month') {
      navigateWithParams(
        buildParamsFromValues({
          year: String(now.getFullYear()),
          month: String(now.getMonth() + 1),
          date_from: '',
          date_to: '',
        })
      );

      return;
    }

    if (preset === 'last_month') {
      const prev = new Date(now.getFullYear(), now.getMonth() - 1, 1);

      navigateWithParams(
        buildParamsFromValues({
          year: String(prev.getFullYear()),
          month: String(prev.getMonth() + 1),
          date_from: '',
          date_to: '',
        })
      );

      return;
    }

    if (preset === 'last_30') {
      const start = new Date(now);
      start.setDate(start.getDate() - 29);

      navigateWithParams(
        buildParamsFromValues({
          year: '',
          month: '',
          date_from: formatDateInput(start),
          date_to: formatDateInput(now),
        })
      );

      return;
    }

    if (preset === 'this_year') {
      navigateWithParams(
        buildParamsFromValues({
          year: String(now.getFullYear()),
          month: '',
          date_from: '',
          date_to: '',
        })
      );

      return;
    }

    navigateWithParams(
      buildParamsFromValues({
        year: 'all',
        month: '',
        date_from: '',
        date_to: '',
      })
    );
  };

  const handleExportPdf = async () => {
    if (exportingPdf) return;

    setExportingPdf(true);

    try {
      const qs = new URLSearchParams(buildParamsFromValues()).toString();
      const url = route('admin.laporan.operator.detail-pdf', admin.id) + (qs ? `?${qs}` : '');
      const response = await fetch(url);

      if (!response.ok) {
        toast.error('Gagal membuat file PDF rapor individu.');
        setExportingPdf(false);

        return;
      }

      const blob = await response.blob();
      const downloadUrl = window.URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = downloadUrl;
      link.download = `rapor-kinerja-${admin.username}-${Date.now()}.pdf`;
      document.body.appendChild(link);
      link.click();
      window.URL.revokeObjectURL(downloadUrl);
      document.body.removeChild(link);
    } catch (err) {
      const msg = err instanceof Error ? err.message : 'Gagal mengunduh PDF.';
      toast.error(msg);
    } finally {
      setExportingPdf(false);
    }
  };

  const handleDeleteManualExternal = async (itemId: number) => {
    if (deletingItemId !== null) return;

    setDeletingItemId(itemId);

    try {
      await axios.delete<DeleteItemResponse>(
        route('admin.api.external-publications.items.destroy', itemId)
      );
      toast.success('Catatan platform eksternal dihapus.');
      router.reload({ only: ['detail'] });
    } catch (err) {
      const msg = axios.isAxiosError<ApiErrorResponse>(err)
        ? err.response?.data?.message || err.message
        : err instanceof Error
          ? err.message
          : 'Gagal menghapus catatan eksternal.';

      toast.error(msg || 'Gagal menghapus catatan eksternal.');
    } finally {
      setDeletingItemId(null);
    }
  };

  const filteredTickets = useMemo(() => {
    const q = ticketSearch.trim().toLowerCase();

    return tickets.filter((t) => {
      if (ticketFilterMode === 'active' && !ACTIVE_STATUS_SET.has(t.normalized_status)) {
        return false;
      }

      if (ticketFilterMode === 'solved' && !SOLVED_STATUS_SET.has(t.normalized_status)) {
        return false;
      }

      if (ticketFilterMode === 'breached' && !t.is_response_breached && !t.is_resolution_breached) {
        return false;
      }

      if (ticketFilterMode === 'heavy' && (t.workload_score === null || t.workload_score < 4)) {
        return false;
      }

      if (q !== '') {
        const hay = `${t.formatted_id} ${t.title} ${t.layanan_nama} ${t.unit_nama} ${t.requester_name}`.toLowerCase();

        return hay.includes(q);
      }

      return true;
    });
  }, [tickets, ticketFilterMode, ticketSearch]);

  const filteredExternalItems = useMemo(() => {
    if (selectedSource === 'all') return external.items;

    return external.items.filter((item) => item.source === selectedSource);
  }, [external.items, selectedSource]);

  const switcherOptions: OperatorOption[] = useMemo(() => {
    const map = new Map<number, OperatorOption>();
    map.set(admin.id, { id: admin.id, name: admin.name, username: admin.username });

    for (const op of operatorSwitcher) {
      if (!map.has(op.id)) {
        map.set(op.id, { id: op.id, name: op.name, username: op.username });
      }
    }

    return Array.from(map.values());
  }, [admin, operatorSwitcher]);

  const currentYear = new Date().getFullYear();

  const years = [
    { value: 'all', label: 'Semua Tahun' },
    ...Array.from({ length: 6 }, (_, i) => ({
      value: String(currentYear - i),
      label: String(currentYear - i),
    })),
  ];

  const months = [
    { value: '', label: 'Semua Bulan' },
    ...Array.from({ length: 12 }, (_, i) => ({
      value: String(i + 1),
      label: new Date(0, i).toLocaleString('id', { month: 'long' }),
    })),
  ];

  const toneClasses = getToneClasses(evaluation.tone);
  const backUrlParams = buildParamsFromValues();
  const topServices = breakdowns.by_service.slice(0, 8);

  const hasTrendActivity = trend.points.some(
    (p) => p.tickets_total > 0 || p.external_total > 0
  );

  const compositionData =
    compositionMode === 'priority'
      ? breakdowns.by_priority
          .filter((p) => p.count > 0)
          .map((p) => ({ name: p.label, value: p.count }))
      : breakdowns.by_status
          .filter((s) => s.count > 0)
          .map((s) => ({ name: s.label, value: s.count }));

  const ticketFilterPills: Array<{
    key: 'all' | 'active' | 'solved' | 'breached' | 'heavy';
    label: string;
  }> = [
    { key: 'all', label: `Semua (${tickets.length})` },
    { key: 'active', label: `Aktif (${ticketsSummary.active})` },
    { key: 'solved', label: `Selesai (${ticketsSummary.solved})` },
    { key: 'breached', label: 'Pelanggaran SLA' },
    { key: 'heavy', label: `Beban Berat >=4 (${workload.heavy_count})` },
  ];

  return (
    <AdminLayout title={`Detail Kinerja - ${admin.name}`}>
      <Head title={`Detail Kinerja - ${admin.name}`} />

      <div className="space-y-6">
        {/* Top Navigation & Header */}
        <div className="flex flex-col xl:flex-row xl:items-center justify-between gap-4">
          <div className="flex items-start gap-3.5">
            <Link
              href={route('admin.laporan.operator', backUrlParams)}
              className="mt-1 inline-flex items-center justify-center w-9 h-9 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 shadow-sm shrink-0 print:hidden"
              title="Kembali ke Laporan Kinerja Individu"
            >
              <ArrowLeft className="w-4 h-4" />
            </Link>

            <OperatorAvatar
              name={admin.name}
              username={admin.username}
              avatarUrl={admin.avatar_url}
              size="lg"
            />

            <div className="space-y-1">
              <div className="flex flex-wrap items-center gap-2">
                <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">
                  {admin.name}
                </h1>
                <span className="text-xs font-mono text-slate-500 bg-slate-100 px-2 py-0.5 rounded">
                  @{admin.username}
                </span>
                <Badge className={`text-xs ${toneClasses.badge}`}>{evaluation.label}</Badge>
              </div>

              <div className="flex flex-wrap items-center gap-1.5 text-xs text-slate-600">
                {admin.roles.map((r) => (
                  <Badge key={r} variant="outline" className="text-[11px] bg-white text-slate-700 border-slate-300">
                    {r}
                  </Badge>
                ))}
                {admin.units.map((u) => (
                  <Badge key={u} variant="outline" className="text-[11px] bg-slate-100 text-slate-700 border-slate-200">
                    {u}
                  </Badge>
                ))}
                {admin.sub_units.length > 0 && (
                  <span className="text-slate-500">
                    · Layanan: {admin.sub_units.join(', ')}
                  </span>
                )}
              </div>

              <p className="text-xs text-muted-foreground">
                Periode: <strong>{periodeLabel}</strong>
                {filterLabel ? ` · ${filterLabel}` : ''}
                {admin.email ? ` · ${admin.email}` : ''}
              </p>
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-2 print:hidden">
            {switcherOptions.length > 1 && (
              <select
                className="rounded-md border border-input bg-white text-xs sm:text-sm h-9 px-2.5 max-w-[230px]"
                value={String(admin.id)}
                onChange={(e) => {
                  const nextId = Number(e.target.value);

                  if (nextId && nextId !== admin.id) {
                    navigateWithParams(buildParamsFromValues(), nextId);
                  }
                }}
                aria-label="Pindah ke individu lain"
              >
                {switcherOptions.map((op) => (
                  <option key={op.id} value={op.id}>
                    {op.name} (@{op.username})
                  </option>
                ))}
              </select>
            )}

            <Button
              variant="outline"
              size="sm"
              onClick={() => setOutputDialogOpen(true)}
              className="border-cyan-200 text-cyan-800 hover:bg-cyan-50"
            >
              <PlusCircle className="w-4 h-4 mr-1.5" />
              Catat Platform Lain
            </Button>

            <Button variant="outline" size="sm" onClick={() => window.print()}>
              <Printer className="w-4 h-4 mr-1.5" />
              Cetak
            </Button>

            <Button
              size="sm"
              onClick={handleExportPdf}
              disabled={exportingPdf}
              className="bg-slate-900 hover:bg-slate-800 text-white"
            >
              <Printer className="w-4 h-4 mr-1.5" />
              {exportingPdf ? 'Membuat PDF...' : 'Export PDF Rapor'}
            </Button>
          </div>
        </div>

        {/* Always-Visible Period & Unit Filter Bar */}
        <Card className="bg-slate-50/70 border-slate-200 print:hidden">
          <CardContent className="p-4 space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <span className="text-xs font-semibold text-slate-700">
                Filter Periode & Layanan (grafik menyesuaikan otomatis harian / bulanan)
              </span>
              <div className="flex flex-wrap items-center gap-1.5">
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  className="h-7 text-xs bg-white"
                  onClick={() => applyPreset('this_month')}
                >
                  Bulan Ini
                </Button>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  className="h-7 text-xs bg-white"
                  onClick={() => applyPreset('last_month')}
                >
                  Bulan Lalu
                </Button>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  className="h-7 text-xs bg-white"
                  onClick={() => applyPreset('last_30')}
                >
                  30 Hari Terakhir
                </Button>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  className="h-7 text-xs bg-white"
                  onClick={() => applyPreset('this_year')}
                >
                  Tahun Ini
                </Button>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  className="h-7 text-xs bg-white"
                  onClick={() => applyPreset('all_years')}
                >
                  Semua Tahun
                </Button>
              </div>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
              <div className="space-y-1">
                <label className="text-xs font-medium text-slate-700">Tahun</label>
                <select
                  className="w-full rounded-md border border-input bg-white text-sm h-9 px-3"
                  value={year}
                  onChange={(e) => {
                    const nextYear = e.target.value;
                    setYear(nextYear);
                    setDateFrom('');
                    setDateTo('');

                    if (nextYear === 'all') {
                      setMonth('');
                    }
                  }}
                >
                  {years.map((y) => (
                    <option key={y.value} value={y.value}>
                      {y.label}
                    </option>
                  ))}
                </select>
              </div>

              <div className="space-y-1">
                <label className="text-xs font-medium text-slate-700">Bulan</label>
                <select
                  className="w-full rounded-md border border-input bg-white text-sm h-9 px-3 disabled:opacity-60"
                  value={month}
                  disabled={year === 'all'}
                  onChange={(e) => {
                    setMonth(e.target.value);
                    setDateFrom('');
                    setDateTo('');
                  }}
                >
                  {months.map((m) => (
                    <option key={m.value} value={m.value}>
                      {m.label}
                    </option>
                  ))}
                </select>
              </div>

              <div className="space-y-1 sm:col-span-2">
                <label className="text-xs font-medium text-slate-700">Rentang Tanggal</label>
                <div className="flex items-center gap-2">
                  <input
                    type="date"
                    className="w-full rounded-md border border-input bg-white text-sm h-9 px-3"
                    value={dateFrom}
                    onChange={(e) => {
                      setDateFrom(e.target.value);

                      if (e.target.value) setMonth('');
                    }}
                  />
                  <span className="text-slate-400 text-xs">s/d</span>
                  <input
                    type="date"
                    className="w-full rounded-md border border-input bg-white text-sm h-9 px-3"
                    value={dateTo}
                    onChange={(e) => {
                      setDateTo(e.target.value);

                      if (e.target.value) setMonth('');
                    }}
                  />
                </div>
              </div>

              <div className="space-y-1">
                <label className="text-xs font-medium text-slate-700">Unit Layanan</label>
                <select
                  className="w-full rounded-md border border-input bg-white text-sm h-9 px-3"
                  value={unitId}
                  onChange={(e) => {
                    const val = e.target.value;
                    setUnitId(val);
                    setSubUnitId('');
                    setSubUnits([]);

                    if (val) {
                      fetch(`/api/sub-units/${val}`)
                        .then((r) => r.json())
                        .then(setSubUnits)
                        .catch(() => setSubUnits([]));
                    }
                  }}
                >
                  <option value="">Semua Unit</option>
                  {units.map((u) => (
                    <option key={u.id} value={u.id}>
                      {u.nama_unit}
                    </option>
                  ))}
                </select>
              </div>

              <div className="flex gap-2">
                <select
                  className="w-full rounded-md border border-input bg-white text-sm h-9 px-3 disabled:opacity-60"
                  value={subUnitId}
                  onChange={(e) => setSubUnitId(e.target.value)}
                  disabled={!unitId}
                  aria-label="Layanan"
                >
                  <option value="">Semua Layanan</option>
                  {subUnits.map((su) => (
                    <option key={su.id} value={su.id}>
                      {su.nama_layanan}
                    </option>
                  ))}
                </select>
                <Button size="sm" onClick={applyFilter} className="h-9 shrink-0">
                  <Search className="w-4 h-4 mr-1" />
                  Terapkan
                </Button>
              </div>
            </div>
          </CardContent>
        </Card>

        {/* Status Evaluasi ("Keberatan" vs "Mantap") Banner */}
        <Card className={`shadow-sm ${toneClasses.banner}`}>
          <CardContent className="p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div className="flex items-start gap-3.5">
              <div className={`p-2.5 rounded-xl shrink-0 ${toneClasses.iconBg}`}>
                {evaluation.status_key === 'overloaded' ||
                evaluation.status_key === 'needs_attention' ? (
                  <AlertTriangle className="w-6 h-6" />
                ) : evaluation.status_key === 'star' ? (
                  <Award className="w-6 h-6" />
                ) : (
                  <CheckCircle2 className="w-6 h-6" />
                )}
              </div>

              <div className="space-y-1.5">
                <div className="flex flex-wrap items-center gap-2">
                  <h2 className="text-base font-bold text-slate-900">
                    Diagnosa Beban & Kinerja: {evaluation.label}
                  </h2>
                </div>
                <p className="text-sm text-slate-700">{evaluation.summary_text}</p>
                <ul className="space-y-1 pt-1">
                  {evaluation.reasons.map((reason, idx) => (
                    <li
                      key={idx}
                      className="text-xs text-slate-700 flex items-start gap-1.5"
                    >
                      <span className="mt-1 w-1.5 h-1.5 rounded-full bg-slate-500 shrink-0" />
                      <span>{reason}</span>
                    </li>
                  ))}
                </ul>
              </div>
            </div>

            {/* Live Work Queue Pill Box */}
            <div className="bg-white/85 border border-slate-200 rounded-xl p-3.5 min-w-[250px] space-y-2 shrink-0">
              <div className="flex items-center justify-between text-xs">
                <span className="font-semibold text-slate-700 flex items-center gap-1.5">
                  <Activity className="w-3.5 h-3.5 text-sky-600" />
                  Antrean Live Saat Ini
                </span>
                <Badge
                  variant="outline"
                  className={`text-[10px] ${
                    queue.work_hours_open
                      ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                      : 'border-slate-200 bg-slate-100 text-slate-600'
                  }`}
                >
                  {queue.work_hours_open ? 'Jam Kerja Buka' : 'Di Luar Jam Kerja'}
                </Badge>
              </div>
              <div className="text-xs text-slate-600 space-y-1">
                <div>
                  Sedang dikerjakan:{' '}
                  {queue.active ? (
                    <Link
                      href={route('admin.tiket.show', queue.active.id)}
                      className="font-semibold text-sky-700 hover:underline"
                    >
                      #TKT-{queue.active.formatted_id}
                    </Link>
                  ) : (
                    <span className="text-slate-400">Slot kosong</span>
                  )}
                </div>
                <div className="flex items-center gap-3">
                  <span>
                    Antrean: <strong>{queue.queue.length}</strong>
                  </span>
                  <span>
                    Tertunda: <strong>{queue.paused.length}</strong>
                  </span>
                </div>
              </div>
            </div>
          </CardContent>
        </Card>

        {/* 6 KPI Summary Cards */}
        <div className="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-4">
          <Card className="shadow-sm border-t-4 border-t-amber-500">
            <CardContent className="p-4">
              <div className="flex items-center justify-between text-xs text-muted-foreground">
                <span>Tiket Aktif</span>
                <Flame className="w-4 h-4 text-amber-500" />
              </div>
              <p className="mt-2 text-2xl font-bold text-slate-900">
                {ticketsSummary.active}
              </p>
              <p className="text-[11px] text-slate-500 mt-1">
                Tim rata-rata {teamBenchmark.team_avg_active} · Antre {queue.queue.length}
              </p>
            </CardContent>
          </Card>

          <Card className="shadow-sm border-t-4 border-t-emerald-500">
            <CardContent className="p-4">
              <div className="flex items-center justify-between text-xs text-muted-foreground">
                <span>Tiket Selesai</span>
                <CheckCircle2 className="w-4 h-4 text-emerald-600" />
              </div>
              <p className="mt-2 text-2xl font-bold text-slate-900">
                {ticketsSummary.solved}
              </p>
              <p className="text-[11px] text-slate-500 mt-1">
                Total {ticketsSummary.total} · Revisi {ticketsSummary.revision_total}x
              </p>
            </CardContent>
          </Card>

          <Card className="shadow-sm border-t-4 border-t-blue-500">
            <CardContent className="p-4">
              <div className="flex items-center justify-between text-xs text-muted-foreground">
                <span>Kepatuhan SLA</span>
                <ShieldCheck className="w-4 h-4 text-blue-600" />
              </div>
              <p className="mt-2 text-2xl font-bold text-slate-900">
                {sla.resolution_compliance !== null
                  ? `${sla.resolution_compliance}%`
                  : '-'}
              </p>
              <p className="text-[11px] text-slate-500 mt-1">
                Respon {sla.response_compliance !== null ? `${sla.response_compliance}%` : '-'} · {sla.total_breaches} breach
              </p>
            </CardContent>
          </Card>

          <Card className="shadow-sm border-t-4 border-t-purple-500">
            <CardContent className="p-4">
              <div className="flex items-center justify-between text-xs text-muted-foreground">
                <span>Rating CSAT</span>
                <Star className="w-4 h-4 text-amber-500 fill-amber-400" />
              </div>
              <p className="mt-2 text-2xl font-bold text-slate-900">
                {csat.avg_rating !== null ? csat.avg_rating.toFixed(2) : '-'}
                <span className="text-xs font-normal text-slate-400"> / 5</span>
              </p>
              <p className="text-[11px] text-slate-500 mt-1">
                {csat.total_reviews} ulasan · Tim {teamBenchmark.team_avg_rating ?? '-'}
              </p>
            </CardContent>
          </Card>

          <Card className="shadow-sm border-t-4 border-t-rose-500">
            <CardContent className="p-4">
              <div className="flex items-center justify-between text-xs text-muted-foreground">
                <span>Skor Beban</span>
                <Gauge className="w-4 h-4 text-rose-500" />
              </div>
              <p className="mt-2 text-2xl font-bold text-slate-900">
                {workload.avg_score !== null ? workload.avg_score.toFixed(2) : '-'}
                <span className="text-xs font-normal text-slate-400"> / 5</span>
              </p>
              <p className="text-[11px] text-slate-500 mt-1">
                {workload.heavy_count} berat · {workload.total_effort_hours} jam
              </p>
            </CardContent>
          </Card>

          <Card className="shadow-sm border-t-4 border-t-cyan-600">
            <CardContent className="p-4">
              <div className="flex items-center justify-between text-xs text-muted-foreground">
                <span>Platform Eksternal</span>
                <Globe className="w-4 h-4 text-cyan-600" />
              </div>
              <p className="mt-2 text-2xl font-bold text-slate-900">{external.total}</p>
              <p className="text-[11px] text-slate-500 mt-1">
                {external.sources_count} platform · Tim {teamBenchmark.team_avg_external}
              </p>
            </CardContent>
          </Card>
        </div>

        {/* Row 1 Charts: Activity Trend + Benchmark Radar */}
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
          <Card className="shadow-sm lg:col-span-7">
            <CardHeader className="pb-2">
              <CardTitle className="text-base font-semibold flex items-center justify-between gap-2">
                <span>
                  Tren Aktivitas {trend.granularity === 'daily' ? 'Harian' : 'Bulanan'}
                </span>
                <Badge variant="outline" className="text-[11px] font-normal bg-slate-100 text-slate-700 border-slate-200">
                  {trend.granularity === 'daily' ? 'Skala Harian' : 'Skala Bulanan'}
                </Badge>
              </CardTitle>
              <p className="text-xs text-muted-foreground">
                Tiket masuk selesai, tiket aktif berjalan, dan produktivitas platform eksternal sepanjang {periodeLabel}
              </p>
            </CardHeader>
            <CardContent>
              {hasTrendActivity ? (
                <LazyECharts
                  height={290}
                  option={{
                    tooltip: { trigger: 'axis' },
                    legend: {
                      data: ['Tiket Selesai', 'Tiket Aktif', 'Output Eksternal'],
                      bottom: 0,
                    },
                    grid: {
                      left: '3%',
                      right: '4%',
                      bottom: '14%',
                      top: '12%',
                      containLabel: true,
                    },
                    xAxis: {
                      type: 'category',
                      data: trend.points.map((p) => p.label),
                      axisLabel: {
                        interval: trend.points.length > 16 ? 2 : 0,
                        fontSize: 11,
                      },
                    },
                    yAxis: { type: 'value', minInterval: 1 },
                    series: [
                      {
                        name: 'Tiket Selesai',
                        type: 'bar',
                        stack: 'tickets',
                        barMaxWidth: 28,
                        itemStyle: { color: '#10b981' },
                        data: trend.points.map((p) => p.tickets_solved),
                      },
                      {
                        name: 'Tiket Aktif',
                        type: 'bar',
                        stack: 'tickets',
                        barMaxWidth: 28,
                        itemStyle: { color: '#f59e0b' },
                        data: trend.points.map((p) => p.tickets_active),
                      },
                      {
                        name: 'Output Eksternal',
                        type: 'line',
                        smooth: true,
                        symbolSize: 6,
                        lineStyle: { width: 2.5, color: '#0891b2' },
                        itemStyle: { color: '#0891b2' },
                        data: trend.points.map((p) => p.external_total),
                      },
                    ],
                  }}
                />
              ) : (
                <div className="h-[290px] flex items-center justify-center text-sm text-muted-foreground">
                  Belum ada aktivitas tiket atau publikasi pada rentang waktu ini.
                </div>
              )}
            </CardContent>
          </Card>

          <Card className="shadow-sm lg:col-span-5">
            <CardHeader className="pb-2">
              <CardTitle className="text-base font-semibold">
                Radar Profil Kinerja vs Rata-Rata Tim
              </CardTitle>
              <p className="text-xs text-muted-foreground">
                Perbandingan seimbang antara kualitas layanan, volume tiket, beban aktif, dan output eksternal
              </p>
            </CardHeader>
            <CardContent>
              <LazyECharts
                height={290}
                option={{
                  tooltip: { trigger: 'item' },
                  legend: {
                    data: [admin.name, 'Rata-rata Tim'],
                    bottom: 0,
                  },
                  radar: {
                    radius: '62%',
                    center: ['50%', '46%'],
                    indicator: benchmarkRadar.axes.map((ax) => ({
                      name: ax.name,
                      max: ax.max,
                    })),
                  },
                  series: [
                    {
                      type: 'radar',
                      data: [
                        {
                          value: benchmarkRadar.individual,
                          name: admin.name,
                          areaStyle: { color: 'rgba(14, 165, 233, 0.22)' },
                          lineStyle: { color: '#0284c7', width: 2 },
                          itemStyle: { color: '#0284c7' },
                        },
                        {
                          value: benchmarkRadar.team,
                          name: 'Rata-rata Tim',
                          areaStyle: { color: 'rgba(100, 116, 139, 0.1)' },
                          lineStyle: { color: '#64748b', width: 1.5, type: 'dashed' },
                          itemStyle: { color: '#64748b' },
                        },
                      ],
                    },
                  ],
                }}
              />
            </CardContent>
          </Card>
        </div>

        {/* Row 2 Charts: Services Breakdown + Status/Priority Donut + CSAT & Workload Distributions */}
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          {/* Top Services */}
          <Card className="shadow-sm">
            <CardHeader className="pb-2">
              <CardTitle className="text-base font-semibold flex items-center gap-2">
                <Layers className="w-4 h-4 text-sky-600" />
                <span>Layanan Paling Banyak Ditangani</span>
              </CardTitle>
              <p className="text-xs text-muted-foreground">
                Distribusi tiket berdasarkan sub unit layanan
              </p>
            </CardHeader>
            <CardContent>
              {topServices.length > 0 ? (
                <LazyECharts
                  height={250}
                  option={{
                    tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' } },
                    grid: { left: '3%', right: '8%', bottom: '6%', top: '6%', containLabel: true },
                    xAxis: { type: 'value', minInterval: 1 },
                    yAxis: {
                      type: 'category',
                      inverse: true,
                      data: topServices.map((s) => s.service),
                      axisLabel: { width: 110, overflow: 'truncate', fontSize: 11 },
                    },
                    series: [
                      {
                        name: 'Selesai',
                        type: 'bar',
                        stack: 'svc',
                        barMaxWidth: 20,
                        itemStyle: { color: '#10b981' },
                        data: topServices.map((s) => s.solved),
                      },
                      {
                        name: 'Aktif / Lainnya',
                        type: 'bar',
                        stack: 'svc',
                        barMaxWidth: 20,
                        itemStyle: { color: '#f59e0b' },
                        data: topServices.map((s) => Math.max(0, s.total - s.solved)),
                      },
                    ],
                  }}
                />
              ) : (
                <div className="h-[250px] flex items-center justify-center text-sm text-muted-foreground">
                  Belum ada data layanan pada periode ini.
                </div>
              )}
            </CardContent>
          </Card>

          {/* Priority / Status Composition */}
          <Card className="shadow-sm">
            <CardHeader className="pb-2 flex flex-row items-center justify-between space-y-0">
              <div>
                <CardTitle className="text-base font-semibold">
                  Komposisi Tiket
                </CardTitle>
                <p className="text-xs text-muted-foreground">
                  Berdasarkan {compositionMode === 'priority' ? 'prioritas' : 'status tiket'}
                </p>
              </div>
              <div className="inline-flex rounded-md border border-slate-200 p-0.5 bg-slate-50">
                <button
                  type="button"
                  onClick={() => setCompositionMode('priority')}
                  className={`px-2 py-1 text-[11px] rounded ${
                    compositionMode === 'priority'
                      ? 'bg-white font-semibold shadow-sm text-slate-900'
                      : 'text-slate-600'
                  }`}
                >
                  Prioritas
                </button>
                <button
                  type="button"
                  onClick={() => setCompositionMode('status')}
                  className={`px-2 py-1 text-[11px] rounded ${
                    compositionMode === 'status'
                      ? 'bg-white font-semibold shadow-sm text-slate-900'
                      : 'text-slate-600'
                  }`}
                >
                  Status
                </button>
              </div>
            </CardHeader>
            <CardContent>
              {compositionData.length > 0 ? (
                <LazyECharts
                  height={250}
                  option={{
                    tooltip: { trigger: 'item' },
                    legend: { bottom: 0, textStyle: { fontSize: 11 } },
                    series: [
                      {
                        type: 'pie',
                        radius: ['42%', '70%'],
                        center: ['50%', '43%'],
                        label: { show: false },
                        data: compositionData.map((d) => {
                          const color =
                            compositionMode === 'priority'
                              ? getPriorityColor(d.name)
                              : undefined;

                          return {
                            name: d.name,
                            value: d.value,
                            itemStyle: color ? { color } : undefined,
                          };
                        }),
                      },
                    ],
                  }}
                />
              ) : (
                <div className="h-[250px] flex items-center justify-center text-sm text-muted-foreground">
                  Belum ada tiket pada periode ini.
                </div>
              )}
            </CardContent>
          </Card>

          {/* SLA, CSAT Stars & Workload Distribution */}
          <Card className="shadow-sm">
            <CardHeader className="pb-2">
              <CardTitle className="text-base font-semibold">
                Distribusi CSAT, Beban & Kecepatan SLA
              </CardTitle>
              <p className="text-xs text-muted-foreground">
                Rincian bintang ulasan, skor penilaian beban, dan durasi rata-rata
              </p>
            </CardHeader>
            <CardContent className="space-y-4">
              {/* SLA Duration summary */}
              <div className="grid grid-cols-2 gap-2 text-xs">
                <div className="p-2.5 rounded-lg bg-slate-50 border border-slate-200">
                  <span className="text-slate-500 block">Rata-rata Respon</span>
                  <strong className="text-sm text-slate-900">
                    {formatDuration(sla.avg_response_minutes)}
                  </strong>
                </div>
                <div className="p-2.5 rounded-lg bg-slate-50 border border-slate-200">
                  <span className="text-slate-500 block">Rata-rata Selesai</span>
                  <strong className="text-sm text-slate-900">
                    {formatDuration(sla.avg_resolution_minutes)}
                  </strong>
                </div>
              </div>

              {/* CSAT Stars 5 -> 1 */}
              <div className="space-y-1.5">
                <div className="text-xs font-semibold text-slate-700 flex justify-between">
                  <span>Distribusi Rating CSAT</span>
                  <span className="text-slate-500">{csat.total_reviews} ulasan</span>
                </div>
                {[5, 4, 3, 2, 1].map((star) => {
                  const count = Number(csat.rating_distribution?.[String(star)] ?? 0);

                  const pct =
                    csat.total_reviews > 0
                      ? Math.round((count / csat.total_reviews) * 100)
                      : 0;

                  return (
                    <div key={star} className="flex items-center gap-2 text-xs">
                      <span className="w-8 font-medium text-slate-600">{star} ★</span>
                      <div className="flex-1 h-2 rounded-full bg-slate-100 overflow-hidden">
                        <div
                          className="h-full bg-amber-400 rounded-full"
                          style={{ width: `${pct}%` }}
                        />
                      </div>
                      <span className="w-8 text-right text-slate-600">{count}</span>
                    </div>
                  );
                })}
              </div>

              {/* Workload Scores 5 -> 1 */}
              <div className="space-y-1.5 pt-1 border-t">
                <div className="text-xs font-semibold text-slate-700 flex justify-between">
                  <span>Skor Beban Koordinator (1–5)</span>
                  <span className="text-slate-500">{workload.assessed_count} dinilai</span>
                </div>
                {[5, 4, 3, 2, 1].map((score) => {
                  const count = Number(workload.score_distribution?.[String(score)] ?? 0);

                  const pct =
                    workload.assessed_count > 0
                      ? Math.round((count / workload.assessed_count) * 100)
                      : 0;

                  return (
                    <div key={score} className="flex items-center gap-2 text-xs">
                      <span className="w-8 font-medium text-slate-600">Skor {score}</span>
                      <div className="flex-1 h-2 rounded-full bg-slate-100 overflow-hidden">
                        <div
                          className={`h-full rounded-full ${
                            score >= 4 ? 'bg-rose-500' : 'bg-sky-500'
                          }`}
                          style={{ width: `${pct}%` }}
                        />
                      </div>
                      <span className="w-8 text-right text-slate-600">{count}</span>
                    </div>
                  );
                })}
              </div>
            </CardContent>
          </Card>
        </div>

        {/* Live Work Queue & Coordinator Workload Notes */}
        {(queue.active || queue.queue.length > 0 || queue.paused.length > 0 || workload.recent_notes.length > 0) && (
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <Card className="shadow-sm">
              <CardHeader className="pb-2">
                <CardTitle className="text-base font-semibold flex items-center gap-2">
                  <ListChecks className="w-4 h-4 text-sky-600" />
                  <span>Antrean Kerja Real-Time ({admin.name})</span>
                </CardTitle>
              </CardHeader>
              <CardContent className="space-y-3 text-xs">
                <div className="p-3 rounded-lg border bg-sky-50/50 border-sky-200">
                  <div className="font-semibold text-sky-900 mb-1">Slot Aktif Saat Ini</div>
                  {queue.active ? (
                    <div className="flex items-center justify-between gap-2">
                      <div>
                        <Link
                          href={route('admin.tiket.show', queue.active.id)}
                          className="font-semibold text-sky-700 hover:underline"
                        >
                          #TKT-{queue.active.formatted_id}
                        </Link>
                        <span className="text-slate-600"> · {queue.active.service}</span>
                      </div>
                      <Badge variant="outline" className="text-[10px]">
                        {formatStatusText(queue.active.status)}
                      </Badge>
                    </div>
                  ) : (
                    <span className="text-slate-500">Tidak ada tiket yang sedang memegang slot aktif.</span>
                  )}
                </div>

                {queue.queue.length > 0 && (
                  <div className="space-y-1.5">
                    <div className="font-semibold text-slate-700">
                      Antrean Menunggu ({queue.queue.length})
                    </div>
                    {queue.queue.map((qItem) => (
                      <div
                        key={qItem.id}
                        className="flex items-center justify-between gap-2 p-2 rounded border border-slate-200 bg-white"
                      >
                        <div className="flex items-center gap-2">
                          <span className="font-mono font-bold text-slate-500">
                            #{qItem.position}
                          </span>
                          <Link
                            href={route('admin.tiket.show', qItem.id)}
                            className="font-semibold text-slate-800 hover:text-sky-700 hover:underline"
                          >
                            #TKT-{qItem.formatted_id}
                          </Link>
                          <span className="text-slate-500">{qItem.service}</span>
                        </div>
                        {qItem.urgent && (
                          <Badge className="bg-rose-100 text-rose-800 border-rose-200 text-[10px]">
                            Urgen
                          </Badge>
                        )}
                      </div>
                    ))}
                  </div>
                )}

                {queue.paused.length > 0 && (
                  <div className="text-slate-600">
                    Tiket tertunda (di luar antrean):{' '}
                    {queue.paused.map((p, i) => (
                      <React.Fragment key={p.id}>
                        {i > 0 && ', '}
                        <Link
                          href={route('admin.tiket.show', p.id)}
                          className="text-sky-700 hover:underline font-medium"
                        >
                          #TKT-{p.formatted_id}
                        </Link>
                      </React.Fragment>
                    ))}
                  </div>
                )}
              </CardContent>
            </Card>

            <Card className="shadow-sm">
              <CardHeader className="pb-2">
                <CardTitle className="text-base font-semibold flex items-center gap-2">
                  <Gauge className="w-4 h-4 text-rose-500" />
                  <span>Catatan Penilaian Beban Kerja</span>
                </CardTitle>
              </CardHeader>
              <CardContent className="space-y-2.5 text-xs">
                {workload.recent_notes.length > 0 ? (
                  workload.recent_notes.map((n) => (
                    <div
                      key={n.ticket_id}
                      className="p-2.5 rounded-lg border border-slate-200 bg-slate-50/70 space-y-1"
                    >
                      <div className="flex items-center justify-between gap-2">
                        <Link
                          href={route('admin.tiket.show', n.ticket_id)}
                          className="font-semibold text-slate-800 hover:text-sky-700 hover:underline truncate"
                        >
                          #TKT-{n.formatted_id} · {n.ticket_title}
                        </Link>
                        <div className="flex items-center gap-1.5 shrink-0">
                          <Badge
                            className={`text-[10px] ${
                              n.score >= 4
                                ? 'bg-rose-100 text-rose-800 border-rose-200'
                                : 'bg-sky-100 text-sky-800 border-sky-200'
                            }`}
                          >
                            Skor {n.score}/5
                          </Badge>
                          {n.effort_hours !== null && (
                            <span className="text-slate-600 font-medium">
                              {n.effort_hours}j
                            </span>
                          )}
                        </div>
                      </div>
                      {n.note && <p className="text-slate-700">{n.note}</p>}
                      <div className="text-[11px] text-slate-400">
                        Dinilai oleh {n.assessor_name}
                        {n.assessed_at ? ` · ${n.assessed_at}` : ''}
                      </div>
                    </div>
                  ))
                ) : (
                  <div className="py-6 text-center text-muted-foreground">
                    Belum ada catatan penilaian beban koordinator pada periode ini.
                  </div>
                )}
              </CardContent>
            </Card>
          </div>
        )}

        {/* Interactive Detail Tabs: Tiket / Ulasan CSAT / Platform Eksternal */}
        <Card className="shadow-sm">
          <Tabs defaultValue="tickets" className="w-full">
            <CardHeader className="pb-3 border-b flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <TabsList className="grid w-full sm:w-auto grid-cols-3">
                <TabsTrigger value="tickets" className="gap-1.5 text-xs sm:text-sm">
                  <TicketIcon className="w-4 h-4" />
                  <span>Tiket ({ticketsSummary.total})</span>
                </TabsTrigger>
                <TabsTrigger value="csat" className="gap-1.5 text-xs sm:text-sm">
                  <MessageSquare className="w-4 h-4" />
                  <span>Ulasan CSAT ({csat.total_reviews})</span>
                </TabsTrigger>
                <TabsTrigger value="external" className="gap-1.5 text-xs sm:text-sm">
                  <Globe className="w-4 h-4" />
                  <span>Platform Eksternal ({external.total})</span>
                </TabsTrigger>
              </TabsList>
            </CardHeader>

            {/* Tab 1: Tickets */}
            <TabsContent value="tickets" className="m-0">
              <div className="p-4 border-b bg-slate-50/50 flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-1.5">
                  {ticketFilterPills.map((pill) => (
                    <button
                      key={pill.key}
                      type="button"
                      onClick={() => setTicketFilterMode(pill.key)}
                      className={`px-2.5 py-1 rounded-full text-xs border transition-colors ${
                        ticketFilterMode === pill.key
                          ? 'bg-slate-900 text-white border-slate-900'
                          : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'
                      }`}
                    >
                      {pill.label}
                    </button>
                  ))}
                </div>

                <input
                  type="text"
                  placeholder="Cari ID tiket, judul, pemohon, layanan..."
                  className="w-full md:w-64 rounded-md border border-input bg-white text-xs h-8 px-3"
                  value={ticketSearch}
                  onChange={(e) => setTicketSearch(e.target.value)}
                />
              </div>

              <div className="overflow-x-auto">
                <table className="w-full text-sm text-left">
                  <thead className="bg-slate-50 text-slate-700 font-semibold text-xs border-b">
                    <tr>
                      <th className="py-3 px-4">ID Tiket</th>
                      <th className="py-3 px-4">Judul & Layanan</th>
                      <th className="py-3 px-4">Pemohon</th>
                      <th className="py-3 px-3 text-center">Status</th>
                      <th className="py-3 px-3 text-center">Prioritas</th>
                      <th className="py-3 px-3 text-center">SLA</th>
                      <th className="py-3 px-3 text-center">Beban</th>
                      <th className="py-3 px-3 text-center">CSAT</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 text-xs">
                    {filteredTickets.map((t) => (
                      <tr key={t.id} className="hover:bg-slate-50/70">
                        <td className="py-3 px-4 font-mono whitespace-nowrap">
                          <Link
                            href={route('admin.tiket.show', t.id)}
                            className="font-semibold text-sky-700 hover:underline"
                          >
                            #TKT-{t.formatted_id}
                          </Link>
                          <div className="text-[11px] text-slate-400">
                            {t.created_at_label}
                          </div>
                        </td>
                        <td className="py-3 px-4">
                          <p className="font-medium text-slate-900 line-clamp-1">
                            {t.title}
                          </p>
                          <p className="text-[11px] text-slate-500">
                            {t.unit_nama} · {t.layanan_nama}
                            {t.revision_count > 0 ? ` · ${t.revision_count}x revisi` : ''}
                          </p>
                        </td>
                        <td className="py-3 px-4">
                          <p className="text-slate-800">{t.requester_name}</p>
                          <p className="text-[11px] text-slate-400">{t.divisi_nama}</p>
                        </td>
                        <td className="py-3 px-3 text-center">
                          <Badge
                            variant="outline"
                            className={`text-[11px] ${getTicketStatusBadgeClass(
                              t.normalized_status
                            )}`}
                          >
                            {formatStatusText(t.status)}
                          </Badge>
                        </td>
                        <td className="py-3 px-3 text-center">
                          <Badge variant="outline" className="text-[11px] bg-slate-100 text-slate-700 border-slate-200">
                            {t.priority}
                          </Badge>
                        </td>
                        <td className="py-3 px-3 text-center">
                          {t.sla_status === 'breached' ? (
                            <span className="inline-flex items-center gap-1 text-rose-600 font-semibold">
                              <AlertTriangle className="w-3.5 h-3.5" />
                              Terlambat
                            </span>
                          ) : t.sla_status === 'on_time' ? (
                            <span className="text-emerald-600 font-semibold">Sesuai</span>
                          ) : t.sla_status === 'paused' ? (
                            <span className="text-amber-600">Dijeda</span>
                          ) : t.sla_status === 'in_progress' ? (
                            <span className="text-blue-600">Berjalan</span>
                          ) : (
                            <span className="text-slate-400">-</span>
                          )}
                        </td>
                        <td className="py-3 px-3 text-center">
                          {t.workload_score !== null ? (
                            <span
                              className={`font-semibold ${
                                t.workload_score >= 4 ? 'text-rose-600' : 'text-slate-700'
                              }`}
                            >
                              {t.workload_score}/5
                              {t.workload_effort_hours !== null
                                ? ` (${t.workload_effort_hours}j)`
                                : ''}
                            </span>
                          ) : (
                            <span className="text-slate-400">-</span>
                          )}
                        </td>
                        <td className="py-3 px-3 text-center">
                          {t.csat_rating !== null ? (
                            <span className="inline-flex items-center gap-1 font-semibold text-amber-600">
                              <Star className="w-3.5 h-3.5 fill-amber-400 text-amber-400" />
                              {t.csat_rating}
                            </span>
                          ) : (
                            <span className="text-slate-400">-</span>
                          )}
                        </td>
                      </tr>
                    ))}

                    {filteredTickets.length === 0 && (
                      <tr>
                        <td colSpan={8} className="py-10 text-center text-muted-foreground">
                          Tidak ada tiket yang cocok dengan filter ini.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              </div>
            </TabsContent>

            {/* Tab 2: CSAT Reviews */}
            <TabsContent value="csat" className="m-0 p-4 space-y-3">
              {csat.reviews.length > 0 ? (
                csat.reviews.map((rev) => (
                  <div
                    key={rev.id}
                    className="p-3.5 rounded-lg border bg-slate-50/70 space-y-2"
                  >
                    <div className="flex items-start justify-between gap-2">
                      <div>
                        <div className="flex items-center gap-2">
                          <span className="font-semibold text-sm text-slate-900">
                            {rev.user_name}
                          </span>
                          <Badge variant="outline" className="text-[10px]">
                            {rev.divisi_nama}
                          </Badge>
                        </div>
                        <p className="text-xs text-slate-500 mt-0.5">
                          <Link
                            href={route('admin.tiket.show', rev.ticket_raw_id)}
                            className="text-sky-700 hover:underline font-medium"
                          >
                            #TKT-{rev.ticket_id}
                          </Link>{' '}
                          • {rev.layanan_nama} • {rev.ticket_title}
                        </p>
                      </div>
                      <div className="flex items-center gap-0.5 shrink-0">
                        {[1, 2, 3, 4, 5].map((s) => (
                          <Star
                            key={s}
                            className={`w-3.5 h-3.5 ${
                              s <= rev.rating
                                ? 'text-amber-400 fill-amber-400'
                                : 'text-slate-200'
                            }`}
                          />
                        ))}
                      </div>
                    </div>

                    {rev.komentar ? (
                      <div className="p-2.5 bg-white rounded border border-slate-200 text-xs text-slate-700 italic">
                        "{rev.komentar}"
                      </div>
                    ) : (
                      <p className="text-xs text-slate-400 italic">
                        Tidak ada komentar tertulis
                      </p>
                    )}

                    <div className="text-[11px] text-slate-400 flex items-center gap-1">
                      <Clock className="w-3 h-3" /> {rev.created_at}
                    </div>
                  </div>
                ))
              ) : (
                <div className="py-10 text-center text-sm text-muted-foreground">
                  Belum ada ulasan CSAT untuk {admin.name} pada periode ini.
                </div>
              )}
            </TabsContent>

            {/* Tab 3: Multi-Platform External Outputs */}
            <TabsContent value="external" className="m-0 p-4 space-y-4">
              <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-1.5">
                  <button
                    type="button"
                    onClick={() => setSelectedSource('all')}
                    className={`px-3 py-1 rounded-full text-xs border transition-colors ${
                      selectedSource === 'all'
                        ? 'bg-cyan-700 text-white border-cyan-700'
                        : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'
                    }`}
                  >
                    Semua Platform ({external.total})
                  </button>
                  {external.by_source.map((src) => (
                    <button
                      key={src.source}
                      type="button"
                      onClick={() => setSelectedSource(src.source)}
                      className={`px-3 py-1 rounded-full text-xs border transition-colors ${
                        selectedSource === src.source
                          ? 'bg-cyan-700 text-white border-cyan-700'
                          : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'
                      }`}
                    >
                      {src.label} ({src.total})
                    </button>
                  ))}
                </div>

                <Button
                  size="sm"
                  onClick={() => setOutputDialogOpen(true)}
                  className="bg-cyan-600 hover:bg-cyan-700 text-white shrink-0"
                >
                  <PlusCircle className="w-4 h-4 mr-1.5" />
                  Catat Platform Lain
                </Button>
              </div>

              {/* Per-Platform Summary Badges */}
              {external.by_source.length > 0 && (
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                  {external.by_source.map((src) => (
                    <div
                      key={src.source}
                      className="p-3 rounded-lg border border-cyan-100 bg-cyan-50/40 space-y-1.5"
                    >
                      <div className="flex items-center justify-between">
                        <span className="text-sm font-semibold text-slate-900">
                          {src.label}
                        </span>
                        <Badge className="bg-cyan-700 text-white hover:bg-cyan-700 text-xs">
                          {src.total}
                        </Badge>
                      </div>
                      <div className="flex flex-wrap gap-1">
                        {src.categories.map((cat) => (
                          <Badge
                            key={cat.category}
                            variant="outline"
                            className="text-[11px] bg-white text-slate-700 border-slate-300"
                          >
                            {cat.category}: {cat.count}
                          </Badge>
                        ))}
                      </div>
                    </div>
                  ))}
                </div>
              )}

              {/* External Items List */}
              <div className="space-y-2.5">
                {filteredExternalItems.map((item) => (
                  <div
                    key={item.id}
                    className="p-3.5 rounded-lg border border-slate-200 bg-white flex items-start justify-between gap-3"
                  >
                    <div className="space-y-1 min-w-0">
                      <div className="flex flex-wrap items-center gap-1.5">
                        <Badge
                          variant="outline"
                          className="text-[11px] bg-cyan-50 text-cyan-800 border-cyan-200"
                        >
                          {item.source_label}
                        </Badge>
                        <Badge variant="outline" className="text-[11px] bg-slate-100 text-slate-700 border-slate-200">
                          {item.category}
                        </Badge>
                        {item.is_manual && (
                          <Badge
                            variant="outline"
                            className="text-[10px] border-violet-200 bg-violet-50 text-violet-700"
                          >
                            Input Manual
                          </Badge>
                        )}
                        <span className="text-[11px] text-slate-500">
                          {formatShortDate(item.published_at)}
                        </span>
                      </div>

                      {isSafeExternalUrl(item.url) ? (
                        <a
                          href={item.url}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="text-sm font-semibold text-slate-900 hover:text-cyan-700 flex items-start gap-1.5"
                        >
                          <span>{item.title}</span>
                          <ExternalLink className="w-3.5 h-3.5 mt-1 shrink-0 text-cyan-600" />
                        </a>
                      ) : (
                        <p className="text-sm font-semibold text-slate-900">
                          {item.title}
                        </p>
                      )}

                      {item.excerpt && (
                        <p className="text-xs text-slate-600 line-clamp-2">
                          {item.excerpt}
                        </p>
                      )}
                    </div>

                    {item.is_manual && (
                      <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        disabled={deletingItemId === item.id}
                        onClick={() => handleDeleteManualExternal(item.id)}
                        className="text-rose-600 hover:text-rose-700 hover:bg-rose-50 shrink-0 h-8 w-8 p-0"
                        title="Hapus catatan manual ini"
                      >
                        <Trash2 className="w-4 h-4" />
                      </Button>
                    )}
                  </div>
                ))}

                {filteredExternalItems.length === 0 && (
                  <div className="py-10 text-center text-sm text-muted-foreground">
                    Belum ada aktivitas platform eksternal yang tercatat untuk {admin.name} pada periode ini.
                  </div>
                )}
              </div>
            </TabsContent>
          </Tabs>
        </Card>
      </div>

      <ExternalOutputFormDialog
        open={outputDialogOpen}
        onOpenChange={setOutputDialogOpen}
        platformOptions={platformOptions}
        operators={switcherOptions}
        defaultAdminId={admin.id}
        onSaved={() => router.reload({ only: ['detail'] })}
      />
    </AdminLayout>
  );
}