import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Switch } from '@/Components/ui/switch';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { QRCodeSVG } from 'qrcode.react';
import {
    Building2,
    CalendarClock,
    CheckSquare,
    CornerDownRight,
    Edit,
    Layers,
    Plus,
    Printer,
    QrCode,
    RefreshCw,
    Search,
    Trash2,
} from 'lucide-react';
import RoomTasksDialog, {
    type AreaItem,
    type AreaSchedule,
    type ObAdminOption,
    type TaskOption,
} from './RoomTasksDialog';

interface ParentOption {
    id: number;
    name: string;
    floor_or_building: string | null;
    descendant_ids: number[];
}

interface Props {
    areas: AreaItem[];
    parentOptions: ParentOption[];
    floors: string[];
    tasks: TaskOption[];
    obAdmins: ObAdminOption[];
    filters: {
        search: string;
        floor: string;
    };
}

interface RoomNode {
    area: AreaItem;
    children: AreaItem[];
}

interface FloorGroup {
    area: AreaItem;
    rooms: RoomNode[];
}

interface BuildingGroup {
    key: string;
    label: string;
    isUnnamed: boolean;
    floors: FloorGroup[];
    orphanRooms: AreaItem[];
    allAreaIds: number[];
    roomCount: number;
}

type ModalMode = 'building_floor' | 'room' | 'edit';

const FREQ_LABEL = {
    daily: 'Harian',
    weekly: 'Mingguan',
    monthly: 'Bulanan',
} satisfies Record<AreaSchedule['frequency'], string>;

const UNNAMED_BUILDING_KEY = '__unnamed__';

function buildHierarchy(areas: AreaItem[]): BuildingGroup[] {
    const byId = new Map(areas.map((a) => [a.id, a]));
    const buildingBuckets = new Map<string, AreaItem[]>();

    for (const area of areas) {
        const raw = area.floor_or_building?.trim() ?? '';
        const key = raw === '' ? UNNAMED_BUILDING_KEY : raw;
        const bucket = buildingBuckets.get(key) ?? [];

        bucket.push(area);
        buildingBuckets.set(key, bucket);
    }

    const sortedKeys = Array.from(buildingBuckets.keys()).sort((a, b) => {
        if (a === UNNAMED_BUILDING_KEY) return 1;

        if (b === UNNAMED_BUILDING_KEY) return -1;

        return a.localeCompare(b, 'id');
    });

    const sortAreas = (list: AreaItem[]) =>
        [...list].sort((a, b) => a.sort_order - b.sort_order || a.name.localeCompare(b.name, 'id'));

    return sortedKeys.map((key) => {
        const bucket = buildingBuckets.get(key) ?? [];
        const bucketIds = new Set(bucket.map((a) => a.id));

        const topLevels = sortAreas(
            bucket.filter((a) => a.parent_id === null || !bucketIds.has(a.parent_id))
        );

        const floors: FloorGroup[] = [];
        const orphanRooms: AreaItem[] = [];

        for (const top of topLevels) {
            const directChildren = sortAreas(bucket.filter((a) => a.parent_id === top.id));

            // Jika sebuah item level atas tidak punya anak dan juga sudah punya jadwal,
            // tetap tampil sebagai grup lantai yang jelas agar konsisten saat menambah ruangan.
            const rooms: RoomNode[] = directChildren.map((child) => ({
                area: child,
                children: sortAreas(bucket.filter((a) => a.parent_id === child.id)),
            }));

            // Kumpulkan turunan lebih dalam dari level 3 jika ada.
            const placedIds = new Set<number>([top.id]);

            for (const room of rooms) {
                placedIds.add(room.area.id);

                for (const sub of room.children) {
                    placedIds.add(sub.id);
                }
            }

            // Cek apakah top merupakan induk yang memang dibuat sebagai Lantai/Zona atau area tunggal.
            floors.push({ area: top, rooms });

            const extras = bucket.filter(
                (a) => a.parent_id !== null && !placedIds.has(a.id) && byId.get(a.parent_id)?.floor_or_building === top.floor_or_building
            );

            for (const extra of extras) {
                if (!orphanRooms.some((o) => o.id === extra.id)) {
                    orphanRooms.push(extra);
                }
            }
        }

        const roomCount = floors.reduce(
            (sum, f) => sum + f.rooms.length + f.rooms.reduce((s, r) => s + r.children.length, 0),
            0
        );

        return {
            key,
            label: key === UNNAMED_BUILDING_KEY ? 'Lokasi Belum Dikelompokkan' : key,
            isUnnamed: key === UNNAMED_BUILDING_KEY,
            floors,
            orphanRooms,
            allAreaIds: bucket.map((a) => a.id),
            roomCount,
        };
    });
}

function summarizeRoomTasks(schedules: AreaSchedule[]) {
    const seen = new Set<string>();
    const names: string[] = [];

    for (const s of schedules) {
        for (const t of s.tasks) {
            if (!t.is_active) continue;

            if (!seen.has(t.name)) {
                seen.add(t.name);
                names.push(t.name);
            }
        }
    }

    return { totalTasks: names.length, names };
}

export default function CleaningAreasIndex({
    areas,
    parentOptions,
    floors,
    tasks: initialTasks,
    obAdmins,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [selectedBuilding, setSelectedBuilding] = useState(filters.floor || '');
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [masterTasks, setMasterTasks] = useState<TaskOption[]>(initialTasks);

    const [locationOpen, setLocationOpen] = useState(false);
    const [modalMode, setModalMode] = useState<ModalMode>('building_floor');
    const [editing, setEditing] = useState<AreaItem | null>(null);
    const [parentContextLabel, setParentContextLabel] = useState('');
    const [keepOpenAfterSave, setKeepOpenAfterSave] = useState(false);
    const [isCustomBuilding, setIsCustomBuilding] = useState(false);
    const nameInputRef = useRef<HTMLInputElement | null>(null);
    const buildingInputRef = useRef<HTMLInputElement | null>(null);

    const [qrPreview, setQrPreview] = useState<AreaItem | null>(null);

    const [taskDialogOpen, setTaskDialogOpen] = useState(false);
    const [taskDialogArea, setTaskDialogArea] = useState<AreaItem | null>(null);
    const [taskDialogScheduleId, setTaskDialogScheduleId] = useState<number | null>(null);

    useEffect(() => {
        setMasterTasks(initialTasks);
    }, [initialTasks]);

    useEffect(() => {
        if (taskDialogArea) {
            const refreshed = areas.find((a) => a.id === taskDialogArea.id);

            if (refreshed) {
                setTaskDialogArea(refreshed);
            }
        }
    }, [areas]);

    const form = useForm<{
        parent_id: string;
        code: string;
        name: string;
        floor_or_building: string;
        description: string;
        sort_order: string;
        is_active: boolean;
    }>({
        parent_id: '',
        code: '',
        name: '',
        floor_or_building: '',
        description: '',
        sort_order: '',
        is_active: true,
    });

    const buildings = useMemo(() => buildHierarchy(areas), [areas]);

    const stats = useMemo(() => {
        const floorAreas = areas.filter((a) => a.parent_id === null).length;
        const roomAreas = areas.filter((a) => a.parent_id !== null);
        const roomsWithoutTasks = roomAreas.filter((a) => summarizeRoomTasks(a.schedules).totalTasks === 0).length;

        return {
            buildingCount: buildings.length,
            floorCount: floorAreas,
            roomCount: roomAreas.length,
            roomsWithoutTasks,
        };
    }, [areas, buildings]);

    const availableParents = useMemo(() => {
        if (!editing) return parentOptions;

        const currentOption = parentOptions.find((o) => o.id === editing.id);
        const blocked = new Set<number>([editing.id, ...(currentOption?.descendant_ids ?? [])]);

        return parentOptions.filter((o) => !blocked.has(o.id));
    }, [editing, parentOptions]);

    const applyFilter = (nextSearch = search, nextFloor = selectedBuilding) => {
        const query: Record<string, string> = {};

        if (nextSearch.trim()) {
            query.search = nextSearch.trim();
        }

        if (nextFloor) {
            query.floor = nextFloor;
        }

        router.get(route('admin.cleaning.areas.index'), query, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const openAddBuildingOrFloor = (presetBuilding = '') => {
        setModalMode('building_floor');
        setEditing(null);
        setParentContextLabel('');
        setKeepOpenAfterSave(false);
        setIsCustomBuilding(
            floors.length === 0 || (presetBuilding !== '' && !floors.includes(presetBuilding))
        );
        form.clearErrors();
        form.setData({
            parent_id: '',
            code: '',
            name: '',
            floor_or_building: presetBuilding,
            description: '',
            sort_order: '',
            is_active: true,
        });
        setLocationOpen(true);
    };

    const openAddRoom = (parent: AreaItem) => {
        setModalMode('room');
        setEditing(null);
        setKeepOpenAfterSave(false);

        const breadcrumb = [parent.floor_or_building, parent.parent_name, parent.name]
            .filter((part): part is string => Boolean(part && part.trim()))
            .join(' › ');

        setParentContextLabel(breadcrumb);
        form.clearErrors();
        form.setData({
            parent_id: String(parent.id),
            code: '',
            name: '',
            floor_or_building: parent.floor_or_building ?? '',
            description: '',
            sort_order: '',
            is_active: true,
        });
        setLocationOpen(true);
    };

    const openEdit = (area: AreaItem) => {
        setModalMode('edit');
        setEditing(area);
        setParentContextLabel('');
        setKeepOpenAfterSave(false);
        setIsCustomBuilding(
            floors.length === 0
                || Boolean(area.floor_or_building && !floors.includes(area.floor_or_building))
        );
        form.clearErrors();
        form.setData({
            parent_id: area.parent_id ? String(area.parent_id) : '',
            code: area.code ?? '',
            name: area.name,
            floor_or_building: area.floor_or_building ?? '',
            description: area.description ?? '',
            sort_order: area.sort_order > 0 ? String(area.sort_order) : '',
            is_active: area.is_active,
        });
        setLocationOpen(true);
    };

    const submitLocation = (addAnother = false) => {
        const payload = {
            ...form.data,
            parent_id: form.data.parent_id ? Number(form.data.parent_id) : null,
            sort_order: form.data.sort_order.trim() === '' ? 0 : Number(form.data.sort_order),
        };

        const applyServerErrors = (errs: Record<string, string>) => {
            for (const key of Object.keys(form.data)) {
                if (errs[key]) {
                    // SAFETY: key comes directly from Object.keys(form.data).
                    form.setError(key as keyof typeof form.data, String(errs[key]));
                }
            }
        };

        if (editing) {
            router.put(route('admin.cleaning.areas.update', editing.id), payload, {
                preserveScroll: true,
                onSuccess: () => setLocationOpen(false),
                onError: applyServerErrors,
            });

            return;
        }

        setKeepOpenAfterSave(addAnother);
        router.post(route('admin.cleaning.areas.store'), payload, {
            preserveScroll: true,
            onSuccess: () => {
                if (addAnother) {
                    form.setData({
                        ...form.data,
                        name: '',
                        code: '',
                        description: '',
                    });
                    form.clearErrors();
                    window.setTimeout(() => nameInputRef.current?.focus(), 60);
                } else {
                    setLocationOpen(false);
                }
            },
            onError: applyServerErrors,
        });
    };

    const handleDelete = (area: AreaItem) => {
        const warning = area.children_count > 0
            ? `Hapus "${area.name}"? Area di dalamnya tetap ada, hanya terlepas dari induknya.`
            : `Hapus "${area.name}"? Riwayat log kebersihan tetap tersimpan.`;

        if (!window.confirm(warning)) return;

        router.delete(route('admin.cleaning.areas.destroy', area.id), { preserveScroll: true });
    };

    const handleRegenerateQr = (area: AreaItem) => {
        if (!window.confirm(`Buat ulang token QR untuk "${area.name}"? Stiker QR lama tidak akan berlaku lagi.`)) return;

        router.post(route('admin.cleaning.areas.regenerate-qr', area.id), {}, {
            preserveScroll: true,
            onSuccess: () => setQrPreview(null),
        });
    };

    const openTaskDialog = (area: AreaItem, scheduleId: number | null = null) => {
        setTaskDialogArea(area);
        setTaskDialogScheduleId(scheduleId);
        setTaskDialogOpen(true);
    };

    const toggleSelect = (id: number, checked: boolean) => {
        setSelectedIds((prev) => (checked ? [...new Set([...prev, id])] : prev.filter((item) => item !== id)));
    };

    const printHref = useMemo(() => {
        const params = new URLSearchParams();

        if (selectedIds.length > 0) {
            params.set('ids', selectedIds.join(','));
        } else if (selectedBuilding) {
            params.set('floor', selectedBuilding);
        }

        const qs = params.toString();

        return route('admin.cleaning.areas.print-qr') + (qs ? `?${qs}` : '');
    }, [selectedIds, selectedBuilding]);

    const NEW_BUILDING_VALUE = '__new_building__';

    const renderBuildingField = (inputId: string, required: boolean) => {
        const showDropdown = floors.length > 0 && !isCustomBuilding;

        return (
            <div className="space-y-1.5">
                <div className="flex items-center justify-between gap-2">
                    <Label htmlFor={inputId}>
                        Nama Gedung / Tempat{required ? ' *' : ''}
                    </Label>
                    {floors.length > 0 && (
                        <button
                            type="button"
                            onClick={() => {
                                const nextCustom = !isCustomBuilding;

                                setIsCustomBuilding(nextCustom);

                                if (nextCustom) {
                                    form.setData('floor_or_building', '');
                                    window.setTimeout(() => buildingInputRef.current?.focus(), 40);
                                } else {
                                    form.setData('floor_or_building', floors[0] ?? '');
                                }
                            }}
                            className="text-xs font-medium text-sky-700 hover:underline"
                        >
                            {showDropdown ? '+ Gedung baru' : 'Pilih dari daftar'}
                        </button>
                    )}
                </div>

                {showDropdown ? (
                    <select
                        id={inputId}
                        value={floors.includes(form.data.floor_or_building) ? form.data.floor_or_building : ''}
                        onChange={(e) => {
                            const val = e.target.value;

                            if (val === NEW_BUILDING_VALUE) {
                                setIsCustomBuilding(true);
                                form.setData('floor_or_building', '');
                                window.setTimeout(() => buildingInputRef.current?.focus(), 40);

                                return;
                            }

                            form.setData('floor_or_building', val);
                        }}
                        required={required}
                        className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                    >
                        <option value="">Pilih gedung / tempat...</option>
                        {floors.map((b) => (
                            <option key={b} value={b}>{b}</option>
                        ))}
                        <option value={NEW_BUILDING_VALUE}>+ Tambah gedung baru...</option>
                    </select>
                ) : (
                    <Input
                        ref={buildingInputRef}
                        id={inputId}
                        value={form.data.floor_or_building}
                        onChange={(e) => form.setData('floor_or_building', e.target.value)}
                        placeholder="Contoh: Gedung Cirendeu"
                        required={required}
                    />
                )}
            </div>
        );
    };

    const handleTaskCreated = (created: TaskOption) => {
        setMasterTasks((prev) =>
            prev.some((t) => t.id === created.id)
                ? prev.map((t) => (t.id === created.id ? created : t))
                : [...prev, created].sort((a, b) => a.name.localeCompare(b.name, 'id'))
        );
    };

    const renderScheduleChips = (area: AreaItem) => {
        if (area.schedules.length === 0) {
            return (
                <button
                    type="button"
                    onClick={() => openTaskDialog(area)}
                    className="inline-flex items-center gap-1.5 rounded-lg border border-dashed border-amber-300 bg-amber-50/70 px-2.5 py-1 text-xs font-medium text-amber-800 hover:bg-amber-100/80 transition"
                >
                    <Plus className="h-3.5 w-3.5" />
                    Belum ada tugas — klik untuk atur
                </button>
            );
        }

        return (
            <div className="flex flex-col gap-1.5">
                {area.schedules.map((sched) => {
                    const activeTasks = sched.tasks.filter((t) => t.is_active);
                    const previewTasks = activeTasks.slice(0, 4);
                    const remaining = activeTasks.length - previewTasks.length;

                    return (
                        <button
                            key={sched.id}
                            type="button"
                            onClick={() => openTaskDialog(area, sched.id)}
                            className="group flex flex-col gap-1 rounded-lg border border-slate-200 bg-slate-50/70 px-2.5 py-1.5 text-left hover:border-sky-300 hover:bg-sky-50/50 transition"
                        >
                            <div className="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-slate-600">
                                <span className="font-semibold text-slate-800 group-hover:text-sky-700">{sched.title}</span>
                                <span className="tabular-nums font-mono">{sched.start_time}–{sched.deadline_time}</span>
                                <span>· {FREQ_LABEL[sched.frequency]}</span>
                                {!sched.is_active && (
                                    <Badge variant="secondary" className="text-[10px] py-0 px-1.5">Nonaktif</Badge>
                                )}
                            </div>
                            <div className="flex flex-wrap gap-1">
                                {previewTasks.length === 0 ? (
                                    <span className="text-[11px] text-amber-700">Belum ada tugas dipilih</span>
                                ) : (
                                    <>
                                        {previewTasks.map((task) => (
                                            <span
                                                key={task.id}
                                                className="rounded bg-white border border-slate-200 px-1.5 py-0.5 text-[11px] text-slate-700"
                                            >
                                                {task.name}
                                            </span>
                                        ))}
                                        {remaining > 0 && (
                                            <span className="rounded bg-slate-200/70 px-1.5 py-0.5 text-[11px] font-medium text-slate-700">
                                                +{remaining} lainnya
                                            </span>
                                        )}
                                    </>
                                )}
                            </div>
                        </button>
                    );
                })}
            </div>
        );
    };

    const renderRoomRow = (area: AreaItem, isNestedSubArea = false) => {
        const hasTasks = summarizeRoomTasks(area.schedules).totalTasks > 0;

        return (
            <div
                key={area.id}
                className={`flex flex-col gap-3 px-4 py-3 lg:flex-row lg:items-center lg:justify-between border-t border-slate-100 hover:bg-slate-50/50 transition ${
                    isNestedSubArea ? 'pl-10 bg-slate-50/30' : 'bg-white'
                }`}
            >
                <div className="flex items-start gap-3 lg:w-64 shrink-0 min-w-0">
                    <Checkbox
                        checked={selectedIds.includes(area.id)}
                        onCheckedChange={(v) => toggleSelect(area.id, Boolean(v))}
                        aria-label={`Pilih ${area.name} untuk cetak QR`}
                        className="mt-1"
                    />
                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-1.5">
                            {isNestedSubArea && (
                                <CornerDownRight className="h-3.5 w-3.5 text-slate-400 shrink-0" />
                            )}
                            <span className="font-medium text-slate-900">{area.name}</span>
                            {area.code && (
                                <span className="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] text-slate-600">
                                    {area.code}
                                </span>
                            )}
                            {!area.is_active && (
                                <Badge variant="secondary" className="text-[10px]">Nonaktif</Badge>
                            )}
                        </div>
                        {area.description && (
                            <p className="text-xs text-muted-foreground mt-0.5 line-clamp-1">{area.description}</p>
                        )}
                    </div>
                </div>

                <div className="flex-1 min-w-0 pl-7 lg:pl-0">
                    {renderScheduleChips(area)}
                </div>

                <div className="flex flex-wrap items-center gap-1 pl-7 lg:pl-0 shrink-0">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => openTaskDialog(area)}
                        className={`h-8 gap-1.5 text-xs ${
                            hasTasks
                                ? 'text-slate-700'
                                : 'border-sky-300 text-sky-700 hover:bg-sky-50 hover:text-sky-800'
                        }`}
                    >
                        <CheckSquare className="h-3.5 w-3.5" />
                        {hasTasks ? 'Edit Tugas' : 'Atur Tugas'}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setQrPreview(area)}
                        className="h-8 gap-1 text-xs"
                        title="Lihat & Cetak QR"
                    >
                        <QrCode className="h-3.5 w-3.5 text-sky-600" />
                        QR
                    </Button>
                    {!isNestedSubArea && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            title="Tambah Sub-Area di dalam ruangan ini"
                            onClick={() => openAddRoom(area)}
                        >
                            <Plus className="h-4 w-4 text-slate-500" />
                        </Button>
                    )}
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        title="Edit ruangan"
                        onClick={() => openEdit(area)}
                    >
                        <Edit className="h-4 w-4 text-slate-500" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        title="Hapus ruangan"
                        onClick={() => handleDelete(area)}
                    >
                        <Trash2 className="h-4 w-4 text-rose-600" />
                    </Button>
                </div>
            </div>
        );
    };

    return (
        <AdminLayout title="Area, Tugas & QR Kebersihan OB">
            <Head title="Area, Tugas & QR Kebersihan OB" />

            <div className="space-y-5 pb-8">
                {/* Header */}
                <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div className="min-w-0">
                        <h1 className="text-2xl font-semibold tracking-tight text-slate-900">
                            Area, Tugas & Cetak QR
                        </h1>
                    </div>
                    <div className="flex flex-wrap items-center gap-2 shrink-0 lg:flex-nowrap lg:justify-end">
                        <Link href={route('admin.cleaning.schedules.index')}>
                            <Button variant="outline" size="sm" className="gap-1.5 whitespace-nowrap">
                                <CalendarClock className="h-4 w-4" />
                                Semua Jadwal
                            </Button>
                        </Link>
                        <Link href={printHref}>
                            <Button variant="outline" size="sm" className="gap-1.5 whitespace-nowrap">
                                <Printer className="h-4 w-4" />
                                {selectedIds.length > 0 ? `Cetak QR (${selectedIds.length})` : 'Cetak Semua QR'}
                            </Button>
                        </Link>
                        <Button
                            type="button"
                            size="sm"
                            onClick={() => openAddBuildingOrFloor()}
                            className="gap-1.5 whitespace-nowrap bg-sky-600 hover:bg-sky-700 text-white"
                        >
                            <Plus className="h-4 w-4" />
                            Tambah Lokasi
                        </Button>
                    </div>
                </div>

                {/* Filter & ringkasan */}
                <div className="flex flex-col gap-3 rounded-xl border bg-white p-3 lg:flex-row lg:items-center lg:justify-between">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilter();
                        }}
                        className="flex min-w-0 flex-1 flex-wrap items-center gap-2 lg:flex-nowrap"
                    >
                        <div className="relative min-w-[160px] flex-1 max-w-sm">
                            <Search className="h-4 w-4 text-muted-foreground absolute left-2.5 top-2.5" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Cari gedung, lantai, ruangan, atau tugas..."
                                className="pl-8 h-9"
                            />
                        </div>
                        <select
                            value={selectedBuilding}
                            onChange={(e) => {
                                setSelectedBuilding(e.target.value);
                                applyFilter(search, e.target.value);
                            }}
                            aria-label="Filter gedung"
                            className="h-9 shrink-0 rounded-md border border-input bg-background px-2.5 text-sm"
                        >
                            <option value="">Semua Gedung</option>
                            {floors.map((f) => (
                                <option key={f} value={f}>{f}</option>
                            ))}
                        </select>
                        <Button type="submit" variant="outline" size="sm" className="h-9 shrink-0 whitespace-nowrap">Cari</Button>
                    </form>

                    <div className="flex shrink-0 flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-600 px-1 whitespace-nowrap">
                        <span className="tabular-nums"><strong>{stats.buildingCount}</strong> gedung</span>
                        <span className="text-slate-300">·</span>
                        <span className="tabular-nums"><strong>{stats.floorCount}</strong> lantai/zona</span>
                        <span className="text-slate-300">·</span>
                        <span className="tabular-nums"><strong>{stats.roomCount}</strong> ruangan</span>
                        {stats.roomsWithoutTasks > 0 && (
                            <>
                                <span className="text-slate-300">·</span>
                                <span className="font-medium text-amber-700 tabular-nums">
                                    {stats.roomsWithoutTasks} belum ada tugas
                                </span>
                            </>
                        )}
                    </div>
                </div>

                {/* Daftar Hierarki Gedung → Lantai → Ruangan */}
                {buildings.length === 0 ? (
                    <div className="rounded-xl border border-dashed bg-white px-6 py-12 text-center">
                        <Building2 className="h-9 w-9 text-slate-300 mx-auto mb-3" />
                        <p className="text-sm font-semibold text-slate-800">
                            {filters.search || filters.floor
                                ? 'Tidak ada lokasi yang cocok dengan pencarian.'
                                : 'Belum ada gedung atau ruangan kebersihan.'}
                        </p>
                        <p className="text-xs text-muted-foreground mt-1 max-w-md mx-auto">
                            {filters.search || filters.floor
                                ? 'Ubah kata kunci pencarian atau pilih "Semua Gedung".'
                                : 'Mulai dengan menambahkan Gedung dan Lantai (mis. Gedung Cirendeu › Lantai 1), lalu isi ruangan seperti Toilet, Ruang Rapat, dan Pantry.'}
                        </p>
                        {!filters.search && !filters.floor && (
                            <Button
                                type="button"
                                size="sm"
                                onClick={() => openAddBuildingOrFloor()}
                                className="mt-4 gap-1.5 bg-sky-600 hover:bg-sky-700 text-white"
                            >
                                <Plus className="h-4 w-4" />
                                Tambah Gedung / Lantai Pertama
                            </Button>
                        )}
                    </div>
                ) : (
                    <div className="space-y-5">
                        {buildings.map((building) => (
                            <section
                                key={building.key}
                                className="overflow-hidden rounded-xl border border-slate-200 bg-white"
                            >
                                {/* Header Gedung */}
                                <div className="flex flex-col gap-3 border-b border-slate-200 bg-slate-50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div className="flex items-center gap-3 min-w-0">
                                        <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white border border-slate-200 text-slate-700">
                                            <Building2 className="h-4 w-4" />
                                        </div>
                                        <div className="min-w-0">
                                            <h2 className="text-base font-semibold text-slate-900 truncate">
                                                {building.label}
                                            </h2>
                                            <p className="text-xs text-muted-foreground tabular-nums">
                                                {building.floors.length} lantai/zona · {building.roomCount} ruangan
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        {!building.isUnnamed && (
                                            <Link href={`${route('admin.cleaning.areas.print-qr')}?floor=${encodeURIComponent(building.label)}`}>
                                                <Button variant="outline" size="sm" className="h-8 gap-1.5 text-xs bg-white">
                                                    <Printer className="h-3.5 w-3.5" />
                                                    Cetak QR Gedung
                                                </Button>
                                            </Link>
                                        )}
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() => openAddBuildingOrFloor(building.isUnnamed ? '' : building.label)}
                                            className="h-8 gap-1.5 text-xs bg-white"
                                        >
                                            <Plus className="h-3.5 w-3.5" />
                                            Tambah Lantai / Zona
                                        </Button>
                                    </div>
                                </div>

                                {/* Daftar Lantai / Zona */}
                                <div className="divide-y divide-slate-200">
                                    {building.floors.map((floorGroup) => (
                                        <div key={floorGroup.area.id}>
                                            <div className="flex flex-col gap-2 px-4 py-2.5 sm:flex-row sm:items-center sm:justify-between bg-white">
                                                <div className="flex items-center gap-2.5 min-w-0">
                                                    <Checkbox
                                                        checked={selectedIds.includes(floorGroup.area.id)}
                                                        onCheckedChange={(v) => toggleSelect(floorGroup.area.id, Boolean(v))}
                                                        aria-label={`Pilih ${floorGroup.area.name}`}
                                                    />
                                                    <Layers className="h-4 w-4 text-slate-400 shrink-0" />
                                                    <span className="text-sm font-semibold text-slate-900">
                                                        {floorGroup.area.name}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground tabular-nums">
                                                        ({floorGroup.rooms.length} ruangan)
                                                    </span>
                                                    {!floorGroup.area.is_active && (
                                                        <Badge variant="secondary" className="text-[10px]">Nonaktif</Badge>
                                                    )}
                                                </div>

                                                <div className="flex flex-wrap items-center gap-1 pl-6 sm:pl-0">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        onClick={() => openAddRoom(floorGroup.area)}
                                                        className="h-7 gap-1 text-xs bg-sky-600 hover:bg-sky-700 text-white px-2.5"
                                                    >
                                                        <Plus className="h-3.5 w-3.5" />
                                                        Tambah Ruangan
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        className="h-7 text-xs gap-1 text-slate-600"
                                                        onClick={() => openTaskDialog(floorGroup.area)}
                                                    >
                                                        <CheckSquare className="h-3.5 w-3.5" />
                                                        Tugas
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon-sm"
                                                        title="Lihat QR lantai"
                                                        onClick={() => setQrPreview(floorGroup.area)}
                                                    >
                                                        <QrCode className="h-3.5 w-3.5 text-sky-600" />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon-sm"
                                                        title="Edit lantai"
                                                        onClick={() => openEdit(floorGroup.area)}
                                                    >
                                                        <Edit className="h-3.5 w-3.5 text-slate-500" />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon-sm"
                                                        title="Hapus lantai"
                                                        onClick={() => handleDelete(floorGroup.area)}
                                                    >
                                                        <Trash2 className="h-3.5 w-3.5 text-rose-600" />
                                                    </Button>
                                                </div>
                                            </div>

                                            {/* Jika lantai sendiri punya jadwal tugas, tampilkan ringkas */}
                                            {floorGroup.area.schedules.length > 0 && (
                                                <div className="px-4 pb-2.5 pl-10 bg-white">
                                                    {renderScheduleChips(floorGroup.area)}
                                                </div>
                                            )}

                                            {/* Daftar Ruangan di dalam Lantai */}
                                            {floorGroup.rooms.length === 0 ? (
                                                <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-slate-50/40 px-4 py-3 pl-10 text-xs text-muted-foreground">
                                                    <span>
                                                        Belum ada ruangan di {floorGroup.area.name} (contoh: Toilet, Ruang Rapat, Pantry, Halaman).
                                                    </span>
                                                    <button
                                                        type="button"
                                                        onClick={() => openAddRoom(floorGroup.area)}
                                                        className="font-medium text-sky-700 hover:underline"
                                                    >
                                                        + Tambah ruangan sekarang
                                                    </button>
                                                </div>
                                            ) : (
                                                <div>
                                                    {floorGroup.rooms.map((node) => (
                                                        <React.Fragment key={node.area.id}>
                                                            {renderRoomRow(node.area, false)}
                                                            {node.children.map((sub) => renderRoomRow(sub, true))}
                                                        </React.Fragment>
                                                    ))}
                                                </div>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            </section>
                        ))}
                    </div>
                )}
            </div>

            {/* Modal Tambah / Edit Gedung, Lantai, atau Ruangan */}
            <Dialog open={locationOpen} onOpenChange={setLocationOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>
                            {modalMode === 'building_floor' && 'Tambah Gedung & Lantai / Zona'}
                            {modalMode === 'room' && 'Tambah Ruangan / Area'}
                            {modalMode === 'edit' && `Edit: ${editing?.name ?? ''}`}
                        </DialogTitle>
                        <DialogDescription>
                            {modalMode === 'building_floor' && 'Isi nama gedung (bisa pilih yang sudah ada) lalu masukkan nama lantai atau zona.'}
                            {modalMode === 'room' && 'Ruangan otomatis mendapat token QR UUID unik dan langsung bisa diatur tugasnya.'}
                            {modalMode === 'edit' && 'Perbarui nama, gedung, posisi induk, atau keterangan lokasi.'}
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            submitLocation(false);
                        }}
                        className="space-y-4"
                    >
                        {modalMode === 'room' && parentContextLabel && (
                            <div className="rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-xs text-sky-900">
                                Menambahkan di dalam: <strong className="font-semibold">{parentContextLabel}</strong>
                            </div>
                        )}

                        {modalMode === 'building_floor' && renderBuildingField('area-building', true)}

                        <div className="space-y-1.5">
                            <Label htmlFor="area-name">
                                {modalMode === 'building_floor' ? 'Nama Lantai / Zona *' : 'Nama Ruangan / Area *'}
                            </Label>
                            <Input
                                ref={nameInputRef}
                                id="area-name"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                placeholder={
                                    modalMode === 'building_floor'
                                        ? 'Contoh: Lantai 1, Lantai 2, Area Luar'
                                        : 'Contoh: Toilet, Ruang Rapat, Pantry, Halaman'
                                }
                                required
                            />
                            {form.errors.name && <p className="text-xs text-rose-600">{form.errors.name}</p>}
                        </div>

                        {modalMode === 'edit' && (
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                {renderBuildingField('edit-building', false)}
                                <div className="space-y-1.5">
                                    <Label htmlFor="edit-parent">Induk (Lantai / Area)</Label>
                                    <select
                                        id="edit-parent"
                                        value={form.data.parent_id}
                                        onChange={(e) => form.setData('parent_id', e.target.value)}
                                        className="w-full h-9 rounded-md border border-input bg-background px-3 text-sm"
                                    >
                                        <option value="">— Level Lantai / Zona —</option>
                                        {availableParents.map((p) => (
                                            <option key={p.id} value={String(p.id)}>
                                                {p.name}{p.floor_or_building ? ` (${p.floor_or_building})` : ''}
                                            </option>
                                        ))}
                                    </select>
                                    {form.errors.parent_id && (
                                        <p className="text-xs text-rose-600">{form.errors.parent_id}</p>
                                    )}
                                </div>
                            </div>
                        )}

                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div className="sm:col-span-2 space-y-1.5">
                                <Label htmlFor="area-code">Kode Ruangan (opsional)</Label>
                                <Input
                                    id="area-code"
                                    value={form.data.code}
                                    onChange={(e) => form.setData('code', e.target.value)}
                                    placeholder="LT1-PANTRY-01"
                                    className="font-mono uppercase"
                                />
                                {form.errors.code && <p className="text-xs text-rose-600">{form.errors.code}</p>}
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="area-sort">Urutan</Label>
                                <Input
                                    id="area-sort"
                                    type="number"
                                    min={0}
                                    placeholder="0"
                                    value={form.data.sort_order}
                                    onChange={(e) => form.setData('sort_order', e.target.value)}
                                />
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="area-desc">Keterangan (opsional)</Label>
                            <Textarea
                                id="area-desc"
                                rows={2}
                                value={form.data.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                                placeholder="Tampil saat Admin non-OB memindai QR ruangan ini."
                            />
                        </div>

                        <div className="flex items-center justify-between rounded-lg border px-3 py-2">
                            <div>
                                <Label htmlFor="area-active" className="text-xs font-medium">Status Aktif</Label>
                                <p className="text-[11px] text-muted-foreground">Area nonaktif tidak dapat dipindai OB.</p>
                            </div>
                            <Switch
                                id="area-active"
                                checked={form.data.is_active}
                                onCheckedChange={(checked) => form.setData('is_active', checked)}
                            />
                        </div>

                        <DialogFooter className="gap-2">
                            <Button type="button" variant="outline" onClick={() => setLocationOpen(false)}>
                                {keepOpenAfterSave ? 'Selesai' : 'Batal'}
                            </Button>
                            {modalMode === 'room' && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => submitLocation(true)}
                                >
                                    Simpan & Tambah Lagi
                                </Button>
                            )}
                            <Button type="submit" className="bg-sky-600 hover:bg-sky-700 text-white">
                                {modalMode === 'edit' ? 'Simpan Perubahan' : 'Simpan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Modal Atur Tugas & Jadwal langsung dari ruangan */}
            <RoomTasksDialog
                open={taskDialogOpen}
                area={taskDialogArea}
                initialScheduleId={taskDialogScheduleId}
                masterTasks={masterTasks}
                obAdmins={obAdmins}
                onOpenChange={setTaskDialogOpen}
                onTaskCreated={handleTaskCreated}
            />

            {/* Modal Preview QR */}
            <Dialog open={Boolean(qrPreview)} onOpenChange={(open) => !open && setQrPreview(null)}>
                <DialogContent className="sm:max-w-sm">
                    <DialogHeader>
                        <DialogTitle>{qrPreview?.name}</DialogTitle>
                        <DialogDescription>
                            {[qrPreview?.floor_or_building, qrPreview?.parent_name]
                                .filter(Boolean)
                                .join(' · ') || 'Stiker QR ruangan'}
                        </DialogDescription>
                    </DialogHeader>
                    {qrPreview && (
                        <div className="flex flex-col items-center gap-4 py-2">
                            <div className="rounded-xl border bg-white p-4">
                                <QRCodeSVG value={qrPreview.qr_token} size={200} level="M" />
                            </div>
                            <div className="w-full rounded-lg bg-slate-50 border px-3 py-2 text-center">
                                <p className="text-[11px] uppercase tracking-wider text-muted-foreground">Token UUID</p>
                                <p className="font-mono text-xs break-all text-slate-700">{qrPreview.qr_token}</p>
                            </div>
                            <div className="flex flex-wrap justify-center gap-2 w-full">
                                <Link href={`${route('admin.cleaning.areas.print-qr')}?ids=${qrPreview.id}`}>
                                    <Button variant="outline" size="sm" className="gap-1.5">
                                        <Printer className="h-3.5 w-3.5" />
                                        Cetak Stiker
                                    </Button>
                                </Link>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="gap-1.5 text-amber-700 border-amber-200 hover:bg-amber-50"
                                    onClick={() => handleRegenerateQr(qrPreview)}
                                >
                                    <RefreshCw className="h-3.5 w-3.5" />
                                    Regenerate QR
                                </Button>
                            </div>
                        </div>
                    )}
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
