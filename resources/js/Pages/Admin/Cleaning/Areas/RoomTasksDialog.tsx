import React, { useEffect, useRef, useState } from 'react';
import axios from 'axios';
import { router } from '@inertiajs/react';
import toast from 'react-hot-toast';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import {
    ArrowDown,
    ArrowUp,
    Loader2,
    Plus,
    Trash2,
    X,
} from 'lucide-react';

export interface ScheduleTaskRef {
    id: number;
    name: string;
    is_active: boolean;
    is_required: boolean;
    sort_order: number;
}

export interface AreaSchedule {
    id: number;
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

export interface AreaItem {
    id: number;
    parent_id: number | null;
    parent_name: string | null;
    qr_token: string;
    code: string | null;
    name: string;
    full_name: string;
    floor_or_building: string | null;
    description: string | null;
    sort_order: number;
    is_active: boolean;
    schedules_count: number;
    children_count: number;
    schedules: AreaSchedule[];
}

export interface TaskOption {
    id: number;
    name: string;
    category: string | null;
    default_photo_required: boolean;
    is_active: boolean;
}

export interface ObAdminOption {
    id: number;
    name: string;
    username: string;
}

interface Props {
    open: boolean;
    area: AreaItem | null;
    initialScheduleId?: number | null;
    masterTasks: TaskOption[];
    obAdmins: ObAdminOption[];
    onOpenChange: (open: boolean) => void;
    onTaskCreated: (task: TaskOption) => void;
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

const TASK_SUGGESTIONS = [
    'Menyapu',
    'Mengepel',
    'Buang Sampah',
    'Lap Meja & Kursi',
    'Lap Kaca',
    'Bersihkan Wastafel',
    'Bersihkan Toilet',
    'Isi Ulang Sabun & Tisu',
    'Vacuum Karpet',
    'Siram Tanaman',
];

function isValidFrequency(value: string): value is 'daily' | 'weekly' | 'monthly' {
    return value === 'daily' || value === 'weekly' || value === 'monthly';
}

export default function RoomTasksDialog({
    open,
    area,
    initialScheduleId = null,
    masterTasks,
    obAdmins,
    onOpenChange,
    onTaskCreated,
}: Props) {
    const [selectedScheduleId, setSelectedScheduleId] = useState<number | 'new'>('new');
    const [title, setTitle] = useState('Pembersihan Pagi');
    const [frequency, setFrequency] = useState<'daily' | 'weekly' | 'monthly'>('daily');
    const [daysOfWeek, setDaysOfWeek] = useState<number[]>([1, 2, 3, 4, 5]);
    const [daysOfMonth, setDaysOfMonth] = useState<number[]>([1]);
    const [startTime, setStartTime] = useState('06:00');
    const [deadlineTime, setDeadlineTime] = useState('09:00');
    const [maxDuration, setMaxDuration] = useState('');
    const [assignedAdminId, setAssignedAdminId] = useState('');
    const [isActive, setIsActive] = useState(true);
    const [notes, setNotes] = useState('');
    const [selectedTasks, setSelectedTasks] = useState<{ cleaning_task_id: number; is_required: boolean }[]>([]);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    const [newTaskName, setNewTaskName] = useState('');
    const [addingTask, setAddingTask] = useState(false);
    const newTaskInputRef = useRef<HTMLInputElement | null>(null);

    const hydrateSchedule = (schedule: AreaSchedule | null) => {
        setErrors({});

        if (!schedule) {
            setSelectedScheduleId('new');
            setTitle('Pembersihan Pagi');
            setFrequency('daily');
            setDaysOfWeek([1, 2, 3, 4, 5]);
            setDaysOfMonth([1]);
            setStartTime('06:00');
            setDeadlineTime('09:00');
            setMaxDuration('');
            setAssignedAdminId('');
            setIsActive(true);
            setNotes('');
            setSelectedTasks([]);

            return;
        }

        setSelectedScheduleId(schedule.id);
        setTitle(schedule.title);
        setFrequency(schedule.frequency);
        setDaysOfWeek(schedule.days_of_week.length > 0 ? schedule.days_of_week : [1, 2, 3, 4, 5]);
        setDaysOfMonth(schedule.days_of_month.length > 0 ? schedule.days_of_month : [1]);
        setStartTime(schedule.start_time);
        setDeadlineTime(schedule.deadline_time);
        setMaxDuration(schedule.max_duration_minutes ? String(schedule.max_duration_minutes) : '');
        setAssignedAdminId(schedule.assigned_admin_id ? String(schedule.assigned_admin_id) : '');
        setIsActive(schedule.is_active);
        setNotes(schedule.notes ?? '');
        setSelectedTasks(
            schedule.tasks
                .filter((t) => t.is_active)
                .map((t) => ({ cleaning_task_id: t.id, is_required: t.is_required }))
        );
    };

    useEffect(() => {
        if (!open || !area) return;

        const target = initialScheduleId
            ? area.schedules.find((s) => s.id === initialScheduleId) ?? null
            : area.schedules[0] ?? null;

        hydrateSchedule(target);
        setNewTaskName('');
    }, [open, area?.id, initialScheduleId]);

    if (!area) return null;

    const activeMasterTasks = masterTasks.filter((t) => t.is_active);
    const taskNameById = new Map(masterTasks.map((t) => [t.id, t.name]));
    const selectedTaskIds = new Set(selectedTasks.map((t) => t.cleaning_task_id));

    const toggleTask = (taskId: number, checked: boolean) => {
        if (checked) {
            if (!selectedTaskIds.has(taskId)) {
                setSelectedTasks((prev) => [...prev, { cleaning_task_id: taskId, is_required: true }]);
            }
        } else {
            setSelectedTasks((prev) => prev.filter((item) => item.cleaning_task_id !== taskId));
        }
    };

    const moveTask = (index: number, delta: -1 | 1) => {
        const target = index + delta;

        if (target < 0 || target >= selectedTasks.length) return;

        const copy = [...selectedTasks];
        const [moved] = copy.splice(index, 1);

        copy.splice(target, 0, moved);
        setSelectedTasks(copy);
    };

    const addTaskByName = async (rawName: string) => {
        const clean = rawName.trim();

        if (!clean || addingTask) return;

        const existingLocal = masterTasks.find(
            (t) => t.name.trim().toLowerCase() === clean.toLowerCase() && t.is_active
        );

        if (existingLocal) {
            toggleTask(existingLocal.id, true);
            setNewTaskName('');

            return;
        }

        setAddingTask(true);

        try {
            const response = await axios.post<{ task: TaskOption }>(
                route('admin.cleaning.tasks.quick'),
                { name: clean }
            );

            const created = response.data.task;

            onTaskCreated(created);
            setSelectedTasks((prev) =>
                prev.some((item) => item.cleaning_task_id === created.id)
                    ? prev
                    : [...prev, { cleaning_task_id: created.id, is_required: true }]
            );
            setNewTaskName('');
            setErrors((prev) => {
                const next = { ...prev };

                delete next.tasks;

                return next;
            });
            newTaskInputRef.current?.focus();
        } catch {
            toast.error('Gagal menambahkan tugas baru. Silakan coba lagi.');
        } finally {
            setAddingTask(false);
        }
    };

    const toggleWeekDay = (day: number) => {
        setDaysOfWeek((prev) =>
            prev.includes(day) ? prev.filter((d) => d !== day) : [...prev, day].sort((a, b) => a - b)
        );
    };

    const toggleMonthDay = (day: number) => {
        setDaysOfMonth((prev) =>
            prev.includes(day) ? prev.filter((d) => d !== day) : [...prev, day].sort((a, b) => a - b)
        );
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        if (selectedTasks.length === 0) {
            setErrors({ tasks: 'Pilih atau tambahkan minimal 1 tugas yang harus dikerjakan OB.' });

            return;
        }

        setSaving(true);
        setErrors({});

        const payload = {
            cleaning_area_id: area.id,
            title: title.trim() || 'Pembersihan Pagi',
            frequency,
            days_of_week: frequency === 'weekly' ? daysOfWeek : null,
            days_of_month: frequency === 'monthly' ? daysOfMonth : null,
            start_time: startTime,
            deadline_time: deadlineTime,
            max_duration_minutes: maxDuration.trim() ? Number(maxDuration) : null,
            assigned_admin_id: assignedAdminId ? Number(assignedAdminId) : null,
            is_active: isActive,
            notes: notes.trim() || null,
            tasks: selectedTasks,
        };

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setSaving(false);
                onOpenChange(false);
            },
            onError: (errs: Record<string, string>) => {
                setSaving(false);
                setErrors(errs);
            },
        };

        if (selectedScheduleId === 'new') {
            router.post(route('admin.cleaning.schedules.store'), payload, options);
        } else {
            router.put(route('admin.cleaning.schedules.update', selectedScheduleId), payload, options);
        }
    };

    const handleDeleteSchedule = () => {
        if (selectedScheduleId === 'new') return;

        if (!window.confirm(`Hapus jadwal "${title}" pada ${area.name}?`)) return;

        router.delete(route('admin.cleaning.schedules.destroy', selectedScheduleId), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    const locationPath = [area.floor_or_building, area.parent_name, area.name]
        .filter((part): part is string => Boolean(part && part.trim()))
        .join(' › ');

    const unusedSuggestions = TASK_SUGGESTIONS.filter((label) => {
        const match = masterTasks.find((t) => t.name.trim().toLowerCase() === label.toLowerCase());

        return !match || !selectedTaskIds.has(match.id);
    });

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Atur Tugas: {area.name}</DialogTitle>
                    <DialogDescription>{locationPath}</DialogDescription>
                </DialogHeader>

                {area.schedules.length > 0 && (
                    <div className="flex flex-wrap items-center gap-1.5 border-b pb-3">
                        {area.schedules.map((sched) => {
                            const active = selectedScheduleId === sched.id;

                            return (
                                <button
                                    key={sched.id}
                                    type="button"
                                    onClick={() => hydrateSchedule(sched)}
                                    className={`rounded-lg border px-2.5 py-1 text-xs font-medium transition ${
                                        active
                                            ? 'border-sky-600 bg-sky-50 text-sky-700'
                                            : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'
                                    }`}
                                >
                                    {sched.title} ({sched.start_time}–{sched.deadline_time})
                                </button>
                            );
                        })}
                        <button
                            type="button"
                            onClick={() => hydrateSchedule(null)}
                            className={`inline-flex items-center gap-1 rounded-lg border px-2.5 py-1 text-xs font-medium transition ${
                                selectedScheduleId === 'new'
                                    ? 'border-sky-600 bg-sky-50 text-sky-700'
                                    : 'border-dashed border-slate-300 text-slate-600 hover:bg-slate-50'
                            }`}
                        >
                            <Plus className="h-3.5 w-3.5" />
                            Jadwal Baru
                        </button>
                    </div>
                )}

                <form onSubmit={handleSubmit} className="space-y-5">
                    {/* Bagian 1: Daftar Tugas */}
                    <div className="space-y-3">
                        <div className="flex items-center justify-between gap-2">
                            <div>
                                <p className="text-sm font-semibold text-slate-900">1. Tugasnya ngapain aja?</p>
                                <p className="text-xs text-muted-foreground">
                                    Tambahkan atau centang pekerjaan yang harus diselesaikan OB saat scan QR ruangan ini.
                                </p>
                            </div>
                            <span className="shrink-0 rounded-md bg-slate-100 px-2 py-0.5 text-xs font-medium tabular-nums text-slate-700">
                                {selectedTasks.length} dipilih
                            </span>
                        </div>

                        <div className="flex gap-2">
                            <Input
                                ref={newTaskInputRef}
                                value={newTaskName}
                                onChange={(e) => setNewTaskName(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') {
                                        e.preventDefault();
                                        void addTaskByName(newTaskName);
                                    }
                                }}
                                placeholder="Tambah tugas baru (contoh: Menyapu, Lap kaca, Buang sampah)"
                                aria-label="Nama tugas baru"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                disabled={!newTaskName.trim() || addingTask}
                                onClick={() => void addTaskByName(newTaskName)}
                                className="shrink-0 gap-1.5"
                            >
                                {addingTask ? <Loader2 className="h-4 w-4 animate-spin" /> : <Plus className="h-4 w-4" />}
                                Tambah
                            </Button>
                        </div>

                        {unusedSuggestions.length > 0 && (
                            <div className="flex flex-wrap items-center gap-1.5">
                                <span className="text-[11px] font-medium text-muted-foreground mr-0.5">Isi cepat:</span>
                                {unusedSuggestions.map((label) => (
                                    <button
                                        key={label}
                                        type="button"
                                        disabled={addingTask}
                                        onClick={() => void addTaskByName(label)}
                                        className="rounded-md border border-dashed border-slate-300 bg-slate-50 px-2 py-0.5 text-[11px] font-medium text-slate-700 hover:border-sky-400 hover:bg-sky-50 hover:text-sky-700 transition disabled:opacity-50"
                                    >
                                        + {label}
                                    </button>
                                ))}
                            </div>
                        )}

                        {activeMasterTasks.length > 0 && (
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-1.5 max-h-36 overflow-y-auto rounded-lg border p-2.5 bg-white">
                                {activeMasterTasks.map((task) => {
                                    const checked = selectedTaskIds.has(task.id);

                                    return (
                                        <label
                                            key={task.id}
                                            className={`flex items-center gap-2 rounded-md px-2 py-1.5 text-sm cursor-pointer transition ${
                                                checked ? 'bg-sky-50 text-sky-900' : 'hover:bg-slate-50'
                                            }`}
                                        >
                                            <Checkbox
                                                checked={checked}
                                                onCheckedChange={(v) => toggleTask(task.id, Boolean(v))}
                                            />
                                            <span className="truncate">{task.name}</span>
                                        </label>
                                    );
                                })}
                            </div>
                        )}

                        {selectedTasks.length > 0 && (
                            <div className="space-y-1.5 rounded-lg border bg-slate-50/70 p-2.5">
                                <p className="text-[11px] font-medium text-slate-600">
                                    Urutan checklist di HP OB (maks. foto bukti = {selectedTasks.length}, boleh 0 foto):
                                </p>
                                {selectedTasks.map((item, idx) => (
                                    <div
                                        key={item.cleaning_task_id}
                                        className="flex items-center justify-between gap-2 rounded-md border bg-white px-2.5 py-1.5 text-xs"
                                    >
                                        <span className="font-medium truncate">
                                            {idx + 1}. {taskNameById.get(item.cleaning_task_id) ?? `Tugas #${item.cleaning_task_id}`}
                                        </span>
                                        <div className="flex items-center gap-0.5 shrink-0">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon-sm"
                                                disabled={idx === 0}
                                                aria-label="Naikkan urutan"
                                                onClick={() => moveTask(idx, -1)}
                                            >
                                                <ArrowUp className="h-3.5 w-3.5" />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon-sm"
                                                disabled={idx === selectedTasks.length - 1}
                                                aria-label="Turunkan urutan"
                                                onClick={() => moveTask(idx, 1)}
                                            >
                                                <ArrowDown className="h-3.5 w-3.5" />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon-sm"
                                                aria-label="Hapus dari ruangan ini"
                                                onClick={() => toggleTask(item.cleaning_task_id, false)}
                                            >
                                                <X className="h-3.5 w-3.5 text-slate-500" />
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}

                        {errors.tasks && (
                            <p className="text-xs font-medium text-rose-600">{errors.tasks}</p>
                        )}
                    </div>

                    {/* Bagian 2: Jadwal */}
                    <div className="space-y-3 border-t pt-4">
                        <p className="text-sm font-semibold text-slate-900">2. Kapan harus dikerjakan?</p>

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="room-sched-title">Label Jadwal *</Label>
                                <Input
                                    id="room-sched-title"
                                    value={title}
                                    onChange={(e) => setTitle(e.target.value)}
                                    placeholder="Contoh: Pembersihan Pagi"
                                    required
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="room-sched-freq">Frekuensi *</Label>
                                <select
                                    id="room-sched-freq"
                                    value={frequency}
                                    onChange={(e) => {
                                        if (isValidFrequency(e.target.value)) {
                                            setFrequency(e.target.value);
                                        }
                                    }}
                                    className="w-full h-9 rounded-md border border-input bg-background px-3 text-sm"
                                >
                                    <option value="daily">Harian (setiap hari)</option>
                                    <option value="weekly">Mingguan (pilih hari)</option>
                                    <option value="monthly">Bulanan (pilih tanggal)</option>
                                </select>
                            </div>
                        </div>

                        {frequency === 'weekly' && (
                            <div className="space-y-1.5">
                                <Label>Hari Aktif *</Label>
                                <div className="flex flex-wrap gap-1.5">
                                    {WEEKDAYS.map((day) => {
                                        const active = daysOfWeek.includes(day.value);

                                        return (
                                            <button
                                                key={day.value}
                                                type="button"
                                                onClick={() => toggleWeekDay(day.value)}
                                                className={`rounded-md border px-2.5 py-1 text-xs font-medium transition ${
                                                    active
                                                        ? 'border-sky-600 bg-sky-50 text-sky-700'
                                                        : 'border-input bg-white text-muted-foreground hover:bg-slate-50'
                                                }`}
                                            >
                                                {day.label}
                                            </button>
                                        );
                                    })}
                                </div>
                                {errors.days_of_week && <p className="text-xs text-rose-600">{errors.days_of_week}</p>}
                            </div>
                        )}

                        {frequency === 'monthly' && (
                            <div className="space-y-1.5">
                                <Label>Tanggal Aktif (1–31) *</Label>
                                <div className="grid grid-cols-7 sm:grid-cols-11 gap-1">
                                    {Array.from({ length: 31 }, (_, i) => i + 1).map((day) => {
                                        const active = daysOfMonth.includes(day);

                                        return (
                                            <button
                                                key={day}
                                                type="button"
                                                onClick={() => toggleMonthDay(day)}
                                                className={`rounded-md border py-1 text-xs font-medium tabular-nums transition ${
                                                    active
                                                        ? 'border-sky-600 bg-sky-50 text-sky-700'
                                                        : 'border-input bg-white text-muted-foreground hover:bg-slate-50'
                                                }`}
                                            >
                                                {day}
                                            </button>
                                        );
                                    })}
                                </div>
                                {errors.days_of_month && <p className="text-xs text-rose-600">{errors.days_of_month}</p>}
                            </div>
                        )}

                        <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="room-sched-start">Jam Mulai *</Label>
                                <Input
                                    id="room-sched-start"
                                    type="time"
                                    value={startTime}
                                    onChange={(e) => setStartTime(e.target.value)}
                                    required
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="room-sched-end">Batas Waktu *</Label>
                                <Input
                                    id="room-sched-end"
                                    type="time"
                                    value={deadlineTime}
                                    onChange={(e) => setDeadlineTime(e.target.value)}
                                    required
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="room-sched-dur">Durasi Maks. (mnt)</Label>
                                <Input
                                    id="room-sched-dur"
                                    type="number"
                                    min={1}
                                    max={1440}
                                    placeholder="Opsional"
                                    value={maxDuration}
                                    onChange={(e) => setMaxDuration(e.target.value)}
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="room-sched-ob">Petugas OB</Label>
                                <select
                                    id="room-sched-ob"
                                    value={assignedAdminId}
                                    onChange={(e) => setAssignedAdminId(e.target.value)}
                                    className="w-full h-9 rounded-md border border-input bg-background px-2.5 text-sm"
                                >
                                    <option value="">Semua OB</option>
                                    {obAdmins.map((ob) => (
                                        <option key={ob.id} value={String(ob.id)}>{ob.name}</option>
                                    ))}
                                </select>
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="room-sched-notes">Catatan Khusus (opsional)</Label>
                            <Textarea
                                id="room-sched-notes"
                                rows={2}
                                value={notes}
                                onChange={(e) => setNotes(e.target.value)}
                                placeholder="Contoh: Gunakan disinfektan khusus untuk meja rapat."
                            />
                        </div>

                        <div className="flex items-center justify-between rounded-lg border px-3 py-2">
                            <Label htmlFor="room-sched-active" className="text-xs font-medium">
                                Jadwal aktif (muncul saat OB scan QR)
                            </Label>
                            <Switch id="room-sched-active" checked={isActive} onCheckedChange={setIsActive} />
                        </div>
                    </div>

                    {Object.keys(errors).length > 0 && (
                        <div className="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700">
                            {Object.values(errors)[0]}
                        </div>
                    )}

                    <DialogFooter className="sm:justify-between">
                        <div>
                            {selectedScheduleId !== 'new' && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    className="gap-1.5 text-rose-600 hover:bg-rose-50 hover:text-rose-700"
                                    onClick={handleDeleteSchedule}
                                >
                                    <Trash2 className="h-4 w-4" />
                                    Hapus Jadwal
                                </Button>
                            )}
                        </div>
                        <div className="flex flex-col-reverse gap-2 sm:flex-row">
                            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={saving} className="bg-sky-600 hover:bg-sky-700 text-white">
                                {saving ? 'Menyimpan...' : 'Simpan Tugas & Jadwal'}
                            </Button>
                        </div>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
