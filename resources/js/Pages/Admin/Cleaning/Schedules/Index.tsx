import React, { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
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
import {
    ArrowDown,
    ArrowUp,
    Building2,
    CalendarClock,
    CheckSquare,
    Edit,
    Plus,
    Trash2,
} from 'lucide-react';

interface AreaOption {
    id: number;
    name: string;
    full_name: string;
    code: string | null;
    floor_or_building: string | null;
    is_active: boolean;
}

interface TaskItem {
    id: number;
    name: string;
    category: string | null;
    description: string | null;
    default_photo_required: boolean;
    sort_order: number;
    is_active: boolean;
}

interface ScheduleTaskRef {
    id: number;
    name: string;
    is_active: boolean;
    is_required: boolean;
    sort_order: number;
}

interface ScheduleItem {
    id: number;
    cleaning_area_id: number;
    area_name: string;
    area_floor: string | null;
    title: string;
    frequency: 'daily' | 'weekly' | 'monthly';
    days_of_week: number[];
    days_of_month: number[];
    start_time: string;
    deadline_time: string;
    max_duration_minutes: number | null;
    assigned_admin_id: number | null;
    assigned_admin_name: string | null;
    is_active: boolean;
    notes: string | null;
    tasks: ScheduleTaskRef[];
}

interface ObAdminOption {
    id: number;
    name: string;
    username: string;
}

interface Props {
    schedules: ScheduleItem[];
    areas: AreaOption[];
    tasks: TaskItem[];
    obAdmins: ObAdminOption[];
}

const WEEKDAYS = [
    { value: 1, label: 'Sen' },
    { value: 2, label: 'Sel' },
    { value: 3, label: 'Rab' },
    { value: 4, label: 'Kam' },
    { value: 5, label: 'Jum' },
    { value: 6, label: 'Sab' },
    { value: 7, label: 'Min' },
];

const FREQ_LABEL: Record<ScheduleItem['frequency'], string> = {
    daily: 'Harian',
    weekly: 'Mingguan',
    monthly: 'Bulanan',
};

function formatSchedulePattern(s: ScheduleItem): string {
    if (s.frequency === 'weekly') {
        const names = s.days_of_week
            .map((d) => WEEKDAYS.find((w) => w.value === d)?.label ?? String(d))
            .join(', ');

        return `Mingguan (${names || '-'})`;
    }

    if (s.frequency === 'monthly') {
        return `Bulanan (Tgl ${s.days_of_month.join(', ') || '-'})`;
    }

    return 'Setiap Hari';
}

export default function CleaningSchedulesIndex({ schedules, areas, tasks, obAdmins }: Props) {
    const [scheduleModalOpen, setScheduleModalOpen] = useState(false);
    const [editingSchedule, setEditingSchedule] = useState<ScheduleItem | null>(null);
    const [taskModalOpen, setTaskModalOpen] = useState(false);
    const [editingTask, setEditingTask] = useState<TaskItem | null>(null);

    const scheduleForm = useForm<{
        cleaning_area_id: string;
        title: string;
        frequency: 'daily' | 'weekly' | 'monthly';
        days_of_week: number[];
        days_of_month: number[];
        start_time: string;
        deadline_time: string;
        max_duration_minutes: string;
        assigned_admin_id: string;
        is_active: boolean;
        notes: string;
        tasks: { cleaning_task_id: number; is_required: boolean }[];
    }>({
        cleaning_area_id: '',
        title: '',
        frequency: 'daily',
        days_of_week: [1, 2, 3, 4, 5],
        days_of_month: [1],
        start_time: '06:00',
        deadline_time: '09:00',
        max_duration_minutes: '',
        assigned_admin_id: '',
        is_active: true,
        notes: '',
        tasks: [],
    });

    const taskForm = useForm({
        name: '',
        category: '',
        description: '',
        default_photo_required: false,
        sort_order: '',
        is_active: true,
    });

    const activeTasks = tasks.filter((t) => t.is_active);

    const openCreateSchedule = () => {
        setEditingSchedule(null);
        scheduleForm.clearErrors();
        scheduleForm.setData({
            cleaning_area_id: areas[0] ? String(areas[0].id) : '',
            title: '',
            frequency: 'daily',
            days_of_week: [1, 2, 3, 4, 5],
            days_of_month: [1],
            start_time: '06:00',
            deadline_time: '09:00',
            max_duration_minutes: '',
            assigned_admin_id: '',
            is_active: true,
            notes: '',
            tasks: [],
        });
        setScheduleModalOpen(true);
    };

    const openEditSchedule = (schedule: ScheduleItem) => {
        setEditingSchedule(schedule);
        scheduleForm.clearErrors();
        scheduleForm.setData({
            cleaning_area_id: String(schedule.cleaning_area_id),
            title: schedule.title,
            frequency: schedule.frequency,
            days_of_week: schedule.days_of_week.length > 0 ? schedule.days_of_week : [1, 2, 3, 4, 5],
            days_of_month: schedule.days_of_month.length > 0 ? schedule.days_of_month : [1],
            start_time: schedule.start_time,
            deadline_time: schedule.deadline_time,
            max_duration_minutes: schedule.max_duration_minutes ? String(schedule.max_duration_minutes) : '',
            assigned_admin_id: schedule.assigned_admin_id ? String(schedule.assigned_admin_id) : '',
            is_active: schedule.is_active,
            notes: schedule.notes ?? '',
            tasks: schedule.tasks.map((t) => ({
                cleaning_task_id: t.id,
                is_required: t.is_required,
            })),
        });
        setScheduleModalOpen(true);
    };

    const toggleWeekDay = (day: number) => {
        const exists = scheduleForm.data.days_of_week.includes(day);

        const next = exists
            ? scheduleForm.data.days_of_week.filter((d) => d !== day)
            : [...scheduleForm.data.days_of_week, day].sort((a, b) => a - b);

        scheduleForm.setData('days_of_week', next);
    };

    const toggleMonthDay = (day: number) => {
        const exists = scheduleForm.data.days_of_month.includes(day);

        const next = exists
            ? scheduleForm.data.days_of_month.filter((d) => d !== day)
            : [...scheduleForm.data.days_of_month, day].sort((a, b) => a - b);

        scheduleForm.setData('days_of_month', next);
    };

    const toggleScheduleTask = (taskId: number, checked: boolean) => {
        if (checked) {
            if (!scheduleForm.data.tasks.some((t) => t.cleaning_task_id === taskId)) {
                scheduleForm.setData('tasks', [
                    ...scheduleForm.data.tasks,
                    { cleaning_task_id: taskId, is_required: true },
                ]);
            }
        } else {
            scheduleForm.setData(
                'tasks',
                scheduleForm.data.tasks.filter((t) => t.cleaning_task_id !== taskId)
            );
        }
    };

    const moveSelectedTask = (index: number, delta: -1 | 1) => {
        const target = index + delta;

        if (target < 0 || target >= scheduleForm.data.tasks.length) return;
        const copy = [...scheduleForm.data.tasks];
        const [item] = copy.splice(index, 1);

        copy.splice(target, 0, item);
        scheduleForm.setData('tasks', copy);
    };

    const submitSchedule = (e: React.FormEvent) => {
        e.preventDefault();

        const payload = {
            ...scheduleForm.data,
            cleaning_area_id: Number(scheduleForm.data.cleaning_area_id),
            days_of_week: scheduleForm.data.frequency === 'weekly' ? scheduleForm.data.days_of_week : null,
            days_of_month: scheduleForm.data.frequency === 'monthly' ? scheduleForm.data.days_of_month : null,
            max_duration_minutes: scheduleForm.data.max_duration_minutes
                ? Number(scheduleForm.data.max_duration_minutes)
                : null,
            assigned_admin_id: scheduleForm.data.assigned_admin_id
                ? Number(scheduleForm.data.assigned_admin_id)
                : null,
        };

        const options = {
            preserveScroll: true,
            onSuccess: () => setScheduleModalOpen(false),
            onError: (errs: Record<string, string>) => {
                for (const key of Object.keys(scheduleForm.data)) {
                    if (errs[key]) {
                        // SAFETY: key comes directly from Object.keys(scheduleForm.data).
                        scheduleForm.setError(key as keyof typeof scheduleForm.data, String(errs[key]));
                    }
                }
            },
        };

        if (editingSchedule) {
            router.put(route('admin.cleaning.schedules.update', editingSchedule.id), payload, options);
        } else {
            router.post(route('admin.cleaning.schedules.store'), payload, options);
        }
    };

    const openCreateTask = () => {
        setEditingTask(null);
        taskForm.clearErrors();
        taskForm.setData({
            name: '',
            category: '',
            description: '',
            default_photo_required: false,
            sort_order: '',
            is_active: true,
        });
        setTaskModalOpen(true);
    };

    const openEditTask = (task: TaskItem) => {
        setEditingTask(task);
        taskForm.clearErrors();
        taskForm.setData({
            name: task.name,
            category: task.category ?? '',
            description: task.description ?? '',
            default_photo_required: task.default_photo_required,
            sort_order: task.sort_order > 0 ? String(task.sort_order) : '',
            is_active: task.is_active,
        });
        setTaskModalOpen(true);
    };

    const submitTask = (e: React.FormEvent) => {
        e.preventDefault();

        const payload = {
            ...taskForm.data,
            sort_order: taskForm.data.sort_order.trim() === '' ? 0 : Number(taskForm.data.sort_order),
        };

        const options = {
            preserveScroll: true,
            onSuccess: () => setTaskModalOpen(false),
            onError: (errs: Record<string, string>) => {
                for (const key of Object.keys(taskForm.data)) {
                    if (errs[key]) {
                        // SAFETY: key comes directly from Object.keys(taskForm.data).
                        taskForm.setError(key as keyof typeof taskForm.data, String(errs[key]));
                    }
                }
            },
        };

        if (editingTask) {
            router.put(route('admin.cleaning.tasks.update', editingTask.id), payload, options);
        } else {
            router.post(route('admin.cleaning.tasks.store'), payload, options);
        }
    };

    const taskNameById = new Map(tasks.map((t) => [t.id, t.name]));

    return (
        <AdminLayout title="Tugas & Jadwal Kebersihan OB">
            <Head title="Tugas & Jadwal Kebersihan OB" />

            <div className="space-y-6 pb-8">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Tugas & Jadwal Kebersihan OB</h1>
                        <p className="text-sm text-muted-foreground mt-0.5">
                            Atur master checklist pekerjaan dan jadwal fleksibel (harian, mingguan, bulanan) beserta batas waktu per ruangan.
                        </p>
                    </div>
                    <Link href={route('admin.cleaning.areas.index')}>
                        <Button variant="outline" size="sm" className="gap-1.5">
                            <Building2 className="h-4 w-4" />
                            Kelola Area & Tugas
                        </Button>
                    </Link>
                </div>

                <Tabs defaultValue="schedules" className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <TabsList>
                            <TabsTrigger value="schedules" className="gap-1.5">
                                <CalendarClock className="h-4 w-4" />
                                Jadwal Kebersihan ({schedules.length})
                            </TabsTrigger>
                            <TabsTrigger value="tasks" className="gap-1.5">
                                <CheckSquare className="h-4 w-4" />
                                Master Tugas ({tasks.length})
                            </TabsTrigger>
                        </TabsList>
                    </div>

                    <TabsContent value="schedules">
                        <Card>
                            <CardHeader className="flex flex-row items-center justify-between pb-3">
                                <CardTitle className="text-base font-semibold">Daftar Jadwal Aktif & Nonaktif</CardTitle>
                                <Button onClick={openCreateSchedule} size="sm" className="gap-1.5 bg-sky-600 hover:bg-sky-700 text-white">
                                    <Plus className="h-4 w-4" />
                                    Tambah Jadwal
                                </Button>
                            </CardHeader>
                            <CardContent className="p-0 overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Ruangan / Sub-Area</TableHead>
                                            <TableHead>Jadwal</TableHead>
                                            <TableHead>Frekuensi</TableHead>
                                            <TableHead className="text-center">Jendela Waktu</TableHead>
                                            <TableHead className="text-center">Durasi Maks.</TableHead>
                                            <TableHead>Tugas</TableHead>
                                            <TableHead>Petugas</TableHead>
                                            <TableHead className="text-center">Aktif</TableHead>
                                            <TableHead className="text-right">Aksi</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {schedules.length === 0 ? (
                                            <TableRow>
                                                <TableCell colSpan={9} className="text-center py-10 text-muted-foreground">
                                                    Belum ada jadwal kebersihan. Tambahkan jadwal baru untuk mulai memantau ruangan.
                                                </TableCell>
                                            </TableRow>
                                        ) : (
                                            schedules.map((s) => (
                                                <TableRow key={s.id}>
                                                    <TableCell>
                                                        <div className="font-medium">{s.area_name}</div>
                                                        {s.area_floor && (
                                                            <div className="text-xs text-muted-foreground">{s.area_floor}</div>
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="font-medium">{s.title}</TableCell>
                                                    <TableCell>
                                                        <Badge variant="outline">{FREQ_LABEL[s.frequency]}</Badge>
                                                        <p className="text-xs text-muted-foreground mt-1">{formatSchedulePattern(s)}</p>
                                                    </TableCell>
                                                    <TableCell className="text-center font-mono text-xs tabular-nums whitespace-nowrap">
                                                        {s.start_time} – {s.deadline_time}
                                                    </TableCell>
                                                    <TableCell className="text-center text-sm tabular-nums">
                                                        {s.max_duration_minutes ? `${s.max_duration_minutes} mnt` : '-'}
                                                    </TableCell>
                                                    <TableCell>
                                                        <span className="text-xs font-medium">{s.tasks.length} tugas</span>
                                                        <p className="text-[11px] text-muted-foreground line-clamp-1 max-w-xs">
                                                            {s.tasks.map((t) => t.name).join(', ')}
                                                        </p>
                                                    </TableCell>
                                                    <TableCell className="text-sm text-muted-foreground">
                                                        {s.assigned_admin_name || 'Semua OB'}
                                                    </TableCell>
                                                    <TableCell className="text-center">
                                                        <Switch
                                                            checked={s.is_active}
                                                            onCheckedChange={() =>
                                                                router.patch(route('admin.cleaning.schedules.toggle', s.id), {}, { preserveScroll: true })
                                                            }
                                                            aria-label={`Aktifkan jadwal ${s.title}`}
                                                        />
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        <div className="inline-flex items-center gap-1">
                                                            <Button variant="ghost" size="icon" title="Edit Jadwal" onClick={() => openEditSchedule(s)}>
                                                                <Edit className="h-4 w-4 text-slate-600" />
                                                            </Button>
                                                            <Button
                                                                variant="ghost"
                                                                size="icon"
                                                                title="Hapus Jadwal"
                                                                onClick={() => {
                                                                    if (window.confirm(`Hapus jadwal "${s.title}"?`)) {
                                                                        router.delete(route('admin.cleaning.schedules.destroy', s.id), { preserveScroll: true });
                                                                    }
                                                                }}
                                                            >
                                                                <Trash2 className="h-4 w-4 text-rose-600" />
                                                            </Button>
                                                        </div>
                                                    </TableCell>
                                                </TableRow>
                                            ))
                                        )}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </TabsContent>

                    <TabsContent value="tasks">
                        <Card>
                            <CardHeader className="flex flex-row items-center justify-between pb-3">
                                <CardTitle className="text-base font-semibold">Master Checklist Pekerjaan</CardTitle>
                                <Button onClick={openCreateTask} size="sm" className="gap-1.5 bg-sky-600 hover:bg-sky-700 text-white">
                                    <Plus className="h-4 w-4" />
                                    Tambah Tugas
                                </Button>
                            </CardHeader>
                            <CardContent className="p-0 overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Nama Tugas</TableHead>
                                            <TableHead>Kategori</TableHead>
                                            <TableHead>Keterangan</TableHead>
                                            <TableHead className="text-center">Saran Foto</TableHead>
                                            <TableHead className="text-center">Status</TableHead>
                                            <TableHead className="text-right">Aksi</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {tasks.length === 0 ? (
                                            <TableRow>
                                                <TableCell colSpan={6} className="text-center py-10 text-muted-foreground">
                                                    Belum ada master tugas. Contoh: Menyapu, Mengepel, Buang Sampah, Lap Kaca.
                                                </TableCell>
                                            </TableRow>
                                        ) : (
                                            tasks.map((t) => (
                                                <TableRow key={t.id}>
                                                    <TableCell className="font-medium">{t.name}</TableCell>
                                                    <TableCell className="text-sm text-muted-foreground">{t.category || '-'}</TableCell>
                                                    <TableCell className="text-sm text-muted-foreground max-w-md">{t.description || '-'}</TableCell>
                                                    <TableCell className="text-center">
                                                        {t.default_photo_required ? (
                                                            <Badge variant="outline" className="border-amber-300 text-amber-700">Disarankan</Badge>
                                                        ) : (
                                                            <span className="text-xs text-muted-foreground">Opsional</span>
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="text-center">
                                                        <Badge variant={t.is_active ? 'default' : 'secondary'} className={t.is_active ? 'bg-emerald-600 text-white' : ''}>
                                                            {t.is_active ? 'Aktif' : 'Nonaktif'}
                                                        </Badge>
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        <div className="inline-flex items-center gap-1">
                                                            <Button variant="ghost" size="icon" title="Edit Tugas" onClick={() => openEditTask(t)}>
                                                                <Edit className="h-4 w-4 text-slate-600" />
                                                            </Button>
                                                            <Button
                                                                variant="ghost"
                                                                size="icon"
                                                                title="Hapus Tugas"
                                                                onClick={() => {
                                                                    if (window.confirm(`Hapus master tugas "${t.name}"?`)) {
                                                                        router.delete(route('admin.cleaning.tasks.destroy', t.id), { preserveScroll: true });
                                                                    }
                                                                }}
                                                            >
                                                                <Trash2 className="h-4 w-4 text-rose-600" />
                                                            </Button>
                                                        </div>
                                                    </TableCell>
                                                </TableRow>
                                            ))
                                        )}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </TabsContent>
                </Tabs>
            </div>

            {/* Modal Jadwal */}
            <Dialog open={scheduleModalOpen} onOpenChange={setScheduleModalOpen}>
                <DialogContent className="sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{editingSchedule ? 'Edit Jadwal Kebersihan' : 'Tambah Jadwal Kebersihan'}</DialogTitle>
                        <DialogDescription>
                            Jumlah maksimal foto bukti OB otomatis sama dengan jumlah tugas pada jadwal ini (0 foto tetap diizinkan).
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitSchedule} className="space-y-4">
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="sched-area">Ruangan / Sub-Area *</Label>
                                <select
                                    id="sched-area"
                                    value={scheduleForm.data.cleaning_area_id}
                                    onChange={(e) => scheduleForm.setData('cleaning_area_id', e.target.value)}
                                    className="w-full h-9 rounded-md border border-input bg-background px-3 text-sm"
                                    required
                                >
                                    <option value="">Pilih ruangan...</option>
                                    {areas.map((a) => (
                                        <option key={a.id} value={String(a.id)}>
                                            {a.full_name}{a.floor_or_building ? ` (${a.floor_or_building})` : ''}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="sched-title">Label / Nama Jadwal *</Label>
                                <Input
                                    id="sched-title"
                                    value={scheduleForm.data.title}
                                    onChange={(e) => scheduleForm.setData('title', e.target.value)}
                                    placeholder="Contoh: Pembersihan Pagi"
                                    required
                                />
                            </div>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-4 gap-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="sched-freq">Frekuensi *</Label>
                                <select
                                    id="sched-freq"
                                    value={scheduleForm.data.frequency}
                                    onChange={(e) => {
                                        const val = e.target.value;

                                        if (val === 'daily' || val === 'weekly' || val === 'monthly') {
                                            scheduleForm.setData('frequency', val);
                                        }
                                    }}
                                    className="w-full h-9 rounded-md border border-input bg-background px-3 text-sm"
                                >
                                    <option value="daily">Harian</option>
                                    <option value="weekly">Mingguan</option>
                                    <option value="monthly">Bulanan</option>
                                </select>
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="sched-start">Jam Mulai *</Label>
                                <Input
                                    id="sched-start"
                                    type="time"
                                    value={scheduleForm.data.start_time}
                                    onChange={(e) => scheduleForm.setData('start_time', e.target.value)}
                                    required
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="sched-deadline">Batas Waktu *</Label>
                                <Input
                                    id="sched-deadline"
                                    type="time"
                                    value={scheduleForm.data.deadline_time}
                                    onChange={(e) => scheduleForm.setData('deadline_time', e.target.value)}
                                    required
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="sched-max">Durasi Maks. (mnt)</Label>
                                <Input
                                    id="sched-max"
                                    type="number"
                                    min={1}
                                    max={1440}
                                    placeholder="Opsional"
                                    value={scheduleForm.data.max_duration_minutes}
                                    onChange={(e) => scheduleForm.setData('max_duration_minutes', e.target.value)}
                                />
                            </div>
                        </div>

                        {scheduleForm.data.frequency === 'weekly' && (
                            <div className="space-y-1.5">
                                <Label>Hari Aktif *</Label>
                                <div className="flex flex-wrap gap-2">
                                    {WEEKDAYS.map((day) => {
                                        const active = scheduleForm.data.days_of_week.includes(day.value);

                                        return (
                                            <button
                                                key={day.value}
                                                type="button"
                                                onClick={() => toggleWeekDay(day.value)}
                                                className={`rounded-lg border px-3 py-1.5 text-xs font-medium transition ${
                                                    active
                                                        ? 'border-sky-600 bg-sky-50 text-sky-700'
                                                        : 'border-input bg-background text-muted-foreground hover:bg-muted'
                                                }`}
                                            >
                                                {day.label}
                                            </button>
                                        );
                                    })}
                                </div>
                                {scheduleForm.errors.days_of_week && (
                                    <p className="text-xs text-rose-600">{scheduleForm.errors.days_of_week}</p>
                                )}
                            </div>
                        )}

                        {scheduleForm.data.frequency === 'monthly' && (
                            <div className="space-y-1.5">
                                <Label>Tanggal Aktif (1–31) *</Label>
                                <div className="grid grid-cols-7 sm:grid-cols-11 gap-1.5">
                                    {Array.from({ length: 31 }, (_, i) => i + 1).map((day) => {
                                        const active = scheduleForm.data.days_of_month.includes(day);

                                        return (
                                            <button
                                                key={day}
                                                type="button"
                                                onClick={() => toggleMonthDay(day)}
                                                className={`rounded-md border py-1 text-xs font-medium tabular-nums transition ${
                                                    active
                                                        ? 'border-sky-600 bg-sky-50 text-sky-700'
                                                        : 'border-input bg-background text-muted-foreground hover:bg-muted'
                                                }`}
                                            >
                                                {day}
                                            </button>
                                        );
                                    })}
                                </div>
                                {scheduleForm.errors.days_of_month && (
                                    <p className="text-xs text-rose-600">{scheduleForm.errors.days_of_month}</p>
                                )}
                            </div>
                        )}

                        <div className="space-y-1.5">
                            <Label htmlFor="sched-ob">Petugas OB Tertentu (opsional)</Label>
                            <select
                                id="sched-ob"
                                value={scheduleForm.data.assigned_admin_id}
                                onChange={(e) => scheduleForm.setData('assigned_admin_id', e.target.value)}
                                className="w-full h-9 rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option value="">Semua petugas OB</option>
                                {obAdmins.map((ob) => (
                                    <option key={ob.id} value={String(ob.id)}>{ob.name} ({ob.username})</option>
                                ))}
                            </select>
                        </div>

                        <div className="space-y-2">
                            <Label>Pilih Tugas Checklist ({scheduleForm.data.tasks.length} dipilih) *</Label>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-44 overflow-y-auto rounded-lg border p-3">
                                {activeTasks.length === 0 ? (
                                    <p className="text-xs text-muted-foreground col-span-2">
                                        Tambahkan master tugas terlebih dahulu di tab Master Tugas.
                                    </p>
                                ) : (
                                    activeTasks.map((t) => {
                                        const checked = scheduleForm.data.tasks.some((item) => item.cleaning_task_id === t.id);

                                        return (
                                            <label key={t.id} className="flex items-center gap-2 text-sm cursor-pointer">
                                                <Checkbox
                                                    checked={checked}
                                                    onCheckedChange={(v) => toggleScheduleTask(t.id, Boolean(v))}
                                                />
                                                <span className="truncate">{t.name}</span>
                                            </label>
                                        );
                                    })
                                )}
                            </div>

                            {scheduleForm.data.tasks.length > 0 && (
                                <div className="space-y-1.5 rounded-lg bg-slate-50 border p-2.5">
                                    <p className="text-[11px] font-medium text-muted-foreground uppercase tracking-wider">
                                        Urutan Checklist di Mobile
                                    </p>
                                    {scheduleForm.data.tasks.map((item, idx) => (
                                        <div key={item.cleaning_task_id} className="flex items-center justify-between gap-2 rounded-md bg-white border px-2.5 py-1.5 text-xs">
                                            <span className="font-medium">
                                                {idx + 1}. {taskNameById.get(item.cleaning_task_id) ?? `Tugas #${item.cleaning_task_id}`}
                                            </span>
                                            <div className="flex items-center gap-1">
                                                <Button type="button" variant="ghost" size="icon-sm" disabled={idx === 0} onClick={() => moveSelectedTask(idx, -1)}>
                                                    <ArrowUp className="h-3.5 w-3.5" />
                                                </Button>
                                                <Button type="button" variant="ghost" size="icon-sm" disabled={idx === scheduleForm.data.tasks.length - 1} onClick={() => moveSelectedTask(idx, 1)}>
                                                    <ArrowDown className="h-3.5 w-3.5" />
                                                </Button>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                            {scheduleForm.errors.tasks && (
                                <p className="text-xs text-rose-600">{scheduleForm.errors.tasks}</p>
                            )}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="sched-notes">Catatan Jadwal</Label>
                            <Textarea
                                id="sched-notes"
                                rows={2}
                                value={scheduleForm.data.notes}
                                onChange={(e) => scheduleForm.setData('notes', e.target.value)}
                                placeholder="Catatan khusus pelaksanaan jika ada."
                            />
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setScheduleModalOpen(false)}>Batal</Button>
                            <Button type="submit" className="bg-sky-600 hover:bg-sky-700 text-white">
                                {editingSchedule ? 'Simpan Jadwal' : 'Buat Jadwal'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Modal Master Tugas */}
            <Dialog open={taskModalOpen} onOpenChange={setTaskModalOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{editingTask ? 'Edit Master Tugas' : 'Tambah Master Tugas'}</DialogTitle>
                        <DialogDescription>
                            Tugas ini dapat dipasang ke satu atau banyak jadwal ruangan.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitTask} className="space-y-4">
                        <div className="space-y-1.5">
                            <Label htmlFor="task-name">Nama Tugas *</Label>
                            <Input
                                id="task-name"
                                value={taskForm.data.name}
                                onChange={(e) => taskForm.setData('name', e.target.value)}
                                placeholder="Contoh: Mengepel Lantai"
                                required
                            />
                            {taskForm.errors.name && <p className="text-xs text-rose-600">{taskForm.errors.name}</p>}
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="task-cat">Kategori</Label>
                                <Input
                                    id="task-cat"
                                    value={taskForm.data.category}
                                    onChange={(e) => taskForm.setData('category', e.target.value)}
                                    placeholder="Lantai / Kaca / Toilet"
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="task-sort">Urutan</Label>
                                <Input
                                    id="task-sort"
                                    type="number"
                                    min={0}
                                    placeholder="0"
                                    value={taskForm.data.sort_order}
                                    onChange={(e) => taskForm.setData('sort_order', e.target.value)}
                                />
                            </div>
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="task-desc">Deskripsi Singkat</Label>
                            <Textarea
                                id="task-desc"
                                rows={2}
                                value={taskForm.data.description}
                                onChange={(e) => taskForm.setData('description', e.target.value)}
                            />
                        </div>
                        <div className="flex items-center justify-between rounded-lg border p-3">
                            <div>
                                <Label htmlFor="task-photo-hint" className="text-sm font-medium">Saran Foto Bukti</Label>
                                <p className="text-xs text-muted-foreground">Hanya penanda di UI; OB tetap boleh submit 0 foto.</p>
                            </div>
                            <Switch
                                id="task-photo-hint"
                                checked={taskForm.data.default_photo_required}
                                onCheckedChange={(v) => taskForm.setData('default_photo_required', v)}
                            />
                        </div>
                        <div className="flex items-center justify-between rounded-lg border p-3">
                            <Label htmlFor="task-active" className="text-sm font-medium">Status Aktif</Label>
                            <Switch
                                id="task-active"
                                checked={taskForm.data.is_active}
                                onCheckedChange={(v) => taskForm.setData('is_active', v)}
                            />
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setTaskModalOpen(false)}>Batal</Button>
                            <Button type="submit" className="bg-sky-600 hover:bg-sky-700 text-white">
                                {editingTask ? 'Simpan Perubahan' : 'Tambah Tugas'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
