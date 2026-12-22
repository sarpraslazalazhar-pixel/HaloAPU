import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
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
    AlertTriangle,
    Camera,
    CheckCircle2,
    Clock,
    Download,
    Eye,
    FileSpreadsheet,
    Search,
    XCircle,
} from 'lucide-react';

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
    status: 'in_progress' | 'completed_on_time' | 'completed_late' | 'missed';
    late_reason: string | null;
    scanned_at: string | null;
    completed_at: string | null;
    duration_seconds: number | null;
    is_offline_submission: boolean;
    synced_at: string | null;
    notes: string | null;
    area: { id: number; name: string; full_name: string; floor_or_building: string | null } | null;
    schedule: { id: number; title: string; start_time: string; deadline_time: string; max_duration_minutes: number | null } | null;
    ob: { id: number; name: string } | null;
    photos_count: number;
    checked_items_count: number | null;
    total_items_count: number | null;
    items?: LogTaskItem[];
    attachments?: LogAttachment[];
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
    filters: {
        date_from: string;
        date_to: string;
        status: string | null;
        area_id: string | number | null;
        ob_admin_id: string | number | null;
        search: string | null;
    };
    areas: { id: number; name: string }[];
    obAdmins: { id: number; name: string }[];
}

const STATUS_META: Record<CleaningLogRow['status'], { label: string; className: string }> = {
    completed_on_time: { label: 'Tepat Waktu', className: 'bg-emerald-100 text-emerald-800 border-emerald-200' },
    completed_late: { label: 'Terlambat', className: 'bg-amber-100 text-amber-800 border-amber-200' },
    in_progress: { label: 'Berjalan', className: 'bg-sky-100 text-sky-800 border-sky-200' },
    missed: { label: 'Terlewat', className: 'bg-rose-100 text-rose-800 border-rose-200' },
};

const LATE_REASON_LABEL = {
    past_deadline: 'Lewat batas waktu',
    exceeded_max_duration: 'Melebihi durasi maks.',
    both: 'Lewat batas waktu & durasi maks.',
} satisfies Record<string, string>;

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

export default function CleaningMonitorIndex({ summary, logs, filters, areas, obAdmins }: Props) {
    const [dateFrom, setDateFrom] = useState(filters.date_from || '');
    const [dateTo, setDateTo] = useState(filters.date_to || '');
    const [status, setStatus] = useState(filters.status || '');
    const [areaId, setAreaId] = useState(filters.area_id ? String(filters.area_id) : '');
    const [obId, setObId] = useState(filters.ob_admin_id ? String(filters.ob_admin_id) : '');
    const [search, setSearch] = useState(filters.search || '');

    const [detailLog, setDetailLog] = useState<CleaningLogRow | null>(null);
    const [previewPhoto, setPreviewPhoto] = useState<LogAttachment | null>(null);
    const [zoom, setZoom] = useState(100);
    const [maxZoom, setMaxZoom] = useState(800);

    const buildParams = () => {
        const params: Record<string, string> = {};

        if (dateFrom) params.date_from = dateFrom;

        if (dateTo) params.date_to = dateTo;

        if (status) params.status = status;

        if (areaId) params.area_id = areaId;

        if (obId) params.ob_admin_id = obId;

        if (search.trim()) params.search = search.trim();

        return params;
    };

    const applyFilters = (e?: React.FormEvent) => {
        e?.preventDefault();
        router.get(route('admin.cleaning.monitor.index'), buildParams(), {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const exportHref = (() => {
        const qs = new URLSearchParams(buildParams()).toString();

        return route('admin.cleaning.monitor.export') + (qs ? `?${qs}` : '');
    })();

    const openPhoto = (att: LogAttachment) => {
        setZoom(100);
        setPreviewPhoto(att);
    };

    const kpiCards = [
        { label: 'Total Log', value: summary.total, icon: FileSpreadsheet, tone: 'text-slate-700 bg-slate-100' },
        { label: 'Tepat Waktu', value: summary.completed_on_time, icon: CheckCircle2, tone: 'text-emerald-700 bg-emerald-100' },
        { label: 'Terlambat', value: summary.completed_late, icon: AlertTriangle, tone: 'text-amber-700 bg-amber-100' },
        { label: 'Berjalan', value: summary.in_progress, icon: Clock, tone: 'text-sky-700 bg-sky-100' },
        { label: 'Terlewat', value: summary.missed, icon: XCircle, tone: 'text-rose-700 bg-rose-100' },
    ];

    return (
        <AdminLayout title="Monitoring Kebersihan OB">
            <Head title="Monitoring Kebersihan OB" />

            <div className="space-y-6 pb-8">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Monitoring Kebersihan OB</h1>
                        <p className="text-sm text-muted-foreground mt-0.5">
                            Pantau kepatuhan jadwal, ketepatan waktu hingga detik, dan foto bukti petugas OB.
                        </p>
                    </div>
                    <a href={exportHref} className="inline-flex">
                        <Button className="gap-2 bg-emerald-600 hover:bg-emerald-700 text-white">
                            <Download className="h-4 w-4" />
                            Export Excel
                        </Button>
                    </a>
                </div>

                {/* KPI Summary */}
                <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                    {kpiCards.map((card) => {
                        const Icon = card.icon;

                        return (
                            <Card key={card.label}>
                                <CardContent className="p-4 flex items-center justify-between">
                                    <div>
                                        <p className="text-xs font-medium text-muted-foreground">{card.label}</p>
                                        <p className="text-2xl font-bold tabular-nums mt-1">{card.value}</p>
                                    </div>
                                    <div className={`h-10 w-10 rounded-xl flex items-center justify-center ${card.tone}`}>
                                        <Icon className="h-5 w-5" />
                                    </div>
                                </CardContent>
                            </Card>
                        );
                    })}
                </div>

                {/* Filters */}
                <Card>
                    <CardContent className="p-4">
                        <form onSubmit={applyFilters} className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
                            <Input type="date" aria-label="Tanggal mulai" value={dateFrom} onChange={(e) => setDateFrom(e.target.value)} />
                            <Input type="date" aria-label="Tanggal akhir" value={dateTo} onChange={(e) => setDateTo(e.target.value)} />
                            <select
                                aria-label="Filter ruangan"
                                value={areaId}
                                onChange={(e) => setAreaId(e.target.value)}
                                className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option value="">Semua Ruangan</option>
                                {areas.map((a) => (
                                    <option key={a.id} value={String(a.id)}>{a.name}</option>
                                ))}
                            </select>
                            <select
                                aria-label="Filter petugas OB"
                                value={obId}
                                onChange={(e) => setObId(e.target.value)}
                                className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option value="">Semua Petugas OB</option>
                                {obAdmins.map((o) => (
                                    <option key={o.id} value={String(o.id)}>{o.name}</option>
                                ))}
                            </select>
                            <select
                                aria-label="Filter status"
                                value={status}
                                onChange={(e) => setStatus(e.target.value)}
                                className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option value="">Semua Status</option>
                                <option value="completed_on_time">Tepat Waktu</option>
                                <option value="completed_late">Terlambat</option>
                                <option value="in_progress">Berjalan</option>
                                <option value="missed">Terlewat</option>
                            </select>
                            <div className="flex gap-2">
                                <div className="relative flex-1">
                                    <Search className="h-4 w-4 text-muted-foreground absolute left-2.5 top-2.5" />
                                    <Input
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        placeholder="Cari..."
                                        className="pl-8"
                                    />
                                </div>
                                <Button type="submit" size="sm" className="h-9">Filter</Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                {/* Table */}
                <Card>
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base font-semibold">Log Pelaksanaan Kebersihan ({logs.length})</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0 overflow-x-auto">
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
                                        <TableCell colSpan={10} className="text-center py-10 text-muted-foreground">
                                            Belum ada log kebersihan pada periode dan filter yang dipilih.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    logs.map((log) => {
                                        const meta = STATUS_META[log.status];

                                        return (
                                            <TableRow key={log.id}>
                                                <TableCell className="font-mono text-xs whitespace-nowrap">{log.scheduled_date}</TableCell>
                                                <TableCell>
                                                    <div className="font-medium">{log.area?.full_name || '-'}</div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {log.schedule?.title || '-'}
                                                        {log.schedule ? ` (${log.schedule.start_time.slice(0, 5)}–${log.schedule.deadline_time.slice(0, 5)})` : ''}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="text-sm">{log.ob?.name || '-'}</TableCell>
                                                <TableCell className="text-center font-mono text-xs tabular-nums whitespace-nowrap">
                                                    {log.scanned_at ? log.scanned_at.slice(11) : '-'}
                                                </TableCell>
                                                <TableCell className="text-center font-mono text-xs tabular-nums whitespace-nowrap">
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
                                                        <Badge variant="outline" className={meta.className}>{meta.label}</Badge>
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
            </div>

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
                            <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 rounded-xl bg-slate-50 border p-3 text-xs">
                                <div>
                                    <p className="text-muted-foreground">Petugas OB</p>
                                    <p className="font-semibold mt-0.5">{detailLog.ob?.name || '-'}</p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground">Scan Masuk</p>
                                    <p className="font-mono font-semibold mt-0.5">{detailLog.scanned_at || '-'}</p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground">Selesai</p>
                                    <p className="font-mono font-semibold mt-0.5">{detailLog.completed_at || '-'}</p>
                                </div>
                                <div>
                                    <p className="text-muted-foreground">Durasi</p>
                                    <p className="font-mono font-semibold mt-0.5">{formatDuration(detailLog.duration_seconds)}</p>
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
                                <h3 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground mb-2">
                                    Checklist Pekerjaan
                                </h3>
                                {detailLog.items && detailLog.items.length > 0 ? (
                                    <div className="space-y-1.5">
                                        {detailLog.items.map((item) => (
                                            <div key={item.cleaning_task_id} className="flex items-center justify-between rounded-lg border px-3 py-2 text-sm">
                                                <div className="flex items-center gap-2">
                                                    {item.is_checked ? (
                                                        <CheckCircle2 className="h-4 w-4 text-emerald-600 shrink-0" />
                                                    ) : (
                                                        <XCircle className="h-4 w-4 text-slate-300 shrink-0" />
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
                                    <h3 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground mb-1">
                                        Catatan Petugas
                                    </h3>
                                    <p className="rounded-lg border bg-slate-50 p-3 text-sm text-slate-700">{detailLog.notes}</p>
                                </div>
                            )}

                            <div>
                                <h3 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground mb-2">
                                    Foto Bukti ({detailLog.attachments?.length ?? 0})
                                </h3>
                                {detailLog.attachments && detailLog.attachments.length > 0 ? (
                                    <div className="grid grid-cols-2 sm:grid-cols-3 gap-3">
                                        {detailLog.attachments.map((att) => (
                                            <button
                                                key={att.id}
                                                type="button"
                                                onClick={() => openPhoto(att)}
                                                className="group relative overflow-hidden rounded-xl border bg-slate-100 aspect-video focus:outline-none focus:ring-2 focus:ring-sky-500"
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
                                ) : (
                                    <p className="text-xs text-muted-foreground">Tidak ada foto bukti yang diunggah.</p>
                                )}
                            </div>
                        </div>
                    )}
                </DialogContent>
            </Dialog>

            {/* Modal Zoom Foto */}
            <Dialog open={Boolean(previewPhoto)} onOpenChange={(open) => !open && setPreviewPhoto(null)}>
                <DialogContent className="sm:max-w-4xl h-[85vh] flex flex-col">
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
                            className="rounded-lg bg-slate-100 border"
                        />
                    )}
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
