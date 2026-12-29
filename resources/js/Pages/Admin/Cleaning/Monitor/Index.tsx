import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import { ImageZoomToolbar, ZoomableImageCanvas } from '@/Components/ZoomableImageViewer';
import {
    Building2,
    Camera,
    CheckCircle2,
    Clock,
    Download,
    Eye,
    LayoutGrid,
    List,
    RefreshCw,
    Search,
    Ticket,
    XCircle,
} from 'lucide-react';

type CleaningLogStatus = 'in_progress' | 'completed_on_time' | 'completed_late' | 'missed';

type ZoneStatus = CleaningLogStatus | 'pending';

interface LogTaskItem {
    cleaning_task_id: number;
    name: string | null;
    is_checked: boolean;
    checked_at: string | null;
    notes: string | null;
}

interface LogAttachment {
    id: number;
    cleaning_task_id: number | null;
    mime_type: string;
    captured_at: string | null;
    url: string;
}

interface CleaningLogRow {
    id: number;
    scheduled_date: string;
    status: CleaningLogStatus;
    late_reason: string | null;
    scanned_at: string | null;
    completed_at: string | null;
    duration_seconds: number | null;
    is_offline_submission: boolean;
    synced_at: string | null;
    notes: string | null;
    area: { id: number; name: string; full_name: string; floor_or_building: string | null; code?: string | null; parent_name?: string | null } | null;
    schedule: { id: number; title: string; start_time: string; deadline_time: string; max_duration_minutes: number | null } | null;
    ob: { id: number; name: string } | null;
    photos_count: number;
    checked_items_count: number | null;
    total_items_count: number | null;
    items?: LogTaskItem[];
    attachments?: LogAttachment[];
}

interface ZoneTaskPreview {
    id: number;
    name: string;
    is_checked: boolean;
}

interface BoardZoneItem {
    schedule_id: number;
    schedule_title: string;
    frequency: 'daily' | 'weekly' | 'monthly';
    start_time: string;
    deadline_time: string;
    window_deadline: string | null;
    max_duration_minutes: number | null;
    status: ZoneStatus;
    late_reason: string | null;
    assigned_ob: { id: number; name: string } | null;
    ob: { id: number; name: string } | null;
    area: {
        id: number;
        name: string;
        full_name: string;
        code: string | null;
        parent_name: string | null;
        floor_or_building: string | null;
    } | null;
    checked_items_count: number;
    total_items_count: number;
    photos_count: number;
    scanned_at: string | null;
    completed_at: string | null;
    notes: string | null;
    tasks: ZoneTaskPreview[];
    log: CleaningLogRow | null;
}

interface ObTicketCard {
    id: number;
    formatted_id: string;
    status: string;
    unit_name: string | null;
    sub_unit_name: string | null;
    snippet: string | null;
    reporter_name: string;
    assigned_name: string | null;
    created_at: string | null;
    url: string | null;
}

interface DailyBoardPayload {
    date: string;
    generated_at: string;
    summary: {
        total: number;
        completed_on_time: number;
        completed_late: number;
        completed_total: number;
        in_progress: number;
        missed: number;
        pending: number;
        attention_count: number;
        sla_percent: number;
    };
    zones: BoardZoneItem[];
    ob_tickets: ObTicketCard[];
    ob_tickets_count: number;
}

interface Props {
    summary: {
        total: number;
        completed_on_time: number;
        completed_late: number;
        in_progress: number;
        missed: number;
    };
    logs: CleaningLogRow[];
    board: DailyBoardPayload;
    filters: {
        date_from: string;
        date_to: string;
        status: string | null;
        floor: string | null;
        area_id: string | number | null;
        ob_admin_id: string | number | null;
        search: string | null;
    };
    areas: { id: number; name: string; floor_or_building: string | null }[];
    floors: string[];
    obAdmins: { id: number; name: string }[];
}

const ZONE_STATUS_META = {
    completed_on_time: {
        label: 'Selesai',
        tableLabel: 'Tepat Waktu',
        dotClass: 'bg-emerald-500',
        cardClass: 'border-emerald-200 bg-white hover:border-emerald-400',
        badgeClass: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    },
    in_progress: {
        label: 'Berjalan',
        tableLabel: 'Berjalan',
        dotClass: 'bg-sky-500',
        cardClass: 'border-sky-200 bg-white hover:border-sky-400',
        badgeClass: 'bg-sky-50 text-sky-700 border-sky-200',
    },
    completed_late: {
        label: 'Terlambat',
        tableLabel: 'Terlambat',
        dotClass: 'bg-amber-400',
        cardClass: 'border-amber-200 bg-white hover:border-amber-400',
        badgeClass: 'bg-amber-50 text-amber-800 border-amber-200',
    },
    missed: {
        label: 'Terlewat',
        tableLabel: 'Terlewat',
        dotClass: 'bg-rose-500',
        cardClass: 'border-rose-200 bg-white hover:border-rose-400',
        badgeClass: 'bg-rose-50 text-rose-700 border-rose-200',
    },
    pending: {
        label: 'Belum',
        tableLabel: 'Belum',
        dotClass: 'bg-slate-300',
        cardClass: 'border-slate-200 bg-white hover:border-slate-300',
        badgeClass: 'bg-slate-100 text-slate-600 border-slate-200',
    },
} satisfies Record<
    ZoneStatus,
    { label: string; tableLabel: string; dotClass: string; cardClass: string; badgeClass: string }
>;

const LEGEND_ORDER: ZoneStatus[] = [
    'completed_on_time',
    'in_progress',
    'completed_late',
    'missed',
    'pending',
];

const LATE_REASON_LABEL = {
    past_deadline: 'Lewat batas waktu',
    exceeded_max_duration: 'Melebihi durasi maks.',
    both: 'Lewat batas waktu & durasi maks.',
} satisfies Record<string, string>;

const TICKET_STATUS_META = {
    open: { label: 'Baru', badgeClass: 'bg-rose-50 text-rose-700 border-rose-200' },
    on_proses: { label: 'Diproses', badgeClass: 'bg-sky-50 text-sky-700 border-sky-200' },
    pending: { label: 'Tertunda', badgeClass: 'bg-amber-50 text-amber-800 border-amber-200' },
    need_revision: { label: 'Butuh Revisi', badgeClass: 'bg-orange-50 text-orange-700 border-orange-200' },
} satisfies Record<string, { label: string; badgeClass: string }>;

function getTicketStatusMeta(status: string, unitName: string | null) {
    if (status === 'on_proses' && unitName) {
        return { label: `Diproses ${unitName}`, badgeClass: 'bg-sky-50 text-sky-700 border-sky-200' };
    }

    if (status === 'open') return TICKET_STATUS_META.open;

    if (status === 'on_proses') return TICKET_STATUS_META.on_proses;

    if (status === 'pending') return TICKET_STATUS_META.pending;

    if (status === 'need_revision') return TICKET_STATUS_META.need_revision;

    return { label: status, badgeClass: 'bg-slate-100 text-slate-700 border-slate-200' };
}

function getLateReasonLabel(reason: string): string {
    if (reason === 'past_deadline') return LATE_REASON_LABEL.past_deadline;

    if (reason === 'exceeded_max_duration') return LATE_REASON_LABEL.exceeded_max_duration;

    if (reason === 'both') return LATE_REASON_LABEL.both;

    return reason;
}

function formatDuration(seconds: number | null): string {
    if (seconds === null || seconds === undefined) return '-';
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = seconds % 60;
    const pad = (n: number) => String(n).padStart(2, '0');

    return h > 0 ? `${pad(h)}:${pad(m)}:${pad(s)}` : `${pad(m)}:${pad(s)}`;
}

function formatBoardDateLabel(dateStr: string): string {
    if (!dateStr) return '';
    const parsed = new Date(`${dateStr}T00:00:00`);

    if (Number.isNaN(parsed.getTime())) return dateStr;

    return parsed.toLocaleDateString('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}

function formatTicketTime(dateTimeStr: string | null): string {
    if (!dateTimeStr) return '-';

    return dateTimeStr.length >= 16 ? dateTimeStr.slice(11, 16) : dateTimeStr;
}

function buildZoneMetaSubtitle(zone: BoardZoneItem): string {
    const parts: string[] = [];

    if (zone.area?.parent_name) {
        parts.push(zone.area.parent_name);
    } else if (zone.area?.floor_or_building) {
        parts.push(zone.area.floor_or_building);
    }

    if (zone.area?.code) {
        parts.push(zone.area.code);
    } else {
        parts.push(`${zone.start_time}–${zone.deadline_time}`);
    }

    return parts.join(' • ');
}

function buildZoneFooterNote(zone: BoardZoneItem): string {
    switch (zone.status) {
        case 'completed_on_time':
            return zone.completed_at ? `Selesai ${zone.completed_at.slice(11, 16)}` : 'Selesai tepat waktu';
        case 'completed_late':
            return zone.completed_at
                ? `Terlambat ${zone.completed_at.slice(11, 16)}`
                : 'Selesai terlambat';
        case 'in_progress':
            return zone.scanned_at ? `Berjalan sejak ${zone.scanned_at.slice(11, 16)}` : 'Sedang dikerjakan';
        case 'missed':
            return `Melewati batas ${zone.deadline_time}`;
        default:
            return 'Menunggu scan QR';
    }
}

export default function CleaningMonitorIndex({
    summary,
    logs,
    board,
    filters,
    areas,
    floors,
    obAdmins,
}: Props) {
    const [viewMode, setViewMode] = useState<'board' | 'table'>('board');
    const [dateFrom, setDateFrom] = useState(filters.date_from || '');
    const [dateTo, setDateTo] = useState(filters.date_to || '');
    const [floor, setFloor] = useState(filters.floor || '');
    const [status, setStatus] = useState(filters.status || '');
    const [areaId, setAreaId] = useState(filters.area_id ? String(filters.area_id) : '');
    const [obId, setObId] = useState(filters.ob_admin_id ? String(filters.ob_admin_id) : '');
    const [search, setSearch] = useState(filters.search || '');
    const [isRefreshing, setIsRefreshing] = useState(false);

    const [detailLog, setDetailLog] = useState<CleaningLogRow | null>(null);
    const [detailZone, setDetailZone] = useState<BoardZoneItem | null>(null);
    const [previewPhoto, setPreviewPhoto] = useState<LogAttachment | null>(null);
    const [zoom, setZoom] = useState(100);
    const [maxZoom, setMaxZoom] = useState(800);

    // Sinkronisasi ringan setiap 30 detik saat tab aktif (aman untuk shared hosting cPanel).
    useEffect(() => {
        const interval = window.setInterval(() => {
            if (document.visibilityState !== 'visible') return;

            router.reload({
                only: ['summary', 'logs', 'board'],
            });
        }, 30000);

        return () => window.clearInterval(interval);
    }, []);

    const buildParams = (overrides: Record<string, string | null | undefined> = {}) => {
        const merged = {
            date_from: dateFrom,
            date_to: dateTo,
            floor,
            status,
            area_id: areaId,
            ob_admin_id: obId,
            search: search.trim(),
            ...overrides,
        };

        const params: Record<string, string> = {};

        for (const [key, value] of Object.entries(merged)) {
            if (value) {
                params[key] = value;
            }
        }

        return params;
    };

    const applyFilters = (e?: React.FormEvent, overrides: Record<string, string | null | undefined> = {}) => {
        e?.preventDefault();
        router.get(route('admin.cleaning.monitor.index'), buildParams(overrides), {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const resetFilters = () => {
        setFloor('');
        setStatus('');
        setAreaId('');
        setObId('');
        setSearch('');
        router.get(route('admin.cleaning.monitor.index'), {}, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const refreshNow = () => {
        setIsRefreshing(true);
        router.reload({
            only: ['summary', 'logs', 'board'],
            onFinish: () => setIsRefreshing(false),
        });
    };

    const exportHref = (() => {
        const exportParams = buildParams({
            floor: undefined,
            status: status === 'pending' ? '' : status,
        });

        const qs = new URLSearchParams(exportParams).toString();

        return route('admin.cleaning.monitor.export') + (qs ? `?${qs}` : '');
    })();

    const openPhoto = (att: LogAttachment) => {
        setZoom(100);
        setPreviewPhoto(att);
    };

    const openZoneDetail = (zone: BoardZoneItem) => {
        if (zone.log) {
            setDetailLog(zone.log);

            return;
        }

        setDetailZone(zone);
    };

    const filteredZones = useMemo(() => {
        if (!status) return board.zones;

        return board.zones.filter((zone) => zone.status === status);
    }, [board.zones, status]);

    const buildingGroups = useMemo(() => {
        const UNNAMED_KEY = '__unnamed__';
        const buckets = new Map<string, BoardZoneItem[]>();

        for (const zone of filteredZones) {
            const raw = zone.area?.floor_or_building?.trim() ?? '';
            const key = raw === '' ? UNNAMED_KEY : raw;
            const list = buckets.get(key) ?? [];

            list.push(zone);
            buckets.set(key, list);
        }

        return Array.from(buckets.entries())
            .sort(([keyA], [keyB]) => {
                if (keyA === UNNAMED_KEY) return 1;

                if (keyB === UNNAMED_KEY) return -1;

                return keyA.localeCompare(keyB, 'id');
            })
            .map(([key, zones]) => {
                const completedCount = zones.filter(
                    (z) => z.status === 'completed_on_time' || z.status === 'completed_late'
                ).length;

                const attentionCount = zones.filter(
                    (z) => z.status === 'in_progress' || z.status === 'completed_late' || z.status === 'missed'
                ).length;

                return {
                    key,
                    label: key === UNNAMED_KEY ? 'Lokasi Belum Dikelompokkan' : key,
                    zones,
                    completedCount,
                    totalCount: zones.length,
                    attentionCount,
                };
            });
    }, [filteredZones]);

    const hasMultipleSchedulesOnSameArea = useMemo(() => {
        const counts = new Map<number, number>();

        for (const z of board.zones) {
            const aid = z.area?.id;

            if (!aid) continue;

            counts.set(aid, (counts.get(aid) ?? 0) + 1);
        }

        return counts;
    }, [board.zones]);

    const boardDateLabel = formatBoardDateLabel(board.date);

    const headerTitle = floor
        ? `Monitoring Kebersihan • ${floor}`
        : 'Monitoring Kebersihan Gedung';

    return (
        <AdminLayout title="Monitoring Kebersihan OB">
            <Head title="Monitoring Kebersihan OB" />

            <div className="space-y-5 pb-8">
                {/* Banner Header */}
                <div className="rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-sm sm:px-6 sm:py-5">
                    <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                        <div className="min-w-0">
                            <p className="text-[11px] font-bold uppercase tracking-wider text-blue-700">
                                Monitor Harian Koordinator GA • {boardDateLabel}
                            </p>
                            <h1 className="mt-0.5 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">
                                {headerTitle}
                            </h1>
                            <p className="mt-1 text-xs text-slate-500 sm:text-sm">
                                Pembaruan terakhir:{' '}
                                <span className="font-mono font-medium text-slate-700">{board.generated_at} WIB</span>.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2 shrink-0 lg:flex-nowrap lg:justify-end">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={refreshNow}
                                disabled={isRefreshing}
                                className="gap-1.5 whitespace-nowrap"
                            >
                                <RefreshCw className={`h-3.5 w-3.5 ${isRefreshing ? 'animate-spin' : ''}`} />
                                Segarkan
                            </Button>
                            <Link href={route('admin.cleaning.areas.index')}>
                                <Button type="button" variant="outline" size="sm" className="gap-1.5 whitespace-nowrap">
                                    <Building2 className="h-3.5 w-3.5" />
                                    Area & QR
                                </Button>
                            </Link>
                            <a href={exportHref} className="inline-flex">
                                <Button size="sm" className="gap-1.5 whitespace-nowrap bg-emerald-600 hover:bg-emerald-700 text-white">
                                    <Download className="h-3.5 w-3.5" />
                                    Export Excel
                                </Button>
                            </a>
                        </div>
                    </div>
                </div>

                {/* 4 KPI Cards (selaras dengan mockup) */}
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4">
                    <div className="rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-sm">
                        <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                            SLA Kepatuhan
                        </p>
                        <p className="mt-1.5 text-2xl font-extrabold tabular-nums text-blue-900 sm:text-3xl">
                            {board.summary.sla_percent}%
                        </p>
                        <p className="mt-1 text-xs text-slate-500">
                            Target ≥ 95% tepat waktu
                        </p>
                    </div>

                    <div className="rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-sm">
                        <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                            Zona Selesai
                        </p>
                        <p className="mt-1.5 text-2xl font-extrabold tabular-nums text-emerald-600 sm:text-3xl">
                            {board.summary.completed_total}/{board.summary.total}
                        </p>
                        <p className="mt-1 text-xs text-slate-500">
                            {board.summary.pending} belum dikerjakan
                        </p>
                    </div>

                    <div className="rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-sm">
                        <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                            Proses & Kendala
                        </p>
                        <p className="mt-1.5 text-2xl font-extrabold tabular-nums text-amber-500 sm:text-3xl">
                            {board.summary.attention_count}
                        </p>
                        <p className="mt-1 text-xs text-slate-500">
                            {board.summary.in_progress} berjalan · {board.summary.completed_late} terlambat · {board.summary.missed} terlewat
                        </p>
                    </div>

                    <div className="rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-sm">
                        <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                            Tiket Aktif OB
                        </p>
                        <p className="mt-1.5 text-2xl font-extrabold tabular-nums text-rose-600 sm:text-3xl">
                            {board.ob_tickets_count}
                        </p>
                        <p className="mt-1 text-xs text-slate-500">
                            Laporan langsung petugas OB
                        </p>
                    </div>
                </div>

                {/* Bar Filter & Switcher Tampilan (dirancang muat 1 baris pada Windows 150% / 1280px) */}
                <div className="rounded-2xl border border-slate-200 bg-white p-3 shadow-sm">
                    <div className="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:gap-2">
                        <div className="inline-flex rounded-xl bg-slate-100 p-1 shrink-0 self-start lg:self-auto">
                            <button
                                type="button"
                                onClick={() => setViewMode('board')}
                                className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg px-2.5 py-1 text-xs font-semibold transition ${
                                    viewMode === 'board'
                                        ? 'bg-white text-slate-900 shadow-sm'
                                        : 'text-slate-600 hover:text-slate-900'
                                }`}
                            >
                                <LayoutGrid className="h-3.5 w-3.5" />
                                Peta Harian ({board.zones.length})
                            </button>
                            <button
                                type="button"
                                onClick={() => setViewMode('table')}
                                className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg px-2.5 py-1 text-xs font-semibold transition ${
                                    viewMode === 'table'
                                        ? 'bg-white text-slate-900 shadow-sm'
                                        : 'text-slate-600 hover:text-slate-900'
                                }`}
                            >
                                <List className="h-3.5 w-3.5" />
                                Tabel Log ({logs.length})
                            </button>
                        </div>

                        <form
                            onSubmit={(e) => applyFilters(e)}
                            className={`flex min-w-0 flex-1 flex-wrap items-center gap-1.5 ${
                                viewMode === 'board' ? 'lg:flex-nowrap' : ''
                            }`}
                        >
                            {viewMode === 'board' ? (
                                <Input
                                    type="date"
                                    aria-label="Tanggal monitor"
                                    value={dateTo || dateFrom}
                                    onChange={(e) => {
                                        const nextDate = e.target.value;

                                        setDateFrom(nextDate);
                                        setDateTo(nextDate);
                                    }}
                                    className="h-8 w-full px-2 text-xs sm:w-[132px] lg:shrink-0"
                                />
                            ) : (
                                <>
                                    <Input
                                        type="date"
                                        aria-label="Tanggal mulai"
                                        value={dateFrom}
                                        onChange={(e) => setDateFrom(e.target.value)}
                                        className="h-8 w-full px-2 text-xs sm:w-[132px]"
                                    />
                                    <Input
                                        type="date"
                                        aria-label="Tanggal akhir"
                                        value={dateTo}
                                        onChange={(e) => setDateTo(e.target.value)}
                                        className="h-8 w-full px-2 text-xs sm:w-[132px]"
                                    />
                                </>
                            )}

                            <select
                                aria-label="Filter gedung"
                                title={floor || 'Semua Gedung'}
                                value={floor}
                                onChange={(e) => setFloor(e.target.value)}
                                className="h-8 w-full min-w-0 flex-1 rounded-md border border-input bg-background px-2 text-xs sm:w-auto lg:max-w-[160px]"
                            >
                                <option value="">Semua Gedung</option>
                                {floors.map((f) => (
                                    <option key={f} value={f}>{f}</option>
                                ))}
                            </select>

                            <select
                                aria-label="Filter ruangan"
                                title={areas.find((a) => String(a.id) === areaId)?.name || 'Semua Ruangan'}
                                value={areaId}
                                onChange={(e) => setAreaId(e.target.value)}
                                className="h-8 w-full min-w-0 flex-1 rounded-md border border-input bg-background px-2 text-xs sm:w-auto lg:max-w-[170px]"
                            >
                                <option value="">Semua Ruangan</option>
                                {areas.map((a) => (
                                    <option key={a.id} value={String(a.id)}>{a.name}</option>
                                ))}
                            </select>

                            <select
                                aria-label="Filter petugas OB"
                                title={obAdmins.find((o) => String(o.id) === obId)?.name || 'Semua OB'}
                                value={obId}
                                onChange={(e) => setObId(e.target.value)}
                                className="h-8 w-full min-w-0 flex-1 rounded-md border border-input bg-background px-2 text-xs sm:w-auto lg:max-w-[140px]"
                            >
                                <option value="">Semua OB</option>
                                {obAdmins.map((o) => (
                                    <option key={o.id} value={String(o.id)}>{o.name}</option>
                                ))}
                            </select>

                            {viewMode === 'table' && (
                                <select
                                    aria-label="Filter status"
                                    value={status}
                                    onChange={(e) => setStatus(e.target.value)}
                                    className="h-8 w-full min-w-0 rounded-md border border-input bg-background px-2 text-xs sm:w-32"
                                >
                                    <option value="">Semua Status</option>
                                    <option value="completed_on_time">Tepat Waktu</option>
                                    <option value="completed_late">Terlambat</option>
                                    <option value="in_progress">Berjalan</option>
                                    <option value="missed">Terlewat</option>
                                </select>
                            )}

                            <div className="relative min-w-[110px] flex-1">
                                <Search className="h-3.5 w-3.5 text-muted-foreground absolute left-2 top-2.5" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Cari area / OB..."
                                    className="h-8 pl-7 pr-2 text-xs"
                                />
                            </div>

                            <div className="flex shrink-0 gap-1">
                                <Button type="submit" size="sm" className="h-8 whitespace-nowrap px-3 text-xs bg-blue-900 hover:bg-blue-800 text-white">
                                    Terapkan
                                </Button>
                                {(floor || status || areaId || obId || search) && (
                                    <Button type="button" variant="ghost" size="sm" className="h-8 whitespace-nowrap px-2 text-xs" onClick={resetFilters}>
                                        Reset
                                    </Button>
                                )}
                            </div>
                        </form>
                    </div>
                </div>

                {/* View 1: Peta Status Zona + Tiket Aktif OB */}
                {viewMode === 'board' ? (
                    <div className="grid grid-cols-1 items-start gap-4 lg:grid-cols-12 lg:gap-5">
                        {/* Left: Peta Status Zona Gedung */}
                        <section className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5 lg:col-span-8">
                            <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <h2 className="text-base font-bold text-slate-900">
                                    Peta Status Zona Gedung
                                </h2>
                                <div className="flex flex-wrap items-center gap-2">
                                    {LEGEND_ORDER.map((key) => {
                                        const meta = ZONE_STATUS_META[key];
                                        const active = status === key;

                                        return (
                                            <button
                                                key={key}
                                                type="button"
                                                onClick={() => setStatus((prev) => (prev === key ? '' : key))}
                                                className={`inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-medium transition ${
                                                    active
                                                        ? 'bg-slate-900 text-white'
                                                        : 'text-slate-600 hover:bg-slate-100'
                                                }`}
                                            >
                                                <span className={`h-2.5 w-2.5 rounded-full ${meta.dotClass}`} />
                                                {meta.label}
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>

                            {buildingGroups.length === 0 ? (
                                <div className="rounded-xl border border-dashed border-slate-200 bg-slate-50/70 px-6 py-12 text-center">
                                    <Building2 className="mx-auto mb-2.5 h-8 w-8 text-slate-300" />
                                    <p className="text-sm font-semibold text-slate-800">
                                        {board.zones.length === 0
                                            ? 'Belum ada jadwal aktif pada tanggal ini.'
                                            : 'Tidak ada zona yang cocok dengan filter status.'}
                                    </p>
                                    <p className="mt-1 text-xs text-slate-500">
                                        {board.zones.length === 0
                                            ? 'Tambahkan ruangan dan jadwal di menu Area & QR agar muncul di peta harian.'
                                            : 'Klik ulang legenda status atau tombol Reset untuk melihat semua zona.'}
                                    </p>
                                </div>
                            ) : (
                                <div className="space-y-5">
                                    {buildingGroups.map((group) => {
                                        const allDone = group.totalCount > 0 && group.completedCount === group.totalCount;

                                        return (
                                            <div key={group.key} className="space-y-3">
                                                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2">
                                                    <div className="flex min-w-0 items-center gap-2">
                                                        <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-600">
                                                            <Building2 className="h-3.5 w-3.5" />
                                                        </span>
                                                        <h3 className="truncate text-sm font-bold text-slate-900">
                                                            {group.label}
                                                        </h3>
                                                    </div>

                                                    <div className="flex shrink-0 items-center gap-1.5 text-[11px] font-semibold tabular-nums">
                                                        <span
                                                            className={`rounded-full border px-2 py-0.5 ${
                                                                allDone
                                                                    ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                                                    : 'border-slate-200 bg-slate-50 text-slate-600'
                                                            }`}
                                                        >
                                                            {group.completedCount}/{group.totalCount} selesai
                                                        </span>
                                                        {group.attentionCount > 0 && (
                                                            <span className="rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-amber-800">
                                                                {group.attentionCount} perlu perhatian
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>

                                                <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                                                    {group.zones.map((zone) => {
                                                        const meta = ZONE_STATUS_META[zone.status];
                                                        const areaIdVal = zone.area?.id;
                                                        const isMultiShift = areaIdVal ? (hasMultipleSchedulesOnSameArea.get(areaIdVal) ?? 0) > 1 : false;

                                                        return (
                                                            <button
                                                                key={zone.schedule_id}
                                                                type="button"
                                                                onClick={() => openZoneDetail(zone)}
                                                                className={`group flex flex-col justify-between rounded-xl border px-4 py-3.5 text-left transition focus:outline-none focus:ring-2 focus:ring-sky-500 ${meta.cardClass}`}
                                                            >
                                                                <div className="flex items-start justify-between gap-3">
                                                                    <div className="flex min-w-0 items-start gap-2.5">
                                                                        <span className={`mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full ${meta.dotClass}`} />
                                                                        <div className="min-w-0">
                                                                            <p className="truncate text-sm font-bold text-slate-900 group-hover:text-blue-900">
                                                                                {zone.area?.name || '-'}
                                                                            </p>
                                                                            <p className="mt-0.5 truncate text-xs text-slate-500">
                                                                                {buildZoneMetaSubtitle(zone)}
                                                                                {isMultiShift ? ` · ${zone.schedule_title}` : ''}
                                                                            </p>
                                                                        </div>
                                                                    </div>

                                                                    <span
                                                                        className={`shrink-0 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold ${meta.badgeClass}`}
                                                                    >
                                                                        {meta.label}
                                                                    </span>
                                                                </div>

                                                                <div className="mt-3.5 flex items-center justify-between gap-2 border-t border-slate-100 pt-2.5 text-xs">
                                                                    <div className="flex items-center gap-2 text-slate-600 tabular-nums">
                                                                        <span>
                                                                            Progres:{' '}
                                                                            <strong className="font-bold text-slate-900">
                                                                                {zone.checked_items_count}/{zone.total_items_count}
                                                                            </strong>
                                                                        </span>
                                                                        {zone.photos_count > 0 && (
                                                                            <span className="inline-flex items-center gap-0.5 text-slate-500">
                                                                                <Camera className="h-3 w-3" />
                                                                                {zone.photos_count}
                                                                            </span>
                                                                        )}
                                                                    </div>
                                                                    <span className="truncate text-slate-500">
                                                                        {buildZoneFooterNote(zone)}
                                                                    </span>
                                                                </div>
                                                            </button>
                                                        );
                                                    })}
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </section>

                        {/* Right: Tiket Aktif OB */}
                        <aside className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5 lg:col-span-4">
                            <div className="mb-4 flex items-center justify-between gap-2">
                                <h2 className="text-base font-bold text-slate-900">
                                    Tiket Terkait OB
                                </h2>
                                <span className="rounded-full border border-rose-200 bg-rose-50 px-2.5 py-0.5 text-[11px] font-bold tabular-nums text-rose-700">
                                    {board.ob_tickets_count} tiket
                                </span>
                            </div>

                            {board.ob_tickets.length === 0 ? (
                                <div className="rounded-xl border border-dashed border-slate-200 bg-slate-50/70 px-4 py-10 text-center">
                                    <Ticket className="mx-auto mb-2 h-7 w-7 text-slate-300" />
                                    <p className="text-xs font-semibold text-slate-700">
                                        Tidak ada tiket aktif dari OB
                                    </p>
                                    <p className="mt-1 text-[11px] text-slate-500">
                                        Laporan kerusakan dari tombol Lapor di layar OB akan tampil di sini.
                                    </p>
                                </div>
                            ) : (
                                <div className="space-y-3">
                                    {board.ob_tickets.map((ticket) => {
                                        const tMeta = getTicketStatusMeta(ticket.status, ticket.unit_name);

                                        const inner = (
                                            <div
                                                className={`rounded-xl border p-3.5 transition ${
                                                    ticket.status === 'open'
                                                        ? 'border-rose-200 bg-rose-50/45 hover:border-rose-300'
                                                        : 'border-rose-200/70 bg-rose-50/20 hover:border-rose-300'
                                                }`}
                                            >
                                                <div className="flex items-center justify-between gap-2">
                                                    <span className="font-mono text-[11px] font-bold text-rose-700">
                                                        {ticket.formatted_id}
                                                    </span>
                                                    <span
                                                        className={`shrink-0 rounded-full border px-2 py-0.5 text-[10px] font-semibold ${tMeta.badgeClass}`}
                                                    >
                                                        {tMeta.label}
                                                    </span>
                                                </div>

                                                <p className="mt-2 text-sm font-bold leading-snug text-slate-900">
                                                    {ticket.sub_unit_name || 'Laporan Kerusakan'}
                                                </p>
                                                {ticket.unit_name && (
                                                    <p className="text-xs font-medium text-rose-700">
                                                        {ticket.unit_name}
                                                    </p>
                                                )}
                                                {ticket.snippet && (
                                                    <p className="mt-1.5 line-clamp-2 text-xs leading-relaxed text-slate-600">
                                                        {ticket.snippet}
                                                    </p>
                                                )}

                                                <p className="mt-2.5 text-[11px] text-slate-500">
                                                    Dilaporkan {ticket.reporter_name} • {formatTicketTime(ticket.created_at)}
                                                </p>
                                            </div>
                                        );

                                        if (ticket.url) {
                                            return (
                                                <Link key={ticket.id} href={ticket.url} className="block">
                                                    {inner}
                                                </Link>
                                            );
                                        }

                                        return <div key={ticket.id}>{inner}</div>;
                                    })}
                                </div>
                            )}
                        </aside>
                    </div>
                ) : (
                    /* View 2: Tabel Log & Export */
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-3">
                            <CardTitle className="text-base font-semibold">
                                Log Pelaksanaan Kebersihan ({logs.length})
                            </CardTitle>
                            <div className="flex flex-wrap gap-2 text-xs text-slate-500 tabular-nums">
                                <span>Tepat: <strong className="text-emerald-700">{summary.completed_on_time}</strong></span>
                                <span>· Telat: <strong className="text-amber-700">{summary.completed_late}</strong></span>
                                <span>· Jalan: <strong className="text-sky-700">{summary.in_progress}</strong></span>
                                <span>· Lewat: <strong className="text-rose-700">{summary.missed}</strong></span>
                            </div>
                        </CardHeader>
                        <CardContent className="overflow-x-auto p-0">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Tanggal</TableHead>
                                        <TableHead>Ruangan / Jadwal</TableHead>
                                        <TableHead>Petugas OB</TableHead>
                                        <TableHead className="text-center">Scan Masuk</TableHead>
                                        <TableHead className="text-center">Selesai</TableHead>
                                        <TableHead className="text-center">Durasi</TableHead>
                                        <TableHead className="text-center">Tugas</TableHead>
                                        <TableHead className="text-center">Foto</TableHead>
                                        <TableHead className="text-center">Status</TableHead>
                                        <TableHead className="text-right">Detail</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {logs.length === 0 ? (
                                        <TableRow>
                                            <TableCell colSpan={10} className="py-10 text-center text-muted-foreground">
                                                Belum ada log kebersihan pada periode dan filter yang dipilih.
                                            </TableCell>
                                        </TableRow>
                                    ) : (
                                        logs.map((log) => {
                                            const meta = ZONE_STATUS_META[log.status];

                                            return (
                                                <TableRow key={log.id}>
                                                    <TableCell className="whitespace-nowrap font-mono text-xs">{log.scheduled_date}</TableCell>
                                                    <TableCell>
                                                        <div className="font-medium">{log.area?.full_name || '-'}</div>
                                                        <div className="text-xs text-muted-foreground">
                                                            {log.schedule?.title || '-'}
                                                            {log.schedule ? ` (${log.schedule.start_time.slice(0, 5)}–${log.schedule.deadline_time.slice(0, 5)})` : ''}
                                                        </div>
                                                    </TableCell>
                                                    <TableCell className="text-sm">{log.ob?.name || '-'}</TableCell>
                                                    <TableCell className="whitespace-nowrap text-center font-mono text-xs tabular-nums">
                                                        {log.scanned_at ? log.scanned_at.slice(11) : '-'}
                                                    </TableCell>
                                                    <TableCell className="whitespace-nowrap text-center font-mono text-xs tabular-nums">
                                                        {log.completed_at ? log.completed_at.slice(11) : '-'}
                                                    </TableCell>
                                                    <TableCell className="text-center font-mono text-xs tabular-nums">
                                                        {formatDuration(log.duration_seconds)}
                                                    </TableCell>
                                                    <TableCell className="text-center text-xs tabular-nums">
                                                        {log.total_items_count !== null ? `${log.checked_items_count ?? 0}/${log.total_items_count}` : '-'}
                                                    </TableCell>
                                                    <TableCell className="text-center">
                                                        <span className="inline-flex items-center gap-1 text-xs tabular-nums text-muted-foreground">
                                                            <Camera className="h-3.5 w-3.5" />
                                                            {log.photos_count}
                                                        </span>
                                                    </TableCell>
                                                    <TableCell className="text-center">
                                                        <div className="flex flex-col items-center gap-1">
                                                            <Badge variant="outline" className={meta.badgeClass}>
                                                                {meta.tableLabel}
                                                            </Badge>
                                                            {log.is_offline_submission && (
                                                                <span className="text-[10px] text-slate-500">Offline Sync</span>
                                                            )}
                                                        </div>
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        <Button variant="ghost" size="icon" title="Lihat detail" onClick={() => setDetailLog(log)}>
                                                            <Eye className="h-4 w-4 text-sky-600" />
                                                        </Button>
                                                    </TableCell>
                                                </TableRow>
                                            );
                                        })
                                    )}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>
                )}
            </div>

            {/* Modal Detail Jadwal (status Belum) */}
            <Dialog open={Boolean(detailZone)} onOpenChange={(open) => !open && setDetailZone(null)}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{detailZone?.area?.full_name || detailZone?.area?.name || 'Detail Zona'}</DialogTitle>
                        <DialogDescription>
                            {detailZone?.schedule_title} · {detailZone?.start_time}–{detailZone?.deadline_time}
                        </DialogDescription>
                    </DialogHeader>
                    {detailZone && (
                        <div className="space-y-4">
                            <div className="grid grid-cols-2 gap-3 rounded-xl border bg-slate-50 p-3 text-xs">
                                <div>
                                    <p className="text-muted-foreground">Status</p>
                                    <p className="mt-0.5 font-semibold text-slate-800">Menunggu Scan QR</p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground">Petugas Ditugaskan</p>
                                    <p className="mt-0.5 font-semibold text-slate-800">
                                        {detailZone.assigned_ob?.name || 'Semua Petugas OB'}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground">Lokasi</p>
                                    <p className="mt-0.5 font-semibold text-slate-800">
                                        {detailZone.area?.floor_or_building || '-'}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground">Kode QR</p>
                                    <p className="mt-0.5 font-mono font-semibold text-slate-800">
                                        {detailZone.area?.code || '-'}
                                    </p>
                                </div>
                            </div>

                            <div>
                                <h3 className="mb-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                    Checklist Terjadwal ({detailZone.tasks.length})
                                </h3>
                                {detailZone.tasks.length === 0 ? (
                                    <p className="text-xs text-muted-foreground">Belum ada tugas pada jadwal ini.</p>
                                ) : (
                                    <div className="space-y-1.5">
                                        {detailZone.tasks.map((task) => (
                                            <div key={task.id} className="flex items-center gap-2 rounded-lg border px-3 py-2 text-sm">
                                                <Clock className="h-4 w-4 shrink-0 text-slate-400" />
                                                <span>{task.name}</span>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </div>
                    )}
                </DialogContent>
            </Dialog>

            {/* Modal Detail Log */}
            <Dialog open={Boolean(detailLog)} onOpenChange={(open) => !open && setDetailLog(null)}>
                <DialogContent className="sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{detailLog?.area?.full_name || 'Detail Kebersihan'}</DialogTitle>
                        <DialogDescription>
                            {detailLog?.schedule?.title} · {detailLog?.scheduled_date}
                        </DialogDescription>
                    </DialogHeader>
                    {detailLog && (
                        <div className="space-y-4">
                            <div className="grid grid-cols-2 gap-3 rounded-xl border bg-slate-50 p-3 text-xs sm:grid-cols-4">
                                <div>
                                    <p className="text-muted-foreground">Petugas OB</p>
                                    <p className="mt-0.5 font-semibold">{detailLog.ob?.name || '-'}</p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground">Scan Masuk</p>
                                    <p className="mt-0.5 font-mono font-semibold">{detailLog.scanned_at || '-'}</p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground">Selesai</p>
                                    <p className="mt-0.5 font-mono font-semibold">{detailLog.completed_at || '-'}</p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground">Durasi</p>
                                    <p className="mt-0.5 font-mono font-semibold">{formatDuration(detailLog.duration_seconds)}</p>
                                </div>
                            </div>

                            {detailLog.late_reason && (
                                <div className="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                                    Alasan terlambat: <span className="font-semibold">{getLateReasonLabel(detailLog.late_reason)}</span>
                                </div>
                            )}

                            {detailLog.is_offline_submission && (
                                <div className="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-700">
                                    Dikirim dari mode offline{detailLog.synced_at ? ` · Tersinkron: ${detailLog.synced_at}` : ''}.
                                </div>
                            )}

                            <div>
                                <h3 className="mb-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                    Checklist Pekerjaan
                                </h3>
                                {detailLog.items && detailLog.items.length > 0 ? (
                                    <div className="space-y-1.5">
                                        {detailLog.items.map((item) => (
                                            <div key={item.cleaning_task_id} className="flex items-center justify-between rounded-lg border px-3 py-2 text-sm">
                                                <div className="flex items-center gap-2">
                                                    {item.is_checked ? (
                                                        <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-600" />
                                                    ) : (
                                                        <XCircle className="h-4 w-4 shrink-0 text-slate-300" />
                                                    )}
                                                    <span className={item.is_checked ? 'font-medium' : 'text-muted-foreground'}>
                                                        {item.name || `Tugas #${item.cleaning_task_id}`}
                                                    </span>
                                                </div>
                                                <span className="font-mono text-xs text-muted-foreground">
                                                    {item.checked_at ? item.checked_at.slice(11) : '-'}
                                                </span>
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <p className="text-xs text-muted-foreground">Belum ada checklist yang dicatat.</p>
                                )}
                            </div>

                            {detailLog.notes && (
                                <div>
                                    <h3 className="mb-1 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                        Catatan Petugas
                                    </h3>
                                    <p className="rounded-lg border bg-slate-50 p-3 text-sm text-slate-700">{detailLog.notes}</p>
                                </div>
                            )}

                            {detailLog.attachments && detailLog.attachments.length > 0 && (
                                <div>
                                    <h3 className="mb-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                        Foto Bukti ({detailLog.attachments.length})
                                    </h3>
                                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                        {detailLog.attachments.map((att) => (
                                            <button
                                                key={att.id}
                                                type="button"
                                                onClick={() => openPhoto(att)}
                                                className="group relative aspect-video overflow-hidden rounded-xl border bg-slate-100 focus:outline-none focus:ring-2 focus:ring-sky-500"
                                            >
                                                <img
                                                    src={att.url}
                                                    alt={`Bukti foto ${att.id}`}
                                                    className="h-full w-full object-cover transition-transform group-hover:scale-105"
                                                />
                                                {att.captured_at && (
                                                    <span className="absolute bottom-1 right-1 rounded bg-black/65 px-1.5 py-0.5 font-mono text-[10px] text-white">
                                                        {att.captured_at.slice(11)}
                                                    </span>
                                                )}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </div>
                    )}
                </DialogContent>
            </Dialog>

            {/* Modal Zoom Foto */}
            <Dialog open={Boolean(previewPhoto)} onOpenChange={(open) => !open && setPreviewPhoto(null)}>
                <DialogContent className="flex h-[85vh] flex-col sm:max-w-4xl">
                    <DialogHeader className="flex-row items-center justify-between gap-2 pr-8">
                        <div>
                            <DialogTitle>Pratinjau Foto Bukti</DialogTitle>
                            <DialogDescription>
                                {previewPhoto?.captured_at || previewPhoto?.mime_type || ''}
                            </DialogDescription>
                        </div>
                        <ImageZoomToolbar
                            zoom={zoom}
                            max={maxZoom}
                            onZoomOut={() => setZoom((z) => Math.max(50, z - 25))}
                            onZoomIn={() => setZoom((z) => Math.min(maxZoom, z + 25))}
                            onReset={() => setZoom(100)}
                        />
                    </DialogHeader>
                    {previewPhoto && (
                        <ZoomableImageCanvas
                            src={previewPhoto.url}
                            alt={`Foto bukti #${previewPhoto.id}`}
                            zoom={zoom}
                            onZoomChange={setZoom}
                            onMaxZoomChange={setMaxZoom}
                            downloadUrl={previewPhoto.url}
                            className="rounded-lg border bg-slate-100"
                        />
                    )}
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
