import React, { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { StatusBadge } from '@/Components/StatusBadge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import MonthlyUnitChart from '@/Components/Charts/MonthlyUnitChart';
import SubUnitChart from '@/Components/Charts/SubUnitChart';
import { AlertTriangle, Eye, Clock, Hourglass, Folder, CheckCircle, XCircle, Calendar, Star, Plus, UserCheck, Smartphone } from 'lucide-react';
import LazyECharts from '@/Components/Charts/LazyECharts';
import { formatTicketId } from '@/lib/utils';
import IbadahHubCard from '@/Components/Ibadah/IbadahHubCard';

// ── 1. Color Palettes & Metadata ──
const SLA_PIE_COLOR_MAP = {
    'Dalam SLA': '#22c55e',
    'Pelanggaran Respon': '#f97316',
    'Pelanggaran Penyelesaian': '#ef4444',
    'Pelanggaran Keduanya': '#991b1b',
} satisfies Record<string, string>;

const STATUS_META = {
    open: { label: 'Tiket Masuk', bg: 'from-blue-500 to-blue-600', icon: Folder, anim: 'group-hover:-translate-y-2 group-hover:rotate-12 group-hover:opacity-100' },
    on_proses: { label: 'Diproses', bg: 'from-orange-500 to-orange-600', icon: Clock, anim: 'group-hover:-rotate-12 group-hover:scale-110 group-hover:opacity-100' },
    pending: { label: 'Tertunda', bg: 'from-zinc-500 to-zinc-600', icon: Hourglass, anim: 'group-hover:rotate-180 transition-transform duration-500 group-hover:opacity-100' },
    solve: { label: 'Selesai', bg: 'from-green-500 to-green-600', icon: CheckCircle, anim: 'group-hover:scale-125 group-hover:opacity-100' },
    reject: { label: 'Ditolak', bg: 'from-red-500 to-red-600', icon: XCircle, anim: 'group-hover:rotate-90 group-hover:scale-110 group-hover:opacity-100' },
} satisfies Record<string, { label: string; bg: string; icon: React.ElementType; anim: string }>;

// ── 2. TypeScript Interfaces ──
export interface StatusCounts {
    open: number;
    on_proses: number;
    pending: number;
    solve: number;
    reject: number;
}

export interface TopUser {
    id: number;
    username: string;
    nama_divisi: string;
    total_tiket: number;
}

export interface TopUserAll {
    username: string;
    total_tiket: number;
}

export interface FollowUpTicketUser {
    id: number;
    username: string;
}

export interface FollowUpTicketUnit {
    id: number;
    nama_unit: string;
}

export interface FollowUpTicketSubUnit {
    id: number;
    nama_layanan: string;
}

export interface FollowUpTicket {
    id: number;
    status: string;
    created_at?: string;
    user?: FollowUpTicketUser | null;
    unit?: FollowUpTicketUnit | null;
    sub_unit?: FollowUpTicketSubUnit | null;
}

export interface AssignedToMeTicket {
    id: number;
    status: string;
    source: string;
    created_at: string;
    user: { id: number; username: string } | null;
    sub_unit: { nama_layanan: string } | null;
}

export interface UnitItem {
    id: number;
    nama_unit: string;
    aktif?: boolean;
}

export interface ChartRow {
    [key: string]: string | number;
}

export interface SubUnitChartItem {
    name: string;
    value: number;
}

export interface CsatTrendItem {
    bulan: string;
    rata_rata: number;
    total: number;
}

export interface TiketBulananItem {
    bulan: string;
    total: number;
    selesai: number;
    aktif: number;
}

export interface SlaStats {
    responseCompliance: number;
    resolutionCompliance: number;
    totalBreach: number;
    totalWarning: number;
    totalAll: number;
    activeBreach?: number;
    activeWarning?: number;
}

export interface SlaPieChartItem {
    name: string;
    value: number;
}

export interface SlaBarChartItem {
    unit_nama: string;
    total: number;
    dalam_sla: number;
    breach: number;
}

export interface SlaTrendItem {
    bulan: string;
    total: number;
    dalam_sla: number;
    persentase_sla: number;
}

export interface DashboardFilters {
    month?: number | string | null;
    year?: number | string | null;
}

export interface SlaFilters {
    period?: string | null;
    unitId?: number | string | null;
}

export interface DashboardProps {
    totalTickets?: number;
    statusCounts?: StatusCounts;
    topUsers?: TopUser[];
    topUsersAll?: TopUserAll[];
    csatTrend?: CsatTrendItem[];
    tiketBulanan?: TiketBulananItem[];
    followUpTickets?: FollowUpTicket[];
    assignedToMeTickets?: AssignedToMeTicket[];
    monthlyChartData?: ChartRow[];
    yearlyChartData?: ChartRow[];
    dailyChartData?: ChartRow[];
    subUnitChartData?: Record<string, SubUnitChartItem[]>;
    units?: UnitItem[];
    filters?: DashboardFilters;
    slaStats?: SlaStats;
    slaPieChartData?: SlaPieChartItem[];
    slaBarChartData?: SlaBarChartItem[];
    slaTrendData?: SlaTrendItem[];
    slaTrendYear?: number;
    slaFilters?: SlaFilters;
}

// ── 3. Komponen Utama DashboardIndex ──
export default function DashboardIndex({
    totalTickets = 0,
    statusCounts,
    topUsers: _topUsers = [],
    followUpTickets = [],
    assignedToMeTickets = [],
    monthlyChartData = [],
    yearlyChartData = [],
    dailyChartData = [],
    subUnitChartData = {},
    units = [],
    filters,
    slaStats,
    slaPieChartData = [],
    slaBarChartData = [],
    slaTrendData = [],
    slaTrendYear,
    slaFilters: _slaFilters,
    topUsersAll = [],
    csatTrend = [],
    tiketBulanan = [],
}: DashboardProps) {
    const { auth } = usePage<any>().props;
    const isObRole = Array.isArray(auth?.roles) && auth.roles.includes('ob');

    const [month, setMonth] = useState<string>(
        filters?.month !== null && filters?.month !== undefined ? String(filters.month) : ''
    );

    const [year, setYear] = useState<string>(
        filters?.year !== null && filters?.year !== undefined ? String(filters.year) : ''
    );

    const [selectedUnit, setSelectedUnit] = useState<string>('');
    const [chartMode, setChartMode] = useState<'bulanan' | 'tahunan'>('bulanan');

    const chartData = chartMode === 'tahunan' ? yearlyChartData : monthlyChartData;

    const applyFilter = () => {
        const params: Record<string, string> = {};

        if (month) params.month = month;

        if (year) params.year = year;
        router.get(route('admin.dashboard'), params, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const currentSubUnitData: SubUnitChartItem[] = selectedUnit
        ? (subUnitChartData?.[selectedUnit] || [])
        : (subUnitChartData?.['_all'] || []);

    // Perhitungan Tingkat Penyelesaian Aman (0 - 100%)
    const solveCount = statusCounts?.solve ?? 0;

    const completionRate = totalTickets > 0
        ? Math.min(100, Math.max(0, Math.round((solveCount / totalTickets) * 100)))
        : 0;

    // Perhitungan Rata-rata Berbobot CSAT Aman (0.0 - 5.0)
    const safeCsatTrend = Array.isArray(csatTrend) ? csatTrend : [];
    const totalCsatReviews = safeCsatTrend.reduce((acc, curr) => acc + (Number(curr.total) || 0), 0);
    const weightedCsatSum = safeCsatTrend.reduce((acc, curr) => acc + ((Number(curr.rata_rata) || 0) * (Number(curr.total) || 0)), 0);
    const avgCsatRaw = totalCsatReviews > 0 ? weightedCsatSum / totalCsatReviews : 0;
    const avgCsat = Math.min(5, Math.max(0, Math.round(avgCsatRaw * 10) / 10));

    const bars = [
        { label: 'Tiket Masuk', count: statusCounts?.open ?? 0, color: 'bg-amber-400', icon: Folder },
        { label: 'Diproses', count: statusCounts?.on_proses ?? 0, color: 'bg-sky-500', icon: Clock },
        { label: 'Tertunda', count: statusCounts?.pending ?? 0, color: 'bg-cyan-400', icon: Hourglass },
    ];

    const months = [
        { value: '', label: 'Semua Bulan' },
        ...Array.from({ length: 12 }, (_, i) => ({
            value: String(i + 1),
            label: new Date(0, i).toLocaleString('id', { month: 'long' }),
        })),
    ];

    const currentYearNum = new Date().getFullYear();

    const years = [
        { value: '', label: 'Semua Tahun' },
        ...Array.from({ length: 5 }, (_, i) => ({
            value: String(currentYearNum - i),
            label: String(currentYearNum - i),
        })),
    ];

    // Data chart aman untuk LazyECharts
    const safeDailyChartData = Array.isArray(dailyChartData) ? dailyChartData : [];
    const safeUnits = Array.isArray(units) ? units : [];
    const safeTopUsersAll = Array.isArray(topUsersAll) ? topUsersAll : [];
    const safeTiketBulanan = Array.isArray(tiketBulanan) ? tiketBulanan : [];
    const safeSlaPieData = Array.isArray(slaPieChartData) ? slaPieChartData : [];
    const safeSlaTrendData = Array.isArray(slaTrendData) ? slaTrendData : [];
    const safeSlaBarData = Array.isArray(slaBarChartData) ? slaBarChartData : [];

    return (
        <AdminLayout title="Dashboard Admin">
            <Head title="Dasbor Admin" />

            <div className="flex flex-col gap-1 mb-6">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Dasbor Admin</h1>
                        <p className="text-sm text-muted-foreground mt-0.5">Ringkasan dan statistik sistem layanan.</p>
                    </div>
                    <div className="flex items-center gap-2">
                        <div className="flex items-center gap-1.5 rounded-lg border border-input bg-white px-3 py-1.5 text-sm shadow-sm">
                            <Calendar className="h-4 w-4 text-muted-foreground" />
                            <select
                                className="bg-transparent border-0 p-0 text-sm focus:ring-0 outline-none cursor-pointer"
                                value={month}
                                onChange={(e) => setMonth(e.target.value)}
                            >
                                {months.map((m) => (
                                    <option key={m.value} value={m.value}>
                                        {m.label}
                                    </option>
                                ))}
                            </select>
                            <span className="text-muted-foreground/40">/</span>
                            <select
                                className="bg-transparent border-0 p-0 text-sm focus:ring-0 outline-none cursor-pointer"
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
                        <Button onClick={applyFilter} size="sm">
                            Terapkan
                        </Button>
                        <Link href="/admin/tiket/buat">
                            <Button size="sm" className="gap-1.5 bg-[#0088cc] hover:bg-[#0077b3] text-white shadow-xs">
                                <Plus className="h-4 w-4" />
                                Ajukan Tiket
                            </Button>
                        </Link>
                    </div>
                </div>
            </div>

            {isObRole && (
                <div className="mb-6 flex items-start gap-3 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
                    <Smartphone className="h-5 w-5 text-sky-600 shrink-0 mt-0.5" />
                    <div>
                        <p className="font-semibold">Gunakan Aplikasi HaloAPU Mobile untuk Tugas Kebersihan</p>
                        <p className="text-xs text-sky-800/85 mt-0.5">
                            Pemindaian QR Code ruangan, checklist kebersihan, dan unggah foto bukti dilakukan langsung melalui aplikasi <strong>HaloAPU Mobile</strong>.
                        </p>
                    </div>
                </div>
            )}

            <div className="mb-6">
                <IbadahHubCard basePath="/admin/ibadah" />
            </div>

            {/* ── Status Cards ── */}
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 mb-8">
                {Object.entries(STATUS_META).map(([key, meta]) => {
                    const Icon = meta.icon;
                    // SAFETY: key is one of the STATUS_META keys which map directly to keys of StatusCounts.
                    const count = statusCounts?.[key as keyof StatusCounts] ?? 0;

                    return (
                        <div
                            key={key}
                            className={`group relative overflow-hidden rounded-xl bg-gradient-to-br ${meta.bg} shadow-md transition-all duration-300 hover:shadow-lg hover:-translate-y-0.5`}
                        >
                            <div className="absolute -top-6 -right-6 h-24 w-24 rounded-full bg-white/20 blur-xl pointer-events-none transition-transform duration-500 group-hover:scale-150" />
                            <div className="absolute -bottom-4 -left-4 h-20 w-20 rounded-full bg-white/5 blur-lg pointer-events-none" />
                            <div className="relative p-5 text-white">
                                <div className="flex items-start justify-between">
                                    <span className="text-sm font-medium text-white/80">{meta.label}</span>
                                    <Icon className={`h-6 w-6 text-white opacity-70 transition-all duration-300 ${meta.anim}`} />
                                </div>
                                <p className="mt-3 text-3xl font-bold">
                                    {count}
                                </p>
                            </div>
                        </div>
                    );
                })}
            </div>

            {/* ── Ditugaskan ke Saya ── */}
            {assignedToMeTickets.length > 0 && (
                <Card className="mb-8">
                    <CardHeader className="flex flex-row items-center gap-2 pb-3">
                        <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-50">
                            <UserCheck className="h-4 w-4 text-indigo-500" />
                        </div>
                        <CardTitle className="text-sm font-semibold">Ditugaskan ke Saya</CardTitle>
                        <span className="ml-auto rounded-full bg-indigo-50 px-2 py-0.5 text-xs font-semibold text-indigo-600">
                            {assignedToMeTickets.length}
                        </span>
                    </CardHeader>
                    <CardContent>
                        <div className="space-y-2">
                            {assignedToMeTickets.map((t) => {
                                const isMobile = (t.source || 'web') === 'mobile';

                                return (
                                    <div
                                        key={t.id}
                                        className="flex items-center justify-between rounded-lg border p-3 text-sm transition-colors hover:bg-muted/50"
                                    >
                                        <div className="flex items-center gap-3 min-w-0">
                                            <span className="shrink-0 font-semibold text-foreground">
                                                #TKT-{formatTicketId(t.id)}
                                            </span>
                                            <StatusBadge status={t.status} />
                                            <span
                                                className={`shrink-0 inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ${isMobile ? 'bg-sky-50 text-sky-700' : 'bg-slate-100 text-slate-600'}`}
                                            >
                                                {isMobile ? 'Mobile' : 'Web'}
                                            </span>
                                            <span className="text-muted-foreground truncate">{t.user?.username || '-'}</span>
                                            <span className="hidden md:inline text-xs text-muted-foreground/60 truncate">
                                                {t.sub_unit?.nama_layanan || '-'}
                                            </span>
                                        </div>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="h-8 w-8 shrink-0"
                                            onClick={() => router.get(route('admin.tiket.show', t.id))}
                                        >
                                            <Eye className="h-4 w-4" />
                                        </Button>
                                    </div>
                                );
                            })}
                        </div>
                    </CardContent>
                </Card>
            )}

            {/* ── Action Items & Status Summary ── */}
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                <Card className="flex flex-col">
                    <CardHeader className="flex flex-row items-center gap-2 pb-3">
                        <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-orange-50">
                            <AlertTriangle className="h-4 w-4 text-orange-500" />
                        </div>
                        <CardTitle className="text-sm font-semibold">Tiket Perlu Ditindak Lanjuti</CardTitle>
                    </CardHeader>
                    <CardContent className="flex-1 overflow-auto">
                        {followUpTickets && followUpTickets.length > 0 ? (
                            <div className="space-y-2">
                                {followUpTickets.map((t) => (
                                    <div
                                        key={t.id}
                                        className="flex items-center justify-between rounded-lg border p-3 text-sm transition-colors hover:bg-muted/50"
                                    >
                                        <div className="flex items-center gap-3 min-w-0">
                                            <span className="shrink-0 font-semibold text-foreground">
                                                #TKT-{formatTicketId(t.id)}
                                            </span>
                                            <StatusBadge status={t.status} />
                                            <span className="text-muted-foreground truncate">{t.user?.username || '-'}</span>
                                            <span className="hidden md:inline text-xs text-muted-foreground/60 truncate">
                                                {t.unit?.nama_unit || '-'} / {t.sub_unit?.nama_layanan || '-'}
                                            </span>
                                        </div>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="h-8 w-8 shrink-0"
                                            onClick={() => router.get(route('admin.tiket.show', t.id))}
                                        >
                                            <Eye className="h-4 w-4" />
                                        </Button>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <div className="flex flex-col items-center gap-2 py-8 text-center">
                                <CheckCircle className="h-8 w-8 text-green-400" />
                                <p className="text-sm text-muted-foreground">Semua tiket sudah ditindak lanjuti.</p>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card className="flex flex-col">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-lg font-bold">Ringkasan Status</CardTitle>
                    </CardHeader>
                    <CardContent className="flex-1 flex flex-col">
                        <div className="flex items-center gap-4 rounded-lg border bg-slate-50/50 p-4">
                            <div className="relative flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100 shrink-0">
                                <svg className="absolute h-full w-full -rotate-90 transform text-emerald-500" viewBox="0 0 100 100">
                                    <circle
                                        className="text-emerald-500/20"
                                        strokeWidth="10"
                                        stroke="currentColor"
                                        fill="transparent"
                                        r="40"
                                        cx="50"
                                        cy="50"
                                    />
                                    <circle
                                        className="text-emerald-500 transition-all duration-1000 ease-in-out"
                                        strokeWidth="10"
                                        strokeDasharray="251.2"
                                        strokeDashoffset={251.2 - (251.2 * completionRate) / 100}
                                        strokeLinecap="round"
                                        stroke="currentColor"
                                        fill="transparent"
                                        r="40"
                                        cx="50"
                                        cy="50"
                                    />
                                </svg>
                                <span className="text-sm font-bold text-emerald-600">{completionRate}%</span>
                            </div>
                            <div>
                                <p className="font-semibold text-sm">Tingkat Penyelesaian</p>
                                <p className="text-xs text-muted-foreground mt-0.5">Persentase permohonan selesai.</p>
                            </div>
                        </div>

                        <div className="space-y-4 mt-6">
                            {bars.map((bar) => {
                                const percent = totalTickets > 0
                                    ? Math.min(100, Math.max(0, (bar.count / totalTickets) * 100))
                                    : 0;

                                return (
                                    <div key={bar.label} className="space-y-2">
                                        <div className="flex items-center justify-between text-xs font-bold">
                                            <div className={`flex items-center gap-1.5 ${bar.color.replace('bg-', 'text-')}`}>
                                                <bar.icon className="w-3.5 h-3.5" />
                                                <span>{bar.label}</span>
                                            </div>
                                            <span className="text-foreground">{bar.count}</span>
                                        </div>
                                        <div className="h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                                            <div className={`h-full rounded-full ${bar.color}`} style={{ width: `${percent}%` }} />
                                        </div>
                                    </div>
                                );
                            })}
                        </div>

                        <div className="mt-6 border-t pt-5">
                            <div className="flex items-center gap-1.5 mb-3 text-sm font-bold text-foreground">
                                <AlertTriangle className="h-4 w-4 text-red-500" />
                                Status SLA Aktif
                            </div>
                            <div className="grid grid-cols-2 gap-3">
                                <div className="rounded-lg border border-red-200 bg-red-50 p-3 text-center">
                                    <p className="text-4xl font-bold text-red-600">{slaStats?.activeBreach ?? slaStats?.totalBreach ?? 0}</p>
                                    <p className="mt-1 flex items-center justify-center gap-1 text-[10px] font-bold text-red-500 uppercase tracking-wider">
                                        🔥 PELANGGARAN SLA
                                    </p>
                                </div>
                                <div className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-center">
                                    <p className="text-4xl font-bold text-amber-600">{slaStats?.activeWarning ?? slaStats?.totalWarning ?? 0}</p>
                                    <p className="mt-1 flex items-center justify-center gap-1 text-[10px] font-bold text-amber-600 uppercase tracking-wider">
                                        ⚠️ Warning (H-1)
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div className="mt-6 border-t pt-5">
                            <div className="flex items-center gap-1.5 mb-3 text-sm font-bold text-foreground">
                                <Star className="h-4 w-4 text-amber-400" />
                                Customer Satisfaction (CSAT)
                            </div>
                            <div className="flex items-center gap-4 rounded-lg border border-amber-200 bg-amber-50 p-4">
                                <div className="text-center shrink-0">
                                    <p className="text-4xl font-bold text-amber-500">{avgCsat || 0}</p>
                                    <p className="text-[10px] font-bold text-amber-600 mt-1">dari 5.0</p>
                                </div>
                                <div className="space-y-1.5 border-l border-amber-200 pl-4 py-1 flex-1">
                                    <div className="flex text-amber-400">
                                        {[1, 2, 3, 4, 5].map((i) => (
                                            <Star
                                                key={i}
                                                className={`h-4 w-4 ${i <= Math.round(avgCsat) ? 'fill-current' : 'text-amber-200'}`}
                                            />
                                        ))}
                                    </div>
                                    <p className="text-xs text-muted-foreground">Berdasarkan {totalCsatReviews} ulasan pengguna</p>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            {/* ── Monthly & Sub Unit Charts ── */}
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                <Card>
                    <CardHeader className="pb-3">
                        <div className="flex items-center justify-between">
                            <CardTitle className="text-sm font-semibold">
                                Grafik {chartMode === 'tahunan' ? 'Tahunan' : `Bulanan${year ? ` (${year})` : ` (${currentYearNum})`}`}
                            </CardTitle>
                            <div className="flex gap-1">
                                <Button
                                    variant={chartMode === 'bulanan' ? 'default' : 'outline'}
                                    size="sm"
                                    onClick={() => setChartMode('bulanan')}
                                >
                                    Bulanan
                                </Button>
                                <Button
                                    variant={chartMode === 'tahunan' ? 'default' : 'outline'}
                                    size="sm"
                                    onClick={() => setChartMode('tahunan')}
                                >
                                    Tahunan
                                </Button>
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent>
                        {chartData && chartData.length > 0 ? (
                            <MonthlyUnitChart data={chartData} xKey={chartMode === 'tahunan' ? 'tahun' : 'bulan'} />
                        ) : (
                            <p className="text-sm text-muted-foreground text-center py-8">
                                {chartMode === 'tahunan' ? 'Belum ada data tahunan.' : 'Pilih tahun untuk menampilkan grafik bulanan.'}
                            </p>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="pb-3">
                        <div className="flex items-center justify-between">
                            <CardTitle className="text-sm font-semibold">Grafik per Sub Unit</CardTitle>
                            <select
                                className="rounded-md border border-input bg-transparent px-2 py-1 text-xs"
                                value={selectedUnit}
                                onChange={(e) => setSelectedUnit(e.target.value)}
                            >
                                <option value="">Semua Unit</option>
                                {safeUnits.map((u) => (
                                    <option key={u.id} value={String(u.id)}>
                                        {u.nama_unit}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </CardHeader>
                    <CardContent>
                        {currentSubUnitData && currentSubUnitData.length > 0 ? (
                            <SubUnitChart data={currentSubUnitData} />
                        ) : (
                            <p className="text-sm text-muted-foreground text-center py-8">Pilih unit untuk melihat grafik.</p>
                        )}
                    </CardContent>
                </Card>
            </div>

            {/* ── Daily Chart (7 Hari Terakhir) ── */}
            <Card className="mb-8">
                <CardHeader className="pb-3">
                    <CardTitle className="text-sm font-semibold">Grafik Tiket Harian (7 Hari Terakhir)</CardTitle>
                </CardHeader>
                <CardContent>
                    {safeDailyChartData.length > 0 ? (
                        <LazyECharts
                            option={{
                                tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' } },
                                legend: { bottom: 0 },
                                grid: { left: '3%', right: '4%', bottom: '10%', containLabel: true },
                                xAxis: { type: 'category', data: safeDailyChartData.map((d) => String(d.date)) },
                                yAxis: { type: 'value' },
                                series: safeUnits.map((u) => ({
                                    name: u.nama_unit,
                                    type: 'line',
                                    smooth: true,
                                    data: safeDailyChartData.map((d) => Number(d[u.nama_unit]) || 0),
                                })),
                            }}
                            height={350}
                        />
                    ) : (
                        <p className="text-sm text-muted-foreground text-center py-8">Belum ada data harian.</p>
                    )}
                </CardContent>
            </Card>

            {/* ── Statistical Charts Section ── */}
            <section className="mb-8 space-y-6">
                <div className="flex items-center gap-2">
                    <div className="h-5 w-1 rounded-full bg-primary" />
                    <h2 className="text-lg font-semibold">Grafik Statistik</h2>
                </div>
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm font-semibold">Top 5 User (Paling Banyak Tiket)</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {safeTopUsersAll.length > 0 ? (
                                <LazyECharts
                                    option={{
                                        tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' } },
                                        grid: { left: '3%', right: '4%', bottom: '3%', containLabel: true },
                                        xAxis: { type: 'value' },
                                        yAxis: {
                                            type: 'category',
                                            data: [...safeTopUsersAll].reverse().map((u) => u.username),
                                        },
                                        series: [
                                            {
                                                name: 'Total Tiket',
                                                type: 'bar',
                                                itemStyle: { color: '#3b82f6', borderRadius: [0, 4, 4, 0] },
                                                data: [...safeTopUsersAll].reverse().map((u) => u.total_tiket),
                                            },
                                        ],
                                    }}
                                    height={250}
                                />
                            ) : (
                                <p className="text-sm text-muted-foreground text-center py-8">Belum ada data.</p>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm font-semibold">Tren CSAT Bulanan</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {safeCsatTrend.length > 0 ? (
                                <LazyECharts
                                    option={{
                                        tooltip: { trigger: 'axis' },
                                        grid: { left: '3%', right: '4%', bottom: '3%', containLabel: true },
                                        xAxis: { type: 'category', data: safeCsatTrend.map((d) => d.bulan) },
                                        yAxis: { type: 'value', min: 1, max: 5 },
                                        series: [
                                            {
                                                name: 'Rata-rata CSAT',
                                                type: 'line',
                                                smooth: true,
                                                itemStyle: { color: '#eab308' },
                                                symbolSize: 8,
                                                data: safeCsatTrend.map((d) => d.rata_rata),
                                            },
                                        ],
                                    }}
                                    height={250}
                                />
                            ) : (
                                <p className="text-sm text-muted-foreground text-center py-8">Belum ada data CSAT.</p>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle className="text-sm font-semibold">Tiket Bulanan (12 Bulan)</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {safeTiketBulanan.length > 0 ? (
                                <LazyECharts
                                    option={{
                                        tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' } },
                                        legend: { bottom: 0 },
                                        grid: { left: '3%', right: '4%', bottom: '10%', containLabel: true },
                                        xAxis: { type: 'category', data: safeTiketBulanan.map((d) => d.bulan) },
                                        yAxis: { type: 'value' },
                                        series: [
                                            {
                                                name: 'Total Tiket',
                                                type: 'bar',
                                                itemStyle: { color: '#3b82f6', borderRadius: [4, 4, 0, 0] },
                                                data: safeTiketBulanan.map((d) => d.total),
                                            },
                                            {
                                                name: 'Selesai',
                                                type: 'bar',
                                                itemStyle: { color: '#22c55e', borderRadius: [4, 4, 0, 0] },
                                                data: safeTiketBulanan.map((d) => d.selesai),
                                            },
                                            {
                                                name: 'Aktif',
                                                type: 'bar',
                                                itemStyle: { color: '#f97316', borderRadius: [4, 4, 0, 0] },
                                                data: safeTiketBulanan.map((d) => d.aktif),
                                            },
                                        ],
                                    }}
                                    height={300}
                                />
                            ) : (
                                <p className="text-sm text-muted-foreground text-center py-8">Belum ada data tiket bulanan.</p>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </section>

            {/* ── SLA Compliance Section ── */}
            {/* ── SLA Compliance Section ── */}
            {(() => {
                const selectedMonthObj = months.find((m) => m.value === month);

                const slaPeriodLabel = (year && month)
                    ? `${selectedMonthObj?.label || ''} ${year}`
                    : (year ? `Tahun ${year}` : (month ? `${selectedMonthObj?.label || ''} (Semua Tahun)` : 'Semua Periode'));

                const trendYearDisplay = slaTrendYear || (year ? String(year) : String(currentYearNum));

                return (
                    <section className="space-y-6">
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div className="flex items-center gap-2">
                                <div className="flex h-6 w-6 items-center justify-center rounded-md bg-primary/10">
                                    <Clock className="h-3.5 w-3.5 text-primary" />
                                </div>
                                <h2 className="text-lg font-semibold">Kepatuhan SLA</h2>
                                <span className="text-xs font-medium text-muted-foreground bg-slate-100 border border-slate-200/80 px-2.5 py-0.5 rounded-full">
                                    Periode: {slaPeriodLabel}
                                </span>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <Card>
                                <CardContent className="p-5">
                                    <div className="flex items-start justify-between">
                                        <div>
                                            <p className="text-sm text-muted-foreground">Kepatuhan SLA Respon</p>
                                            <p className="mt-2 text-3xl font-bold text-green-500">{slaStats?.responseCompliance ?? 100}%</p>
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>
                            <Card>
                                <CardContent className="p-5">
                                    <div className="flex items-start justify-between">
                                        <div>
                                            <p className="text-sm text-muted-foreground">Kepatuhan SLA Penyelesaian</p>
                                            <p className="mt-2 text-3xl font-bold text-primary">{slaStats?.resolutionCompliance ?? 100}%</p>
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>
                            <Card>
                                <CardContent className="p-5">
                                    <div className="flex items-start justify-between">
                                        <div>
                                            <p className="text-sm text-muted-foreground">Total Pelanggaran</p>
                                            <p className="mt-2 text-3xl font-bold text-red-500">{slaStats?.totalBreach ?? 0}</p>
                                            <p className="text-xs text-muted-foreground mt-0.5">dari {slaStats?.totalAll ?? 0} tiket</p>
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>
                        </div>

                        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <Card>
                                <CardHeader className="pb-3">
                                    <div className="flex items-center justify-between">
                                        <CardTitle className="text-sm font-semibold">Distribusi Kepatuhan SLA</CardTitle>
                                        <span className="text-[11px] text-muted-foreground font-normal">{slaPeriodLabel}</span>
                                    </div>
                                </CardHeader>
                                <CardContent>
                                    {safeSlaPieData.some((d) => d.value > 0) ? (
                                        <LazyECharts
                                            option={{
                                                tooltip: {
                                                    trigger: 'item',
                                                    formatter: '{b}: <strong>{c} tiket</strong> ({d}%)',
                                                },
                                                legend: {
                                                    bottom: 0,
                                                    itemWidth: 10,
                                                    itemHeight: 10,
                                                    textStyle: { fontSize: 11 },
                                                },
                                                series: [
                                                    {
                                                        name: 'Kepatuhan SLA',
                                                        type: 'pie',
                                                        radius: ['45%', '70%'],
                                                        center: ['50%', '45%'],
                                                        avoidLabelOverlap: true,
                                                        itemStyle: {
                                                            borderRadius: 6,
                                                            borderColor: '#fff',
                                                            borderWidth: 2,
                                                        },
                                                        label: {
                                                            show: false,
                                                            position: 'center',
                                                        },
                                                        emphasis: {
                                                            label: {
                                                                show: true,
                                                                fontSize: 14,
                                                                fontWeight: 'bold',
                                                                formatter: '{b}\n{c} ({d}%)',
                                                            },
                                                        },
                                                        data: safeSlaPieData.map((d) => ({
                                                            value: d.value,
                                                            name: d.name,
                                                            // SAFETY: Look up SLA pie slice color by name using keyof; fallback to default blue.
                                                            itemStyle: { color: SLA_PIE_COLOR_MAP[d.name as keyof typeof SLA_PIE_COLOR_MAP] || '#3b82f6' },
                                                        })),
                                                    },
                                                ],
                                            }}
                                            height={300}
                                        />
                                    ) : (
                                        <p className="text-sm text-muted-foreground text-center py-16">Belum ada data tiket untuk periode ini.</p>
                                    )}
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader className="pb-3">
                                    <div className="flex items-center justify-between">
                                        <CardTitle className="text-sm font-semibold">Tren Kepatuhan SLA ({trendYearDisplay})</CardTitle>
                                        <span className="text-[11px] text-muted-foreground font-normal">Januari – Desember</span>
                                    </div>
                                </CardHeader>
                                <CardContent>
                                    {safeSlaTrendData.length > 0 ? (
                                        <LazyECharts
                                            option={{
                                                tooltip: {
                                                    trigger: 'axis',
                                                    formatter: (params: any) => {
                                                        if (Array.isArray(params) && params.length > 0) {
                                                            const p = params[0];
                                                            const item = safeSlaTrendData[p.dataIndex];
                                                            const val = p.value !== undefined && p.value !== null ? p.value : 0;
                                                            const total = item?.total ?? 0;
                                                            const dalamSla = item?.dalam_sla ?? 0;

                                                            return `<strong>${p.name || p.axisValueLabel || ''} ${trendYearDisplay}</strong><br/>` +
                                                                   `Kepatuhan: <strong>${val}%</strong><br/>` +
                                                                   `<span style="font-size:11px;color:#94a3b8">Tiket: ${dalamSla} / ${total} dalam SLA</span>`;
                                                        }

                                                        return '';
                                                    },
                                                },
                                                grid: { left: '3%', right: '4%', bottom: '3%', containLabel: true },
                                                xAxis: { type: 'category', data: safeSlaTrendData.map((d) => d.bulan) },
                                                yAxis: { type: 'value', min: 0, max: 100, axisLabel: { formatter: '{value} %' } },
                                                series: [
                                                    {
                                                        name: 'Kepatuhan SLA (%)',
                                                        type: 'line',
                                                        smooth: true,
                                                        itemStyle: { color: '#22c55e' },
                                                        symbolSize: 8,
                                                        data: safeSlaTrendData.map((d) => d.persentase_sla),
                                                    },
                                                ],
                                            }}
                                            height={300}
                                        />
                                    ) : (
                                        <p className="text-sm text-muted-foreground text-center py-16">Belum ada data tren SLA.</p>
                                    )}
                                </CardContent>
                            </Card>
                        </div>

                        {safeSlaBarData.length > 0 && (
                            <Card>
                                <CardHeader className="pb-3">
                                    <div className="flex items-center justify-between">
                                        <CardTitle className="text-sm font-semibold">Kepatuhan SLA per Unit</CardTitle>
                                        <span className="text-[11px] text-muted-foreground font-normal">{slaPeriodLabel}</span>
                                    </div>
                                </CardHeader>
                                <CardContent>
                                    <LazyECharts
                                        option={{
                                            tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' } },
                                            legend: { bottom: 0 },
                                            grid: { left: '3%', right: '4%', bottom: '10%', containLabel: true },
                                            xAxis: { type: 'category', data: safeSlaBarData.map((d) => d.unit_nama) },
                                            yAxis: { type: 'value' },
                                            series: [
                                                {
                                                    name: 'Dalam SLA',
                                                    type: 'bar',
                                                    stack: 'total',
                                                    itemStyle: { color: '#22c55e' },
                                                    data: safeSlaBarData.map((d) => d.dalam_sla),
                                                },
                                                {
                                                    name: 'Pelanggaran',
                                                    type: 'bar',
                                                    stack: 'total',
                                                    itemStyle: { color: '#ef4444', borderRadius: [4, 4, 0, 0] },
                                                    data: safeSlaBarData.map((d) => d.breach),
                                                },
                                            ],
                                        }}
                                        height={300}
                                    />
                                </CardContent>
                            </Card>
                        )}
                    </section>
                );
            })()}
        </AdminLayout>
    );
}
