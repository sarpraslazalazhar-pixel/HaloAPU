import React, { useState, useEffect, useRef } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import axios from 'axios';
import toast from 'react-hot-toast';
import AdminLayout from '@/Layouts/AdminLayout';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from '@/Components/ui/dialog';
import LazyECharts from '@/Components/Charts/LazyECharts';
import ExternalOutputFormDialog, {
  type PlatformOption,
} from '@/Components/Laporan/ExternalOutputFormDialog';
import OperatorAvatar from '@/Components/Laporan/OperatorAvatar';
import {
  Users,
  Clock,
  CheckCircle2,
  Star,
  Printer,
  Download,
  Filter,
  Search,
  MessageSquare,
  AlertTriangle,
  Flame,
  UserCheck,
  Globe,
  Newspaper,
  RefreshCw,
  Link2,
  ExternalLink,
  Trash2,
  BarChart3,
  PlusCircle,
} from 'lucide-react';

interface OperatorStat {
  id: number;
  name: string;
  username: string;
  email: string;
  no_wa: string | null;
  avatar_url?: string | null;
  roles: string[];
  units: string[];
  sub_units: string[];
  total_tickets: number;
  active_tickets: number;
  solved_tickets: number;
  rejected_tickets: number;
  open_tickets: number;
  total_resolved: number;
  resolution_breaches: number;
  response_breaches: number;
  total_breaches: number;
  resolution_compliance: number | null;
  avg_rating: number | null;
  total_reviews: number;
  external_publications: number;
  external_berita: number;
  external_artikel: number;
  workload_avg_score?: number | null;
  workload_effort_hours?: number;
  external_by_source?: { source: string; label: string; total: number }[];
  performance_status?: {
    status_key: string;
    label: string;
    tone: string;
  };
}

interface UnmatchedExternalAuthor {
  author_name: string;
  normalized_author_name: string;
  total: number;
  berita: number;
  artikel: number;
  latest_published_at: string | null;
}

interface ExternalPublicationsMeta {
  source: string;
  total: number;
  berita: number;
  artikel: number;
  matched: number;
  unmatched: number;
  last_synced_at: string | null;
  unmatched_authors: UnmatchedExternalAuthor[];
  sources?: {
    source: string;
    label: string;
    total: number;
    matched: number;
    unmatched: number;
  }[];
}

interface ExternalPublicationItem {
  id: number;
  source?: string;
  source_label?: string;
  is_manual?: boolean;
  category: string;
  title: string;
  url: string;
  excerpt: string | null;
  author_name: string | null;
  published_at: string | null;
  match_source: string | null;
}

interface AdminOption {
  id: number;
  name: string;
  username: string;
}

interface ExternalAuthorAliasItem {
  id: number;
  author_name: string;
  normalized_author_name: string;
  admin_id: number;
  admin?: AdminOption | null;
}

interface ExternalPublicationsListResponse {
  data?: ExternalPublicationItem[];
}

interface ChannelProgressEntry {
  start_page: number;
  end_page: number;
  last_page: number;
  has_more: boolean;
  next_page: number | null;
}

interface ExternalPublicationSyncResponse {
  message?: string;
  data?: {
    fetched: number;
    created: number;
    updated: number;
    matched: number;
    unmatched: number;
    has_more?: boolean;
    channel_progress?: Record<string, ChannelProgressEntry>;
  };
}

interface ExternalAuthorAliasesResponse {
  aliases?: ExternalAuthorAliasItem[];
  unmatched_authors?: UnmatchedExternalAuthor[];
  admins?: AdminOption[];
}

interface StoreAliasResponse {
  message?: string;
  rematched_count?: number;
}

interface DeleteAliasResponse {
  deleted?: boolean;
  rematched_count?: number;
}

interface ApiErrorResponse {
  message?: string;
}

interface ReviewItem {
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

interface Props {
  filters: {
    year?: string;
    month?: string;
    date_from?: string;
    date_to?: string;
    unit_id?: string;
    sub_unit_id?: string;
    search?: string;
  };
  units: { id: number; nama_unit: string }[];
  subUnits: { id: number; unit_id: number; nama_layanan: string }[];
  operators: OperatorStat[];
  summary: {
    totalOperators: number;
    activeOperators?: number;
    totalAssigned: number;
    totalActive: number;
    totalSolved: number;
    totalRejected?: number;
    totalReviews?: number;
    totalExternalPublications?: number;
    totalExternalBerita?: number;
    totalExternalArtikel?: number;
    avgActivePerOperator: number;
    overallAvgRating: number;
    avgCompliance?: number | null;
  };
  externalPublications?: ExternalPublicationsMeta;
  platformOptions?: PlatformOption[];
  workloadChartData: { name: string; active: number; solved: number }[];
  performanceChartData: { name: string; sla: number | null; rating: number | null }[];
}

interface EChartsTooltipParam {
  axisValueLabel?: string;
  name?: string;
  marker?: string;
  seriesName?: string;
  value?: number | string | null;
  seriesType?: string;
}

function escapeHtml(text: string): string {
  return text
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

function getTopBadgeLabel(count: number): string {
  if (count === 0) return '0 Individu';

  return count < 10 ? `${count} Individu Aktif` : 'Top 10 Individu';
}

function formatPerformanceTooltip(
  params: EChartsTooltipParam | EChartsTooltipParam[]
): string {
  const items = Array.isArray(params) ? params : [params];

  if (items.length === 0) return '';

  const first = items[0];
  const title = escapeHtml(String(first.axisValueLabel ?? first.name ?? ''));

  const rows = items.map((item) => {
    const val = item.value;

    const isNumeric =
      val !== null &&
      val !== undefined &&
      val !== '' &&
      val !== '-' &&
      Number.isFinite(Number(val));

    const formatted = isNumeric
      ? item.seriesType === 'bar'
        ? `${val}%`
        : `${val} / 5.0`
      : '-';

    const seriesName = escapeHtml(String(item.seriesName ?? ''));

    return `<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;"><span>${item.marker ?? ''}${seriesName}</span><strong>${formatted}</strong></div>`;
  });

  return `<div style="font-weight:600;margin-bottom:4px;">${title}</div>${rows.join('')}`;
}

function formatSyncTimestamp(iso: string | null | undefined): string {
  if (!iso) return 'Belum pernah disinkronkan';

  const parsed = new Date(iso);

  if (Number.isNaN(parsed.getTime())) return iso;

  return parsed.toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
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

function getStatusBadgeClass(tone: string | undefined): string {
  switch (tone) {
    case 'rose':
      return 'bg-rose-50 text-rose-700 border-rose-200';
    case 'amber':
      return 'bg-amber-50 text-amber-800 border-amber-200';
    case 'emerald':
      return 'bg-emerald-50 text-emerald-700 border-emerald-200';
    case 'sky':
      return 'bg-sky-50 text-sky-700 border-sky-200';
    default:
      return 'bg-slate-100 text-slate-600 border-slate-200';
  }
}

export default function KinerjaOperator({
  filters,
  units,
  subUnits: initialSubUnits,
  operators,
  summary,
  externalPublications,
  platformOptions = [],
  workloadChartData,
  performanceChartData,
}: Props) {
  const filteredWorkloadData = (workloadChartData ?? []).filter(
    (d) => d.active > 0 || d.solved > 0
  );

  const filteredPerformanceData = (performanceChartData ?? []).filter(
    (d) => d.sla !== null || d.rating !== null
  );

  const [year, setYear] = useState(filters?.year || new Date().getFullYear().toString());
  const [month, setMonth] = useState(filters?.month || '');
  const [dateFrom, setDateFrom] = useState(filters?.date_from || '');
  const [dateTo, setDateTo] = useState(filters?.date_to || '');
  const [unitId, setUnitId] = useState(filters?.unit_id || '');
  const [subUnitId, setSubUnitId] = useState(filters?.sub_unit_id || '');
  const [search, setSearch] = useState(filters?.search || '');
  const [subUnits, setSubUnits] = useState(initialSubUnits || []);
  const [showFilter, setShowFilter] = useState(false);
  const [exporting, setExporting] = useState(false);
  // Modal Review States
  const [selectedOperator, setSelectedOperator] = useState<OperatorStat | null>(null);
  const [reviews, setReviews] = useState<ReviewItem[]>([]);
  const [loadingReviews, setLoadingReviews] = useState(false);
  const [modalOpen, setModalOpen] = useState(false);

  // External Publications & Alias States
  const [syncingExternal, setSyncingExternal] = useState(false);
  const [fullSyncProgress, setFullSyncProgress] = useState<string | null>(null);
  const fullSyncAbortRef = useRef(false);
  const [outputDialogOpen, setOutputDialogOpen] = useState(false);
  const [pubModalOpen, setPubModalOpen] = useState(false);
  const [selectedPubOperator, setSelectedPubOperator] = useState<OperatorStat | null>(null);
  const [operatorPublications, setOperatorPublications] = useState<ExternalPublicationItem[]>([]);
  const [loadingPublications, setLoadingPublications] = useState(false);
  const [aliasModalOpen, setAliasModalOpen] = useState(false);
  const [loadingAliases, setLoadingAliases] = useState(false);
  const [aliases, setAliases] = useState<ExternalAuthorAliasItem[]>([]);
  const [unmatchedAuthors, setUnmatchedAuthors] = useState<UnmatchedExternalAuthor[]>([]);
  const [adminOptions, setAdminOptions] = useState<AdminOption[]>([]);
  const [aliasAuthorName, setAliasAuthorName] = useState('');
  const [aliasAdminId, setAliasAdminId] = useState('');
  const [savingAlias, setSavingAlias] = useState(false);
  const [deletingAliasId, setDeletingAliasId] = useState<number | null>(null);

  useEffect(() => {
    if (unitId && (!subUnits || subUnits.length === 0)) {
      fetch(`/api/sub-units/${unitId}`)
        .then((r) => r.json())
        .then(setSubUnits);
    }
  }, []);

  const buildFilterParams = (includeSearch: boolean): Record<string, string> => {
    const entries: Array<[string, string]> = [
      ['year', year],
      ['month', month],
      ['date_from', dateFrom],
      ['date_to', dateTo],
      ['unit_id', unitId],
      ['sub_unit_id', subUnitId],
    ];

    if (includeSearch) {
      entries.push(['search', search]);
    }

    return Object.fromEntries(entries.filter(([, value]) => value !== ''));
  };

  const applyFilter = () => {
    router.get(route('admin.laporan.operator'), buildFilterParams(true), { preserveState: true });
  };

  const handleReset = () => {
    router.get(route('admin.laporan.operator'));
  };

  const handleExportExcel = () => {
    setExporting(true);
    const qs = new URLSearchParams(buildFilterParams(true)).toString();
    const url = `/admin/laporan/kinerja-operator/export` + (qs ? '?' + qs : '');
    window.location.href = url;
    setTimeout(() => {
      setExporting(false);
    }, 5000);
  };

  const handleExportPdf = async () => {
    setExporting(true);

    try {
      const qs = new URLSearchParams(buildFilterParams(true)).toString();
      const url = `/admin/laporan/kinerja-operator/export-pdf` + (qs ? '?' + qs : '');
      const response = await fetch(url);

      if (!response.ok) {
        const data = await response.json();

        if (data.error) {
          alert(data.error);
        } else {
          alert('Terjadi kesalahan saat membuat PDF');
        }

        setExporting(false);

        return;
      }

      const blob = await response.blob();
      const downloadUrl = window.URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = downloadUrl;
      link.download = `laporan-kinerja-individu-${new Date().getTime()}.pdf`;
      document.body.appendChild(link);
      link.click();
      window.URL.revokeObjectURL(downloadUrl);
      document.body.removeChild(link);
    } catch (error) {
      alert('Gagal mengunduh PDF: ' + (error instanceof Error ? error.message : 'Unknown error'));
    } finally {
      setExporting(false);
    }
  };

  const handleOpenReviews = async (operator: OperatorStat) => {
    setSelectedOperator(operator);
    setModalOpen(true);
    setLoadingReviews(true);

    try {
      const qs = new URLSearchParams(buildFilterParams(false)).toString();

      const res = await fetch(
        route('admin.laporan.operator.ulasan', operator.id) + (qs ? '?' + qs : '')
      );

      const data = await res.json();

      setReviews(data.reviews || []);
    } catch {
      setReviews([]);
    } finally {
      setLoadingReviews(false);
    }
  };

  const handleSyncExternal = async () => {
    if (syncingExternal) return;

    setSyncingExternal(true);

    try {
      const res = await axios.post<ExternalPublicationSyncResponse>(
        route('admin.api.external-publications.sync'),
        { max_pages: 5 }
      );

      const stats = res.data?.data;

      if (stats) {
        toast.success(
          `Sinkronisasi selesai: ${stats.fetched} diambil (${stats.created} baru, ${stats.updated} diperbarui, ${stats.matched} cocok).`
        );
      } else {
        toast.success(res.data?.message || 'Sinkronisasi publikasi eksternal selesai.');
      }

      router.reload({ only: ['operators', 'summary', 'externalPublications'] });
    } catch (err) {
      const msg = axios.isAxiosError<ApiErrorResponse>(err)
        ? err.response?.data?.message || err.message
        : err instanceof Error
          ? err.message
          : 'Gagal menyinkronkan publikasi eksternal.';

      toast.error(msg || 'Gagal menyinkronkan publikasi eksternal.');
    } finally {
      setSyncingExternal(false);
    }
  };

  const handleFullSyncExternal = async () => {
    if (syncingExternal) return;

    fullSyncAbortRef.current = false;
    setSyncingExternal(true);

    let totalFetched = 0;
    let totalCreated = 0;
    let totalUpdated = 0;

    try {
      const channels = ['berita', 'artikel'];

      for (const ch of channels) {
        let nextPage: number | null = 1;

        while (nextPage !== null && !fullSyncAbortRef.current) {
          setFullSyncProgress(`Sinkron ${ch} mulai hal. ${nextPage}...`);

          const response: { data?: ExternalPublicationSyncResponse } =
            await axios.post<ExternalPublicationSyncResponse>(
              route('admin.api.external-publications.sync'),
              {
                channels: [ch],
                start_page: nextPage,
                max_pages: 10,
                full: true,
              }
            );

          const stats = response.data?.data;

          if (!stats) {
            break;
          }

          totalFetched += stats.fetched ?? 0;
          totalCreated += stats.created ?? 0;
          totalUpdated += stats.updated ?? 0;

          const chProgress: ChannelProgressEntry | undefined =
            stats.channel_progress?.[ch];

          if (chProgress) {
            setFullSyncProgress(
              `${ch}: hal. ${chProgress.end_page}/${chProgress.last_page} (${totalFetched} item)`
            );
          }

          nextPage =
            chProgress?.has_more && chProgress.next_page
              ? chProgress.next_page
              : null;
        }

        if (fullSyncAbortRef.current) {
          break;
        }
      }

      if (fullSyncAbortRef.current) {
        toast.success(
          `Sinkronisasi dihentikan sementara: ${totalFetched} item diproses (${totalCreated} baru, ${totalUpdated} diperbarui).`
        );
      } else {
        toast.success(
          `Sinkronisasi penuh selesai: ${totalFetched} item diproses (${totalCreated} baru, ${totalUpdated} diperbarui).`
        );
      }

      router.reload({ only: ['operators', 'summary', 'externalPublications'] });
    } catch (err) {
      const msg = axios.isAxiosError<ApiErrorResponse>(err)
        ? err.response?.data?.message || err.message
        : err instanceof Error
          ? err.message
          : 'Gagal menjalankan sinkronisasi penuh.';

      toast.error(msg || 'Gagal menjalankan sinkronisasi penuh.');
    } finally {
      setFullSyncProgress(null);
      setSyncingExternal(false);
    }
  };

  const handleStopFullSync = () => {
    fullSyncAbortRef.current = true;
    setFullSyncProgress('Menghentikan setelah batch ini selesai...');
  };

  const handleOpenOperatorPublications = async (operator: OperatorStat) => {
    setSelectedPubOperator(operator);
    setPubModalOpen(true);
    setLoadingPublications(true);

    try {
      const periodParams = buildFilterParams(false);

      const res = await axios.get<ExternalPublicationsListResponse>(
        route('admin.api.external-publications.index'),
        {
          params: {
            source: 'all',
            admin_id: operator.id,
            per_page: 50,
            year: periodParams.year,
            month: periodParams.month,
            date_from: periodParams.date_from,
            date_to: periodParams.date_to,
          },
        }
      );

      setOperatorPublications(res.data?.data || []);
    } catch (err) {
      const msg = axios.isAxiosError<ApiErrorResponse>(err)
        ? err.response?.data?.message || err.message
        : err instanceof Error
          ? err.message
          : 'Gagal memuat daftar publikasi individu.';

      toast.error(msg || 'Gagal memuat daftar publikasi individu.');
      setOperatorPublications([]);
    } finally {
      setLoadingPublications(false);
    }
  };

  const loadAliases = async () => {
    setLoadingAliases(true);

    try {
      const res = await axios.get<ExternalAuthorAliasesResponse>(
        route('admin.api.external-publications.aliases.index')
      );

      setAliases(res.data?.aliases || []);
      setUnmatchedAuthors(res.data?.unmatched_authors || []);
      setAdminOptions(res.data?.admins || []);
    } catch (err) {
      const msg = axios.isAxiosError<ApiErrorResponse>(err)
        ? err.response?.data?.message || err.message
        : err instanceof Error
          ? err.message
          : 'Gagal memuat daftar alias penulis.';

      toast.error(msg || 'Gagal memuat daftar alias penulis.');
    } finally {
      setLoadingAliases(false);
    }
  };

  const handleOpenAliases = () => {
    setAliasModalOpen(true);
    void loadAliases();
  };

  const handleSaveAlias = async (e: React.FormEvent) => {
    e.preventDefault();

    const cleanAuthor = aliasAuthorName.trim();

    if (!cleanAuthor || !aliasAdminId || savingAlias) return;

    setSavingAlias(true);

    try {
      const res = await axios.post<StoreAliasResponse>(
        route('admin.api.external-publications.aliases.store'),
        {
          author_name: cleanAuthor,
          admin_id: Number(aliasAdminId),
        }
      );

      const rematched = res.data?.rematched_count ?? 0;

      toast.success(`Alias tersimpan (${rematched} publikasi dicocokkan ulang).`);
      setAliasAuthorName('');
      setAliasAdminId('');

      await loadAliases();
      router.reload({ only: ['operators', 'summary', 'externalPublications'] });
    } catch (err) {
      const msg = axios.isAxiosError<ApiErrorResponse>(err)
        ? err.response?.data?.message || err.message
        : err instanceof Error
          ? err.message
          : 'Gagal menyimpan alias penulis.';

      toast.error(msg || 'Gagal menyimpan alias penulis.');
    } finally {
      setSavingAlias(false);
    }
  };

  const handleDeleteAlias = async (aliasId: number) => {
    if (deletingAliasId !== null) return;

    setDeletingAliasId(aliasId);

    try {
      const res = await axios.delete<DeleteAliasResponse>(
        route('admin.api.external-publications.aliases.destroy', aliasId)
      );

      const rematched = res.data?.rematched_count ?? 0;

      toast.success(`Alias dihapus (${rematched} publikasi diperbarui).`);

      await loadAliases();
      router.reload({ only: ['operators', 'summary', 'externalPublications'] });
    } catch (err) {
      const msg = axios.isAxiosError<ApiErrorResponse>(err)
        ? err.response?.data?.message || err.message
        : err instanceof Error
          ? err.message
          : 'Gagal menghapus alias penulis.';

      toast.error(msg || 'Gagal menghapus alias penulis.');
    } finally {
      setDeletingAliasId(null);
    }
  };

  const months = [
    { value: '', label: 'Semua Bulan' },
    ...Array.from({ length: 12 }, (_, i) => ({
      value: String(i + 1),
      label: new Date(0, i).toLocaleString('id', { month: 'long' }),
    })),
  ];

  const years = Array.from({ length: 5 }, (_, i) => ({
    value: String(new Date().getFullYear() - i),
    label: String(new Date().getFullYear() - i),
  }));

  return (
    <AdminLayout title="Laporan Kinerja Individu">
      <Head title="Laporan Kinerja Individu" />

      <div className="space-y-6">
        {/* Header & Actions */}
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 print:hidden">
          <div>
            <div className="flex items-center gap-2">
              <span className="p-2 bg-sky-500/10 text-sky-600 rounded-lg">
                <UserCheck className="w-5 h-5" />
              </span>
              <h1 className="text-2xl font-bold tracking-tight">Laporan Kinerja Individu</h1>
            </div>
            <p className="text-sm text-muted-foreground mt-1">
              Pemantauan beban tiket berjalan, tingkat penyelesaian, kepatuhan SLA, serta kepuasan pengguna (CSAT) per individu.
            </p>
          </div>

          <div className="flex items-center gap-2 flex-wrap">
            <Button variant="outline" onClick={() => setShowFilter(!showFilter)}>
              <Filter className="w-4 h-4 mr-2" />
              {showFilter ? 'Sembunyikan Filter' : 'Filter Laporan'}
            </Button>
            <Button variant="outline" onClick={handleExportPdf} disabled={exporting}>
              <Printer className="w-4 h-4 mr-2" /> {exporting ? 'Membuat PDF...' : 'Export PDF'}
            </Button>
            <Button
              variant="default"
              onClick={handleExportExcel}
              disabled={exporting}
              className="bg-emerald-600 hover:bg-emerald-700 text-white"
            >
              <Download className={`w-4 h-4 mr-2 ${exporting ? 'animate-bounce' : ''}`} />{' '}
              {exporting ? 'Mengunduh...' : 'Export Excel'}
            </Button>
          </div>
        </div>

        {/* Filter Panel */}
        {showFilter && (
          <Card className="bg-slate-50/70 border-dashed print:hidden">
            <CardContent className="p-4 grid grid-cols-1 md:grid-cols-3 lg:grid-cols-4 gap-4">
              <div className="space-y-1.5">
                <label className="text-xs font-semibold text-slate-700">Tahun</label>
                <select
                  className="w-full rounded-md border-input bg-background text-sm h-9 px-3"
                  value={year}
                  onChange={(e) => setYear(e.target.value)}
                >
                  {years.map((y) => (
                    <option key={y.value} value={y.value}>
                      {y.label}
                    </option>
                  ))}
                </select>
              </div>

              <div className="space-y-1.5">
                <label className="text-xs font-semibold text-slate-700">Bulan</label>
                <select
                  className="w-full rounded-md border-input bg-background text-sm h-9 px-3"
                  value={month}
                  onChange={(e) => setMonth(e.target.value)}
                >
                  {months.map((m) => (
                    <option key={m.value} value={m.value}>
                      {m.label}
                    </option>
                  ))}
                </select>
              </div>

              <div className="space-y-1.5 md:col-span-2">
                <label className="text-xs font-semibold text-slate-700">Rentang Tanggal (Opsional)</label>
                <div className="flex items-center gap-2">
                  <input
                    type="date"
                    className="w-full rounded-md border-input bg-background text-sm h-9 px-3"
                    value={dateFrom}
                    onChange={(e) => setDateFrom(e.target.value)}
                  />
                  <span className="text-slate-400">-</span>
                  <input
                    type="date"
                    className="w-full rounded-md border-input bg-background text-sm h-9 px-3"
                    value={dateTo}
                    onChange={(e) => setDateTo(e.target.value)}
                  />
                </div>
              </div>

              <div className="space-y-1.5">
                <label className="text-xs font-semibold text-slate-700">Unit Layanan</label>
                <select
                  className="w-full rounded-md border-input bg-background text-sm h-9 px-3"
                  value={unitId}
                  onChange={(e) => {
                    const val = e.target.value;
                    setUnitId(val);
                    setSubUnitId('');
                    setSubUnits([]);

                    if (val) {
                      fetch(`/api/sub-units/${val}`)
                        .then((r) => r.json())
                        .then(setSubUnits);
                    }
                  }}
                >
                  <option value="">Semua Unit</option>
                  {units?.map((u) => (
                    <option key={u.id} value={u.id}>
                      {u.nama_unit}
                    </option>
                  ))}
                </select>
              </div>

              <div className="space-y-1.5">
                <label className="text-xs font-semibold text-slate-700">Sub Unit Layanan</label>
                <select
                  className="w-full rounded-md border-input bg-background text-sm h-9 px-3"
                  value={subUnitId}
                  onChange={(e) => setSubUnitId(e.target.value)}
                  disabled={!unitId}
                >
                  <option value="">Semua Sub Unit</option>
                  {subUnits?.map((su) => (
                    <option key={su.id} value={su.id}>
                      {su.nama_layanan}
                    </option>
                  ))}
                </select>
              </div>

              <div className="space-y-1.5 md:col-span-2">
                <label className="text-xs font-semibold text-slate-700">Cari Individu</label>
                <input
                  type="text"
                  placeholder="Nama, username, atau email individu..."
                  className="w-full rounded-md border-input bg-background text-sm h-9 px-3"
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  onKeyDown={(e) => e.key === 'Enter' && applyFilter()}
                />
              </div>

              <div className="col-span-full flex justify-end gap-2 pt-2 border-t">
                <Button variant="outline" size="sm" onClick={handleReset}>
                  Reset
                </Button>
                <Button variant="default" size="sm" onClick={applyFilter}>
                  <Search className="w-4 h-4 mr-2" /> Terapkan Filter
                </Button>
              </div>
            </CardContent>
          </Card>
        )}

        {/* KPI Summary Cards */}
        <div className="grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-5 gap-4">
          <div className="relative overflow-hidden rounded-xl bg-gradient-to-br from-blue-600 to-indigo-700 p-5 text-white shadow-md">
            <div className="flex items-center justify-between">
              <span className="text-sm font-medium text-white/80">Total Individu</span>
              <Users className="w-6 h-6 text-white/70" />
            </div>
            <p className="mt-3 text-3xl font-bold">{summary.totalOperators}</p>
            <p className="text-xs text-white/70 mt-1">
              {summary.activeOperators ?? 0} individu aktif
            </p>
          </div>

          <div className="relative overflow-hidden rounded-xl bg-gradient-to-br from-amber-500 to-orange-600 p-5 text-white shadow-md">
            <div className="flex items-center justify-between">
              <span className="text-sm font-medium text-white/80">Tiket Aktif Berjalan</span>
              <Flame className="w-6 h-6 text-white/70" />
            </div>
            <p className="mt-3 text-3xl font-bold">{summary.totalActive}</p>
            <p className="text-xs text-white/70 mt-1">
              Rata-rata {summary.avgActivePerOperator} tiket / individu
            </p>
          </div>

          <div className="relative overflow-hidden rounded-xl bg-gradient-to-br from-emerald-500 to-teal-700 p-5 text-white shadow-md">
            <div className="flex items-center justify-between">
              <span className="text-sm font-medium text-white/80">Tiket Selesai</span>
              <CheckCircle2 className="w-6 h-6 text-white/70" />
            </div>
            <p className="mt-3 text-3xl font-bold">{summary.totalSolved}</p>
            <p className="text-xs text-white/70 mt-1">
              Dari {summary.totalAssigned} total tiket tertangani
            </p>
          </div>

          <div className="relative overflow-hidden rounded-xl bg-gradient-to-br from-purple-600 to-violet-700 p-5 text-white shadow-md">
            <div className="flex items-center justify-between">
              <span className="text-sm font-medium text-white/80">Rata-rata Rating CSAT</span>
              <Star className="w-6 h-6 text-amber-300 fill-amber-300" />
            </div>
            <p className="mt-3 text-3xl font-bold">
              {summary.overallAvgRating > 0 ? summary.overallAvgRating : '-'}{' '}
              <span className="text-base font-normal text-white/80">/ 5.0</span>
            </p>
            <p className="text-xs text-white/70 mt-1">
              {(summary.totalReviews ?? 0) > 0
                ? `Dari ${summary.totalReviews} ulasan`
                : 'Belum ada ulasan'}
            </p>
          </div>

          <div className="col-span-2 lg:col-span-1 relative overflow-hidden rounded-xl bg-gradient-to-br from-cyan-600 to-sky-700 p-5 text-white shadow-md">
            <div className="flex items-center justify-between">
              <span className="text-sm font-medium text-white/80">Publikasi Web</span>
              <Newspaper className="w-6 h-6 text-white/70" />
            </div>
            <p className="mt-3 text-3xl font-bold">{summary.totalExternalPublications ?? 0}</p>
            <p className="text-xs text-white/70 mt-1">
              {summary.totalExternalBerita ?? 0} Berita · {summary.totalExternalArtikel ?? 0} Artikel
            </p>
          </div>
        </div>

        {/* Charts Section */}
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 print:break-inside-avoid">
          {/* Chart 1: Beban Kerja (Aktif vs Selesai) */}
          <Card className="shadow-sm">
            <CardHeader className="pb-2">
              <CardTitle className="text-base font-semibold flex items-center justify-between gap-2">
                <span>Perbandingan Beban Tiket Individu</span>
                <span className="text-xs font-normal text-muted-foreground shrink-0">
                  {getTopBadgeLabel(filteredWorkloadData.length)}
                </span>
              </CardTitle>
              <p className="text-xs text-muted-foreground">
                Prioritas petugas ditugaskan • Selesai tanpa penugasan: penyelesai terakhir
              </p>
            </CardHeader>
            <CardContent>
              {filteredWorkloadData.length > 0 ? (
                <LazyECharts
                  height={280}
                  option={{
                    tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' } },
                    legend: { data: ['Tiket Aktif', 'Tiket Selesai'], bottom: 0 },
                    grid: { left: '3%', right: '4%', bottom: '14%', top: '14%', containLabel: true },
                    xAxis: {
                      type: 'category',
                      data: filteredWorkloadData.map((d) => d.name),
                      axisLabel: { interval: 0, rotate: 20, width: 90, overflow: 'truncate' },
                    },
                    yAxis: { type: 'value', name: 'Tiket', minInterval: 1 },
                    series: [
                      {
                        name: 'Tiket Aktif',
                        type: 'bar',
                        stack: 'total',
                        barMaxWidth: 44,
                        itemStyle: { color: '#f59e0b' },
                        data: filteredWorkloadData.map((d) => ({
                          value: d.active,
                          itemStyle: {
                            borderRadius: d.solved === 0 && d.active > 0 ? [4, 4, 0, 0] : [0, 0, 0, 0],
                          },
                        })),
                      },
                      {
                        name: 'Tiket Selesai',
                        type: 'bar',
                        stack: 'total',
                        barMaxWidth: 44,
                        itemStyle: { color: '#10b981' },
                        data: filteredWorkloadData.map((d) => ({
                          value: d.solved,
                          itemStyle: {
                            borderRadius: d.solved > 0 ? [4, 4, 0, 0] : [0, 0, 0, 0],
                          },
                        })),
                      },
                    ],
                  }}
                />
              ) : (
                <div className="h-[280px] flex items-center justify-center text-sm text-muted-foreground">
                  Belum ada data pengerjaan tiket pada periode ini.
                </div>
              )}
            </CardContent>
          </Card>

          {/* Chart 2: Kepatuhan SLA & Rating CSAT */}
          <Card className="shadow-sm">
            <CardHeader className="pb-2">
              <CardTitle className="text-base font-semibold flex items-center justify-between gap-2">
                <span>Kepatuhan SLA & Skor CSAT Individu</span>
                <span className="text-xs font-normal text-muted-foreground shrink-0">
                  {getTopBadgeLabel(filteredPerformanceData.length)}
                </span>
              </CardTitle>
              <p className="text-xs text-muted-foreground">
                Kepatuhan SLA dari tiket selesai • CSAT dari ulasan pengguna
              </p>
            </CardHeader>
            <CardContent>
              {filteredPerformanceData.length > 0 ? (
                <LazyECharts
                  height={280}
                  option={{
                    tooltip: {
                      trigger: 'axis',
                      formatter: formatPerformanceTooltip,
                    },
                    legend: { data: ['Kepatuhan SLA (%)', 'Skor CSAT (1-5)'], bottom: 0 },
                    grid: { left: '3%', right: '4%', bottom: '14%', top: '14%', containLabel: true },
                    xAxis: {
                      type: 'category',
                      data: filteredPerformanceData.map((d) => d.name),
                      axisLabel: { interval: 0, rotate: 20, width: 90, overflow: 'truncate' },
                    },
                    yAxis: [
                      { type: 'value', name: 'SLA (%)', max: 100, min: 0 },
                      { type: 'value', name: 'Rating', max: 5, min: 0, minInterval: 1 },
                    ],
                    series: [
                      {
                        name: 'Kepatuhan SLA (%)',
                        type: 'bar',
                        barMaxWidth: 44,
                        itemStyle: { color: '#3b82f6', borderRadius: [4, 4, 0, 0] },
                        data: filteredPerformanceData.map((d) => d.sla),
                      },
                      {
                        name: 'Skor CSAT (1-5)',
                        type: 'line',
                        yAxisIndex: 1,
                        smooth: true,
                        connectNulls: false,
                        symbolSize: 8,
                        itemStyle: { color: '#eab308' },
                        data: filteredPerformanceData.map((d) => d.rating),
                      },
                    ],
                  }}
                />
              ) : (
                <div className="h-[280px] flex items-center justify-center text-sm text-muted-foreground">
                  Belum ada data evaluasi performa pada periode ini.
                </div>
              )}
            </CardContent>
          </Card>
        </div>

        {/* Bar Integrasi Platform & Publikasi Eksternal */}
        <Card className="shadow-sm border-cyan-100 bg-cyan-50/30 print:hidden">
          <CardContent className="p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div className="space-y-1.5">
              <div className="flex flex-wrap items-center gap-2">
                <span className="p-1.5 rounded-md bg-cyan-100 text-cyan-700">
                  <Globe className="w-4 h-4" />
                </span>
                <h2 className="text-sm font-semibold text-slate-900">
                  Platform & Publikasi Eksternal (Multi-Platform)
                </h2>
                <Badge
                  variant="outline"
                  className="text-[11px] bg-white text-slate-800 border-slate-300 font-semibold"
                >
                  {externalPublications?.total ?? 0} total periode ini ({externalPublications?.berita ?? 0} Berita · {externalPublications?.artikel ?? 0} Artikel)
                </Badge>
                {externalPublications?.sources?.map((src) => (
                  <Badge
                    key={src.source}
                    variant="outline"
                    className="text-[11px] bg-white border-cyan-200 text-cyan-800"
                  >
                    {src.label}: {src.total}
                  </Badge>
                ))}
                {(externalPublications?.unmatched ?? 0) > 0 && (
                  <Badge className="text-[11px] bg-amber-100 text-amber-800 hover:bg-amber-100 border border-amber-200">
                    {externalPublications?.unmatched} belum terhubung ({externalPublications?.unmatched_authors?.length ?? 0} penulis)
                  </Badge>
                )}
              </div>
              <p className="text-xs text-muted-foreground">
                Cocok ke akun HaloAPU: <strong>{externalPublications?.matched ?? 0}</strong> konten • Sinkron alazharpeduli terakhir:{' '}
                <strong>{formatSyncTimestamp(externalPublications?.last_synced_at)}</strong>
              </p>
            </div>

            <div className="flex items-center gap-2 flex-wrap shrink-0">
              <Button
                variant="outline"
                size="sm"
                onClick={() => setOutputDialogOpen(true)}
                className="border-cyan-200 bg-white text-cyan-800 hover:bg-cyan-50"
              >
                <PlusCircle className="w-4 h-4 mr-1.5" />
                Catat Platform Lain
              </Button>
              <Button variant="outline" size="sm" onClick={handleOpenAliases}>
                <Link2 className="w-4 h-4 mr-1.5 text-cyan-700" />
                Kelola Alias Penulis
              </Button>
              <Button
                variant="outline"
                size="sm"
                onClick={handleSyncExternal}
                disabled={syncingExternal}
                className="border-cyan-200 text-cyan-800 hover:bg-cyan-50"
              >
                <RefreshCw className={`w-4 h-4 mr-1.5 ${syncingExternal && !fullSyncProgress ? 'animate-spin' : ''}`} />
                {syncingExternal && !fullSyncProgress ? 'Menyinkronkan...' : 'Sinkron Terbaru'}
              </Button>
              {fullSyncProgress ? (
                <Button
                  variant="destructive"
                  size="sm"
                  onClick={handleStopFullSync}
                >
                  Hentikan ({fullSyncProgress})
                </Button>
              ) : (
                <Button
                  variant="default"
                  size="sm"
                  onClick={handleFullSyncExternal}
                  disabled={syncingExternal}
                  className="bg-cyan-700 hover:bg-cyan-800 text-white"
                  title="Tarik seluruh riwayat publikasi alazharpeduli.or.id"
                >
                  <RefreshCw className="w-4 h-4 mr-1.5" />
                  Sinkron Semua
                </Button>
              )}
            </div>
          </CardContent>
        </Card>

        {/* Tabel Kinerja & Beban Operator */}
        <Card className="shadow-sm print:shadow-none print:border-none">
          <CardHeader className="pb-3 border-b flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
              <CardTitle className="text-lg font-bold flex items-center gap-2">
                <span className="h-4 w-1 rounded-full bg-sky-500"></span>
                Rincian Kinerja & Beban Kerja per Individu
              </CardTitle>
              <p className="text-xs text-muted-foreground mt-0.5">
                Urutan berdasarkan tiket aktif terbanyak, lalu tiket selesai. Tiket dicatat pada petugas yang ditugaskan; jika tidak ada yang ditugaskan, tiket selesai dicatat pada penyelesai terakhir.
              </p>
            </div>
            <div className="text-xs text-slate-500">
              Total <strong>{operators.length}</strong> individu ditemukan
            </div>
          </CardHeader>
          <CardContent className="p-0">
            <div className="overflow-x-auto">
              <table className="w-full text-sm text-left">
                <thead className="bg-slate-50 text-slate-700 font-semibold text-xs border-b">
                  <tr>
                    <th className="py-3 px-4">Individu</th>
                    <th className="py-3 px-4">Unit Layanan</th>
                    <th className="py-3 px-3 text-center">Tiket Aktif</th>
                    <th className="py-3 px-3 text-center">Selesai</th>
                    <th className="py-3 px-3 text-center">Ditolak/Batal</th>
                    <th className="py-3 px-3 text-center">Total Tiket</th>
                    <th className="py-3 px-3 text-center">Publikasi Web</th>
                    <th className="py-3 px-4 text-center">Kepatuhan SLA</th>
                    <th className="py-3 px-4 text-center">CSAT (Rating)</th>
                    <th className="py-3 px-4 text-center print:hidden">Aksi</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {operators.map((op) => {
                    const detailQs = new URLSearchParams(buildFilterParams(false)).toString();
                    const detailHref = route('admin.laporan.operator.show', op.id) + (detailQs ? `?${detailQs}` : '');

                    const isHighLoad =
                      op.active_tickets >= 5 || op.performance_status?.status_key === 'overloaded';

                    return (
                      <tr key={op.id} className="hover:bg-slate-50/60 transition-colors">
                        {/* Operator Info */}
                        <td className="py-3.5 px-4">
                          <div className="flex items-center gap-3">
                            <OperatorAvatar
                              name={op.name}
                              username={op.username}
                              avatarUrl={op.avatar_url}
                              size="sm"
                            />
                            <div className="space-y-0.5">
                              <Link
                                href={detailHref}
                                className="font-semibold text-slate-900 hover:text-sky-700 hover:underline leading-snug block"
                              >
                                {op.name}
                              </Link>
                              <div className="flex flex-wrap items-center gap-1.5">
                                <span className="text-xs text-slate-500 font-mono">@{op.username}</span>
                                {op.performance_status && op.performance_status.status_key !== 'idle' && (
                                  <span
                                    className={`inline-flex items-center px-1.5 py-0 rounded text-[10px] font-medium border ${getStatusBadgeClass(
                                      op.performance_status.tone
                                    )}`}
                                  >
                                    {op.performance_status.label}
                                  </span>
                                )}
                              </div>
                            </div>
                          </div>
                        </td>

                        {/* Units */}
                        <td className="py-3.5 px-4">
                          {op.units && op.units.length > 0 ? (
                            <div className="flex flex-wrap gap-1 max-w-[200px]">
                              {op.units.map((u, idx) => (
                                <Badge
                                  key={idx}
                                  variant="outline"
                                  className="text-[11px] font-normal py-0 bg-slate-100 text-slate-700 border-slate-200"
                                >
                                  {u}
                                </Badge>
                              ))}
                            </div>
                          ) : (
                            <span className="text-xs text-slate-400">-</span>
                          )}
                        </td>

                        {/* Active Tickets (Workload highlight) */}
                        <td className="py-3.5 px-3 text-center">
                          <span
                            className={`inline-flex items-center justify-center px-2.5 py-1 rounded-full text-xs font-bold ${
                              isHighLoad
                                ? 'bg-amber-100 text-amber-800 border border-amber-200 animate-pulse'
                                : op.active_tickets > 0
                                ? 'bg-blue-50 text-blue-700 border border-blue-200'
                                : 'bg-slate-100 text-slate-600'
                            }`}
                          >
                            {op.active_tickets}
                          </span>
                        </td>

                        {/* Solved Tickets */}
                        <td className="py-3.5 px-3 text-center">
                          <span
                            className={`inline-flex items-center justify-center px-2.5 py-1 rounded-full text-xs font-semibold ${
                              op.solved_tickets > 0
                                ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                                : 'bg-slate-100 text-slate-600'
                            }`}
                          >
                            {op.solved_tickets}
                          </span>
                        </td>

                        {/* Rejected/Cancelled Tickets */}
                        <td className="py-3.5 px-3 text-center">
                          <span
                            className={`inline-flex items-center justify-center px-2.5 py-1 rounded-full text-xs font-semibold ${
                              op.rejected_tickets > 0
                                ? 'bg-rose-50 text-rose-700 border border-rose-200'
                                : 'bg-slate-100 text-slate-600'
                            }`}
                          >
                            {op.rejected_tickets}
                          </span>
                        </td>

                        {/* Total Tickets */}
                        <td className="py-3.5 px-3 text-center font-semibold text-slate-700">
                          {op.total_tickets}
                        </td>

                        {/* External Web Publications */}
                        <td className="py-3.5 px-3 text-center">
                          {op.external_publications > 0 ? (
                            <button
                              type="button"
                              onClick={() => handleOpenOperatorPublications(op)}
                              className="inline-flex flex-col items-center group focus:outline-none"
                              title="Lihat daftar output eksternal individu ini"
                            >
                              <span className="inline-flex items-center justify-center px-2.5 py-1 rounded-full text-xs font-semibold bg-cyan-50 text-cyan-700 border border-cyan-200 group-hover:bg-cyan-100 transition-colors">
                                {op.external_publications}
                              </span>
                              <span className="text-[11px] text-slate-500 mt-0.5 max-w-[140px] truncate">
                                {op.external_by_source && op.external_by_source.length > 1
                                  ? `${op.external_by_source.length} platform`
                                  : op.external_berita > 0 || op.external_artikel > 0
                                    ? `${op.external_berita}B · ${op.external_artikel}A`
                                    : op.external_by_source?.[0]?.label || 'Eksternal'}
                              </span>
                            </button>
                          ) : (
                            <span className="inline-flex items-center justify-center px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-500">
                              0
                            </span>
                          )}
                        </td>

                        {/* SLA Compliance */}
                        <td className="py-3.5 px-4 text-center">
                          {op.resolution_compliance !== null ? (
                            <div className="flex flex-col items-center">
                              <span
                                className={`text-xs font-bold ${
                                  op.resolution_compliance >= 90
                                    ? 'text-emerald-600'
                                    : op.resolution_compliance >= 70
                                    ? 'text-amber-600'
                                    : 'text-rose-600'
                                }`}
                              >
                                {op.resolution_compliance}%
                              </span>
                              {op.resolution_breaches > 0 ? (
                                <span className="text-[11px] text-rose-500 font-medium flex items-center gap-0.5 mt-0.5">
                                  <AlertTriangle className="w-3 h-3" /> {op.resolution_breaches} pelanggaran SLA
                                </span>
                              ) : (
                                <span className="text-[11px] text-emerald-500 font-medium">0 pelanggaran</span>
                              )}
                            </div>
                          ) : (
                            <div className="flex flex-col items-center">
                              <span className="text-xs font-semibold text-slate-400">-</span>
                              <span className="text-[11px] text-slate-400">Belum ada tiket selesai</span>
                            </div>
                          )}
                        </td>

                        {/* CSAT Rating */}
                        <td className="py-3.5 px-4 text-center">
                          {op.avg_rating !== null ? (
                            <div className="flex flex-col items-center">
                              <div className="flex items-center gap-1 font-bold text-amber-600 text-xs">
                                <Star className="w-3.5 h-3.5 fill-amber-400 text-amber-400" />
                                <span>{op.avg_rating}</span>
                              </div>
                              <span className="text-[11px] text-slate-400">({op.total_reviews} ulasan)</span>
                            </div>
                          ) : (
                            <span className="text-xs text-slate-400">Belum ada rating</span>
                          )}
                        </td>

                        {/* Actions */}
                        <td className="py-3.5 px-4 text-center print:hidden">
                          <div className="inline-flex items-center justify-center gap-1.5">
                            <Link
                              href={detailHref}
                              className="inline-flex items-center justify-center h-8 px-2.5 rounded-md border border-sky-200 bg-sky-50/70 text-sky-700 hover:bg-sky-100 text-xs font-medium gap-1 transition-colors"
                            >
                              <BarChart3 className="w-3.5 h-3.5" />
                              <span>Detail</span>
                            </Link>
                            <Button
                              variant="outline"
                              size="sm"
                              onClick={() => handleOpenReviews(op)}
                              className="h-8 text-xs gap-1"
                            >
                              <MessageSquare className="w-3.5 h-3.5 text-slate-600" />
                              <span>Ulasan</span>
                            </Button>
                          </div>
                        </td>
                      </tr>
                    );
                  })}

                  {operators.length === 0 && (
                    <tr>
                      <td colSpan={10} className="py-10 text-center text-muted-foreground">
                        Tidak ada individu yang cocok dengan filter yang dipilih.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </CardContent>
        </Card>
      </div>

      {/* Modal Dialog Ulasan CSAT Individu */}
      <Dialog open={modalOpen} onOpenChange={setModalOpen}>
        <DialogContent className="max-w-2xl max-h-[85vh] flex flex-col p-6">
          <DialogHeader className="border-b pb-4">
            <DialogTitle className="flex items-center justify-between pr-6">
              <div>
                <span className="text-lg font-bold">Ulasan & Komentar Pengguna</span>
                {selectedOperator && (
                  <p className="text-xs text-muted-foreground font-normal mt-0.5">
                    Individu: <strong>{selectedOperator.name}</strong> (@{selectedOperator.username})
                  </p>
                )}
              </div>
              {selectedOperator?.avg_rating && (
                <div className="flex items-center gap-1.5 bg-amber-50 px-3 py-1 rounded-full border border-amber-200">
                  <Star className="w-4 h-4 text-amber-500 fill-amber-500" />
                  <span className="text-sm font-bold text-amber-700">{selectedOperator.avg_rating} / 5.0</span>
                </div>
              )}
            </DialogTitle>
          </DialogHeader>

          <div className="flex-1 overflow-y-auto py-4 space-y-3">
            {loadingReviews ? (
              <div className="py-12 text-center text-sm text-slate-500 flex flex-col items-center justify-center gap-2">
                <Clock className="w-5 h-5 animate-spin text-sky-500" />
                <span>Memuat data ulasan...</span>
              </div>
            ) : reviews.length > 0 ? (
              reviews.map((rev) => (
                <div key={rev.id} className="p-4 rounded-xl border border-slate-100 bg-slate-50/50 space-y-2">
                  <div className="flex items-start justify-between gap-2">
                    <div>
                      <div className="flex items-center gap-2">
                        <span className="font-semibold text-sm text-slate-900">{rev.user_name}</span>
                        <span className="text-xs text-slate-400">•</span>
                        <span className="text-xs text-slate-500">{rev.divisi_nama}</span>
                      </div>
                      <p className="text-xs text-slate-500 mt-0.5">
                        Tiket <span className="font-mono font-medium text-slate-700">#{rev.ticket_id}</span> ({rev.layanan_nama})
                      </p>
                    </div>

                    <div className="flex flex-col items-end shrink-0">
                      <div className="flex items-center gap-0.5">
                        {Array.from({ length: 5 }, (_, i) => (
                          <Star
                            key={i}
                            className={`w-3.5 h-3.5 ${
                              i < rev.rating
                                ? 'text-amber-400 fill-amber-400'
                                : 'text-slate-200 fill-slate-100'
                            }`}
                          />
                        ))}
                      </div>
                      <span className="text-[11px] text-slate-400 mt-1">{rev.created_at}</span>
                    </div>
                  </div>

                  {rev.komentar ? (
                    <div className="p-3 bg-white rounded-lg border border-slate-100 text-xs text-slate-700 leading-relaxed italic">
                      "{rev.komentar}"
                    </div>
                  ) : (
                    <p className="text-xs text-slate-400 italic">Pengguna tidak meninggalkan komentar teks.</p>
                  )}
                </div>
              ))
            ) : (
              <div className="py-12 text-center text-sm text-slate-500">
                Belum ada komentar atau ulasan untuk individu ini pada periode yang dipilih.
              </div>
            )}
          </div>
        </DialogContent>
      </Dialog>

      {/* Modal Daftar Output Platform Eksternal Individu */}
      <Dialog open={pubModalOpen} onOpenChange={setPubModalOpen}>
        <DialogContent className="max-w-2xl max-h-[85vh] flex flex-col p-6">
          <DialogHeader className="border-b pb-4">
            <DialogTitle className="flex items-center justify-between pr-6">
              <div>
                <span className="text-lg font-bold">Output Platform Eksternal</span>
                {selectedPubOperator && (
                  <p className="text-xs text-muted-foreground font-normal mt-0.5">
                    Individu: <strong>{selectedPubOperator.name}</strong> (@{selectedPubOperator.username})
                  </p>
                )}
              </div>
              {selectedPubOperator && (
                <div className="flex items-center gap-1.5 bg-cyan-50 px-3 py-1 rounded-full border border-cyan-200">
                  <Newspaper className="w-4 h-4 text-cyan-700" />
                  <span className="text-sm font-bold text-cyan-800">
                    {selectedPubOperator.external_publications} konten
                  </span>
                </div>
              )}
            </DialogTitle>
          </DialogHeader>

          <div className="flex-1 overflow-y-auto py-4 space-y-3">
            {loadingPublications ? (
              <div className="py-12 text-center text-sm text-slate-500 flex flex-col items-center justify-center gap-2">
                <Clock className="w-5 h-5 animate-spin text-cyan-600" />
                <span>Memuat daftar output eksternal...</span>
              </div>
            ) : operatorPublications.length > 0 ? (
              operatorPublications.map((pub) => {
                const hasUrl = /^https?:\/\//i.test(String(pub.url || '').trim());

                return (
                  <div key={pub.id} className="p-4 rounded-xl border border-slate-100 bg-slate-50/60 space-y-1.5">
                    <div className="flex items-start justify-between gap-2">
                      <div className="flex items-center gap-2 flex-wrap">
                        {pub.source_label && (
                          <Badge variant="outline" className="text-[11px] bg-white border-cyan-200 text-cyan-800">
                            {pub.source_label}
                          </Badge>
                        )}
                        <Badge
                          variant="secondary"
                          className={
                            pub.category.toLowerCase() === 'artikel'
                              ? 'bg-violet-50 text-violet-700 border border-violet-200'
                              : 'bg-cyan-50 text-cyan-700 border border-cyan-200'
                          }
                        >
                          {pub.category}
                        </Badge>
                        <span className="text-xs text-slate-500">
                          {formatShortDate(pub.published_at)}
                        </span>
                        {pub.author_name && (
                          <span className="text-xs text-slate-500">• Penulis: {pub.author_name}</span>
                        )}
                      </div>
                      {hasUrl && (
                        <a
                          href={pub.url}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="text-xs text-cyan-700 hover:underline inline-flex items-center gap-1 shrink-0"
                        >
                          Buka <ExternalLink className="w-3 h-3" />
                        </a>
                      )}
                    </div>

                    {hasUrl ? (
                      <a
                        href={pub.url}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="block font-semibold text-sm text-slate-900 hover:text-cyan-700 transition-colors"
                      >
                        {pub.title}
                      </a>
                    ) : (
                      <p className="font-semibold text-sm text-slate-900">{pub.title}</p>
                    )}

                    {pub.excerpt && (
                      <p className="text-xs text-slate-600 leading-relaxed line-clamp-2">{pub.excerpt}</p>
                    )}
                  </div>
                );
              })
            ) : (
              <div className="py-12 text-center text-sm text-slate-500">
                Tidak ada output eksternal yang cocok pada periode yang dipilih.
              </div>
            )}
          </div>
        </DialogContent>
      </Dialog>

      {/* Modal Kelola Alias Penulis Eksternal */}
      <Dialog open={aliasModalOpen} onOpenChange={setAliasModalOpen}>
        <DialogContent className="max-w-2xl max-h-[85vh] flex flex-col p-6">
          <DialogHeader className="border-b pb-4">
            <DialogTitle>
              <span className="text-lg font-bold">Kelola Alias Penulis Eksternal</span>
              <p className="text-xs text-muted-foreground font-normal mt-0.5">
                Hubungkan nama penulis di website <strong>alazharpeduli.or.id</strong> yang berbeda dengan nama akun HaloAPU.
              </p>
            </DialogTitle>
          </DialogHeader>

          <div className="flex-1 overflow-y-auto py-4 space-y-5">
            {/* Penulis yang belum terhubung */}
            {unmatchedAuthors.length > 0 && (
              <div className="space-y-2">
                <h3 className="text-xs font-semibold uppercase tracking-wide text-amber-800">
                  Penulis Belum Terhubung ({unmatchedAuthors.length})
                </h3>
                <div className="flex flex-wrap gap-2">
                  {unmatchedAuthors.map((u) => (
                    <button
                      key={u.normalized_author_name}
                      type="button"
                      onClick={() => setAliasAuthorName(u.author_name)}
                      className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs bg-amber-50 text-amber-900 border border-amber-200 hover:bg-amber-100 transition-colors"
                    >
                      <span className="font-medium">{u.author_name}</span>
                      <span className="text-amber-700">({u.total})</span>
                    </button>
                  ))}
                </div>
              </div>
            )}

            {/* Form tambah/ubah alias */}
            <form onSubmit={handleSaveAlias} className="p-4 rounded-xl border bg-slate-50/70 space-y-3">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div className="space-y-1">
                  <label className="text-xs font-semibold text-slate-700">Nama Penulis di Website</label>
                  <input
                    type="text"
                    required
                    placeholder="Contoh: Risda"
                    className="w-full rounded-md border-input bg-background text-sm h-9 px-3"
                    value={aliasAuthorName}
                    onChange={(e) => setAliasAuthorName(e.target.value)}
                  />
                </div>
                <div className="space-y-1">
                  <label className="text-xs font-semibold text-slate-700">Akun Individu HaloAPU</label>
                  <select
                    required
                    className="w-full rounded-md border-input bg-background text-sm h-9 px-3"
                    value={aliasAdminId}
                    onChange={(e) => setAliasAdminId(e.target.value)}
                  >
                    <option value="">Pilih individu...</option>
                    {adminOptions.map((adm) => (
                      <option key={adm.id} value={adm.id}>
                        {adm.name} (@{adm.username})
                      </option>
                    ))}
                  </select>
                </div>
              </div>
              <div className="flex justify-end">
                <Button type="submit" size="sm" disabled={savingAlias}>
                  {savingAlias ? 'Menyimpan...' : 'Simpan Pemetaan'}
                </Button>
              </div>
            </form>

            {/* Daftar alias tersimpan */}
            <div className="space-y-2">
              <h3 className="text-xs font-semibold uppercase tracking-wide text-slate-600">
                Pemetaan Alias Aktif ({aliases.length})
              </h3>
              {loadingAliases ? (
                <div className="py-6 text-center text-xs text-slate-500">Memuat daftar alias...</div>
              ) : aliases.length > 0 ? (
                <div className="divide-y rounded-lg border bg-white">
                  {aliases.map((item) => (
                    <div key={item.id} className="p-3 flex items-center justify-between gap-3 text-sm">
                      <div>
                        <span className="font-semibold text-slate-900">{item.author_name}</span>
                        <span className="mx-2 text-slate-400">→</span>
                        <span className="font-medium text-cyan-700">
                          {item.admin?.name || `Admin #${item.admin_id}`}
                        </span>
                        {item.admin?.username && (
                          <span className="text-xs text-slate-500 ml-1">(@{item.admin.username})</span>
                        )}
                      </div>
                      <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        disabled={deletingAliasId === item.id}
                        onClick={() => handleDeleteAlias(item.id)}
                        className="text-rose-600 hover:text-rose-700 hover:bg-rose-50 h-8 px-2"
                      >
                        <Trash2 className="w-4 h-4" />
                      </Button>
                    </div>
                  ))}
                </div>
              ) : (
                <p className="text-xs text-muted-foreground py-3">
                  Belum ada alias manual. Nama penulis yang sama persis dengan nama atau username HaloAPU otomatis dicocokkan saat sinkronisasi.
                </p>
              )}
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <ExternalOutputFormDialog
        open={outputDialogOpen}
        onOpenChange={setOutputDialogOpen}
        platformOptions={platformOptions}
        operators={operators.map((op) => ({
          id: op.id,
          name: op.name,
          username: op.username,
        }))}
        onSaved={() =>
          router.reload({ only: ['operators', 'summary', 'externalPublications'] })
        }
      />

      {/* Print Styles */}
      <style>{`
        @media print {
          @page { size: landscape; margin: 10mm; }
          body { -webkit-print-color-adjust: exact; print-color-adjust: exact; background-color: white !important; }
          .print\\:hidden { display: none !important; }
          .print\\:break-inside-avoid { break-inside: avoid; }
          .print\\:shadow-none { box-shadow: none !important; border: 1px solid #e2e8f0; }
          main { padding: 0 !important; margin: 0 !important; background: transparent !important; }
          header, nav, footer { display: none !important; }
        }
      `}</style>
    </AdminLayout>
  );
}
