import React, { useMemo, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import UserLayout from '@/Layouts/UserLayout';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { DataTable } from '@/Components/DataTable';
import { Pagination } from '@/Components/Pagination';
import { StatusBadge } from '@/Components/StatusBadge';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { ReportReturnEquipmentModal, type EquipmentLoanModalTarget } from '@/Components/EquipmentLoanModals';
import { Search, X, ExternalLink, Layers, PackageCheck, Building2, Car, CheckCircle2, ListFilter } from 'lucide-react';
import { useTicketListRealtime } from '@/hooks/useTicketListRealtime';
import { formatDateId, formatTicketId } from '@/lib/utils';
import { motion, AnimatePresence } from 'framer-motion';
import Swal from 'sweetalert2';
import type { BookingSummary, EquipmentLoanSummary } from '@/types';

interface RiwayatTicket {
  id: number;
  formatted_id?: string;
  status: string;
  created_at: string;
  assignment_queued_at?: string | null;
  diserahkan_at?: string | null;
  pengembalian_diajukan_at?: string | null;
  dikembalikan_at?: string | null;
  unit?: { nama_unit?: string } | null;
  sub_unit?: { nama_layanan?: string; wajib_kembali?: boolean } | null;
  booking?: { id?: number; nama_aset?: string; tipe?: string; status?: string; tanggal_mulai?: string; tanggal_selesai?: string } | null;
  is_equipment_loan?: boolean;
  loan_summary?: EquipmentLoanSummary | null;
  can_lapor_kembali?: boolean;
  booking_summary?: BookingSummary | null;
  can_finish_booking_early?: boolean;
}

interface RiwayatProps {
  tickets: any;
  filters: any;
  statuses: string[];
  currentTab?: 'semua' | 'peminjaman_fasilitas';
  facilityType?: 'semua' | 'alat' | 'monitor';
  facilityStage?: 'aktif' | 'riwayat' | 'semua';
  tabCounts?: {
    semua?: number;
    peminjaman_fasilitas?: number;
  };
  pollSignature?: string;
}

const FACILITY_TYPES = [
  { key: 'semua', label: 'Semua' },
  { key: 'alat', label: 'Peminjaman Alat' },
  { key: 'monitor', label: 'Ruangan & Kendaraan' },
] as const;

const FACILITY_STAGES = [
  { key: 'aktif', label: 'Aktif / Berjalan' },
  { key: 'riwayat', label: 'Riwayat Selesai' },
  { key: 'semua', label: 'Semua' },
] as const;

function resolveBookingBadgeStyle(statusLabel?: string): string {
  switch (statusLabel) {
    case 'Sedang Dipakai':
      return 'bg-amber-100 text-amber-800 border-amber-200';
    case 'Dipesan':
      return 'bg-sky-100 text-sky-800 border-sky-200';
    case 'Selesai Digunakan':
      return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    case 'Ditolak':
    case 'Dibatalkan':
      return 'bg-rose-100 text-rose-800 border-rose-200';
    default:
      return 'bg-slate-100 text-slate-700 border-slate-200';
  }
}

function resolveLoanBadgeStyle(statusPinjam?: string): string {
  switch (statusPinjam) {
    case 'Dikembalikan':
      return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    case 'Menunggu Konfirmasi Kembali':
      return 'bg-indigo-100 text-indigo-800 border-indigo-200';
    case 'Belum Dikembalikan':
      return 'bg-rose-100 text-rose-800 border-rose-200';
    case 'Sedang Dipinjam':
      return 'bg-sky-100 text-sky-800 border-sky-200';
    case 'Menunggu Diserahkan':
      return 'bg-amber-100 text-amber-800 border-amber-200';
    default:
      return 'bg-purple-100 text-purple-800 border-purple-200';
  }
}

export default function Riwayat({
  tickets,
  filters,
  statuses,
  currentTab = 'semua',
  facilityType = 'semua',
  facilityStage = 'aktif',
  tabCounts,
  pollSignature,
}: RiwayatProps) {
  const { auth } = usePage<{ auth?: { user?: { id?: number } } }>().props;
  const currentUserId = auth?.user?.id ?? null;

  const [showFilter, setShowFilter] = useState(false);
  const [statusFilter, setStatusFilter] = useState<string[]>(filters?.status || []);
  const [dateFrom, setDateFrom] = useState(filters?.date_from || '');
  const [dateTo, setDateTo] = useState(filters?.date_to || '');
  const [search, setSearch] = useState(filters?.search || '');
  const [reportModalTicket, setReportModalTicket] = useState<EquipmentLoanModalTarget | null>(null);
  const [finishTargetTicket, setFinishTargetTicket] = useState<RiwayatTicket | null>(null);
  const [finishNote, setFinishNote] = useState('');
  const [finishingBooking, setFinishingBooking] = useState(false);

  const isFacilityTab = currentTab === 'peminjaman_fasilitas';
  const currentPage = Number(tickets?.current_page ?? 1);

  const currentTicketIds = useMemo(() => {
    const list = Array.isArray(tickets?.data) ? tickets.data : [];

    return list.map((item: RiwayatTicket) => item.id);
  }, [tickets?.data]);

  const currentTabKey = useMemo(
    () => `${currentTab}|${facilityType}|${facilityStage}|${currentPage}|${JSON.stringify(filters ?? {})}`,
    [currentTab, facilityType, facilityStage, currentPage, filters]
  );

  const {
    newlyArrivedIds,
    hasNewerOnFirstPage,
    clearNewerBanner,
  } = useTicketListRealtime({
    pollUrl: route('tiket.riwayat.poll'),
    pollSignature,
    onlyProps: ['tickets', 'tabCounts', 'pollSignature'],
    currentPage,
    currentTicketIds,
    currentTabKey,
    userId: currentUserId,
    paused: Boolean(reportModalTicket || finishTargetTicket),
  });

  const defaultColumns = [
    {
      key: 'id',
      header: 'No. Tiket',
      render: (t: RiwayatTicket) => (
        <div className="flex flex-wrap items-center gap-1.5">
          <span>{`#TKT-${formatTicketId(t.id)}`}</span>
          {newlyArrivedIds.includes(t.id) && (
            <span className="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-800">
              Baru masuk
            </span>
          )}
        </div>
      ),
    },
    { key: 'unit', header: 'Unit', render: (t: RiwayatTicket) => t.unit?.nama_unit || '-' },
    {
      key: 'sub_unit',
      header: 'Layanan',
      render: (t: RiwayatTicket) => (
        <div className="space-y-0.5">
          <span>{t.sub_unit?.nama_layanan || '-'}</span>
          {t.assignment_queued_at && (
            <span className="block text-[11px] font-medium text-amber-700">Menunggu giliran petugas</span>
          )}
        </div>
      ),
    },
    { key: 'status', header: 'Status', render: (t: RiwayatTicket) => <StatusBadge status={t.status} /> },
    { key: 'created_at', header: 'Tanggal', render: (t: RiwayatTicket) => new Date(t.created_at).toLocaleDateString('id-ID') },
    {
      key: 'aksi',
      header: 'Aksi',
      render: (t: RiwayatTicket) => (
        <Link href={route('tiket.show', t.id)} className="text-blue-600 hover:underline inline-flex items-center gap-1 text-sm font-medium">
          Lihat Detail <ExternalLink className="w-3.5 h-3.5" />
        </Link>
      ),
    },
  ];

  const visitWithParams = (overrides: Record<string, any> = {}) => {
    const nextTab = overrides.tab ?? currentTab;
    const nextType = overrides.facility_type ?? facilityType;
    const nextStage = overrides.facility_stage ?? facilityStage;
    const nextSearch = overrides.search !== undefined ? overrides.search : search;

    const data: Record<string, any> = {
      tab: nextTab,
      date_from: dateFrom || undefined,
      date_to: dateTo || undefined,
      search: nextSearch || undefined,
    };

    if (nextTab === 'peminjaman_fasilitas') {
      data.facility_type = nextType;
      data.facility_stage = nextStage;
    } else if (statusFilter.length > 0) {
      data.status = statusFilter;
    }

    router.get(route('tiket.riwayat'), data, {
      preserveState: true,
      preserveScroll: true,
    });
  };

  const changeTab = (nextTab: 'semua' | 'peminjaman_fasilitas') => {
    if (nextTab === currentTab) return;
    if (nextTab === 'peminjaman_fasilitas') {
      visitWithParams({ tab: nextTab, facility_type: 'semua', facility_stage: 'aktif' });
    } else {
      visitWithParams({ tab: nextTab });
    }
  };

  const toggleStatus = (s: string) => {
    const next = statusFilter.includes(s)
      ? statusFilter.filter(x => x !== s)
      : [...statusFilter, s];

    setStatusFilter(next);
  };

  const applyFilter = () => {
    visitWithParams();
  };

  const resetFilter = () => {
    setStatusFilter([]);
    setDateFrom('');
    setDateTo('');
    setSearch('');
    router.get(
      route('tiket.riwayat'),
      currentTab === 'peminjaman_fasilitas'
        ? { tab: 'peminjaman_fasilitas', facility_type: 'semua', facility_stage: 'aktif' }
        : { tab: 'semua' },
      { preserveState: true, preserveScroll: true }
    );
  };

  const openReportReturnModal = (t: RiwayatTicket) => {
    setReportModalTicket({
      id: t.id,
      formatted_id: t.formatted_id || formatTicketId(t.id),
      borrowerName: 'Anda',
      equipmentText: t.loan_summary?.alat_text && t.loan_summary.alat_text !== '-'
        ? t.loan_summary.alat_text
        : (t.sub_unit?.nama_layanan || 'Peminjaman Alat'),
      scheduleText: t.loan_summary?.rentang_waktu || undefined,
      hasHandedOver: Boolean(t.diserahkan_at),
    });
  };

  const submitFinishBookingEarly = (e: React.FormEvent) => {
    e.preventDefault();
    if (!finishTargetTicket || finishingBooking) return;

    setFinishingBooking(true);
    router.post(
      route('tiket.selesaikan-booking', finishTargetTicket.id),
      { catatan: finishNote || undefined },
      {
        preserveScroll: true,
        onSuccess: (page: any) => {
          setFinishingBooking(false);
          const flashError = page?.props?.flash?.error;
          if (flashError) {
            Swal.fire({
              title: 'Gagal Menyelesaikan',
              text: flashError,
              icon: 'error',
              confirmButtonColor: '#ef4444',
            });
            return;
          }
          setFinishTargetTicket(null);
          setFinishNote('');
          Swal.fire({
            title: 'Ruangan Diselesaikan!',
            text: 'Status ruangan kini langsung Tersedia di Live Monitor.',
            icon: 'success',
            confirmButtonColor: '#059669',
            timer: 2200,
            showConfirmButton: false,
          });
        },
        onError: (errs) => {
          setFinishingBooking(false);
          const firstMsg = Object.values(errs)[0] || 'Gagal menyelesaikan pemakaian ruangan.';
          Swal.fire({
            title: 'Gagal Menyelesaikan',
            text: String(firstMsg),
            icon: 'error',
            confirmButtonColor: '#ef4444',
          });
        },
        onFinish: () => setFinishingBooking(false),
      }
    );
  };

  const facilityColumns = [
    {
      key: 'id',
      header: 'Tiket & Jenis',
      render: (t: RiwayatTicket) => {
        const isRoom = t.booking_summary?.is_room;
        const isVehicle = Boolean(t.booking_summary && !t.booking_summary.is_room);

        return (
          <div className="space-y-1.5">
            <div className="flex flex-wrap items-center gap-1.5 font-mono text-xs font-semibold text-slate-800">
              <span>#TKT-{formatTicketId(t.id)}</span>
              {newlyArrivedIds.includes(t.id) && (
                <span className="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-100 px-2 py-0.5 font-sans text-[10px] font-semibold text-emerald-800">
                  Baru masuk
                </span>
              )}
            </div>
            <div className="flex flex-wrap items-center gap-1">
              <StatusBadge status={t.status} />
              {t.is_equipment_loan && (
                <span className="inline-flex items-center gap-1 rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-medium text-indigo-700 border border-indigo-200">
                  <PackageCheck className="w-3 h-3" /> Pinjam Alat
                </span>
              )}
              {isRoom && (
                <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700 border border-emerald-200">
                  <Building2 className="w-3 h-3" /> Ruangan
                </span>
              )}
              {isVehicle && (
                <span className="inline-flex items-center gap-1 rounded-full bg-sky-50 px-2 py-0.5 text-[11px] font-medium text-sky-700 border border-sky-200">
                  <Car className="w-3 h-3" /> Kendaraan
                </span>
              )}
            </div>
          </div>
        );
      },
    },
    {
      key: 'aset',
      header: 'Alat / Fasilitas & Jadwal',
      render: (t: RiwayatTicket) => {
        const assetTitle = t.is_equipment_loan
          ? (t.loan_summary?.alat_text && t.loan_summary.alat_text !== '-' ? t.loan_summary.alat_text : (t.sub_unit?.nama_layanan || 'Peminjaman Alat'))
          : (t.booking_summary?.nama_aset || t.sub_unit?.nama_layanan || '-');
        const scheduleText = t.is_equipment_loan
          ? (t.loan_summary?.rentang_waktu || '-')
          : (t.booking_summary?.waktu || '-');

        return (
          <div className="space-y-1 max-w-xs">
            <p className="font-semibold text-slate-900 text-sm">{assetTitle}</p>
            <p className="text-xs text-slate-500">{t.sub_unit?.nama_layanan || t.unit?.nama_unit || '-'}</p>
            <p className="text-xs text-slate-600">Jadwal: {scheduleText}</p>
          </div>
        );
      },
    },
    {
      key: 'status_fasilitas',
      header: 'Status Pemakaian / Pinjam',
      render: (t: RiwayatTicket) => (
        <div className="space-y-1.5 text-xs">
          {t.is_equipment_loan && t.loan_summary && (
            <>
              <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border ${resolveLoanBadgeStyle(t.loan_summary.status_peminjaman)}`}>
                {t.loan_summary.status_peminjaman}
              </span>
              {t.diserahkan_at && (
                <div className="text-slate-600">
                  Diberikan: <span className="font-medium">{formatDateId(t.diserahkan_at)}</span>
                </div>
              )}
              {t.pengembalian_diajukan_at && !t.dikembalikan_at && (
                <div className="text-indigo-700 font-medium">
                  Laporan kembali dikirim ({formatDateId(t.pengembalian_diajukan_at)})
                </div>
              )}
              {t.dikembalikan_at && (
                <div className="text-emerald-700">
                  Dikembalikan: <span className="font-medium">{formatDateId(t.dikembalikan_at)}</span>
                </div>
              )}
            </>
          )}
          {!t.is_equipment_loan && t.booking_summary && (
            <>
              <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border ${resolveBookingBadgeStyle(t.booking_summary.status_label)}`}>
                {t.booking_summary.status_label}
              </span>
              {t.booking_summary.is_active_now && t.booking_summary.is_room && (
                <div className="text-amber-700 font-medium">Sedang berlangsung — bisa diselesaikan lebih awal</div>
              )}
            </>
          )}
        </div>
      ),
    },
    {
      key: 'aksi',
      header: 'Aksi',
      render: (t: RiwayatTicket) => (
        <div className="flex flex-wrap items-center gap-2">
          {t.is_equipment_loan && t.can_lapor_kembali && Boolean(t.diserahkan_at) && (
            <Button
              type="button"
              size="sm"
              className="bg-indigo-600 hover:bg-indigo-700 text-white"
              onClick={() => openReportReturnModal(t)}
            >
              <PackageCheck className="w-3.5 h-3.5 mr-1" /> Kembalikan Alat
            </Button>
          )}
          {t.can_finish_booking_early && (
            <Button
              type="button"
              size="sm"
              className="bg-emerald-600 hover:bg-emerald-700 text-white"
              onClick={() => {
                setFinishNote('');
                setFinishTargetTicket(t);
              }}
            >
              <CheckCircle2 className="w-3.5 h-3.5 mr-1" /> Selesaikan Ruangan
            </Button>
          )}
          <Link href={route('tiket.show', t.id)}>
            <Button type="button" variant="outline" size="sm">
              <ExternalLink className="w-3.5 h-3.5 mr-1" /> Detail
            </Button>
          </Link>
        </div>
      ),
    },
  ];

  return (
    <UserLayout title="Riwayat Tiket">
      <div className="max-w-6xl mx-auto py-8 px-4">
        <Head title="Riwayat Tiket" />

        <div className="flex flex-wrap justify-between items-center gap-3 mb-6">
          <h1 className="text-2xl font-bold">Tiket Saya</h1>
          <div className="flex flex-wrap gap-2">
            <motion.div whileTap={{ scale: 0.95 }}>
              <Button variant="outline" onClick={() => setShowFilter(!showFilter)}>
                <ListFilter className="h-4 w-4 mr-2" />
                Filter
              </Button>
            </motion.div>
            <Link href={route('tiket.bulk.create')}>
              <motion.div whileTap={{ scale: 0.95 }}>
                <Button variant="outline">
                  <Layers className="h-4 w-4 mr-2" />
                  Ajukan Banyak
                </Button>
              </motion.div>
            </Link>
            <Link href={route('tiket.create')}>
              <motion.div whileTap={{ scale: 0.95 }}>
                <Button>Buat Tiket Baru</Button>
              </motion.div>
            </Link>
          </div>
        </div>

        {/* Tab Switcher */}
        <div className="flex flex-wrap gap-2 mb-5 border-b border-slate-200">
          <button
            type="button"
            onClick={() => changeTab('semua')}
            className={`flex items-center gap-2 px-4 py-2.5 text-sm font-medium border-b-2 -mb-px transition-colors ${
              currentTab === 'semua'
                ? 'border-primary text-primary'
                : 'border-transparent text-slate-500 hover:text-slate-800'
            }`}
          >
            <span>Semua Tiket</span>
            <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-700">
              {tabCounts?.semua ?? 0}
            </span>
          </button>
          <button
            type="button"
            onClick={() => changeTab('peminjaman_fasilitas')}
            className={`flex items-center gap-2 px-4 py-2.5 text-sm font-medium border-b-2 -mb-px transition-colors ${
              currentTab === 'peminjaman_fasilitas'
                ? 'border-primary text-primary'
                : 'border-transparent text-slate-500 hover:text-slate-800'
            }`}
          >
            <PackageCheck className="w-4 h-4" />
            <span>Peminjaman &amp; Fasilitas</span>
            {(tabCounts?.peminjaman_fasilitas ?? 0) > 0 && (
              <span className="rounded-full bg-indigo-100 px-2 py-0.5 text-xs font-semibold text-indigo-700">
                {tabCounts?.peminjaman_fasilitas}
              </span>
            )}
          </button>
        </div>

        {isFacilityTab && (
          <div className="mb-4 space-y-2.5 rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
            <div className="flex flex-wrap items-center gap-2">
              <span className="text-xs font-semibold text-slate-600 mr-1">Kategori:</span>
              {FACILITY_TYPES.map(({ key, label }) => {
                const active = facilityType === key;
                return (
                  <button
                    key={key}
                    type="button"
                    onClick={() => visitWithParams({ tab: 'peminjaman_fasilitas', facility_type: key })}
                    className={`rounded-full border px-3 py-1 text-xs font-semibold transition-colors ${
                      active
                        ? 'border-indigo-600 bg-indigo-600 text-white'
                        : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-100'
                    }`}
                  >
                    {label}
                  </button>
                );
              })}
            </div>
            <div className="flex flex-wrap items-center gap-2">
              <span className="text-xs font-semibold text-slate-600 mr-1">Status:</span>
              {FACILITY_STAGES.map(({ key, label }) => {
                const active = facilityStage === key;
                return (
                  <button
                    key={key}
                    type="button"
                    onClick={() => visitWithParams({ tab: 'peminjaman_fasilitas', facility_stage: key })}
                    className={`rounded-full border px-3 py-1 text-xs font-semibold transition-colors ${
                      active
                        ? 'border-teal-600 bg-teal-600 text-white'
                        : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-100'
                    }`}
                  >
                    {label}
                  </button>
                );
              })}
            </div>
          </div>
        )}

        {/* Search Bar */}
        <div className="relative w-full max-w-md mb-4">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
          <input
            type="text"
            value={search}
            onChange={e => setSearch(e.target.value)}
            onKeyDown={e => e.key === 'Enter' && applyFilter()}
            placeholder={isFacilityTab ? 'Cari ID tiket, alat, ruangan, kendaraan...' : 'Cari ID tiket, layanan...'}
            className="w-full rounded-md border border-input bg-transparent pl-9 pr-8 py-2 text-sm"
          />
          {search && (
            <button
              onClick={() => {
                setSearch('');
                visitWithParams({ search: '' });
              }}
              className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
            >
              <X className="h-4 w-4" />
            </button>
          )}
        </div>

        <AnimatePresence>
          {showFilter && (
            <motion.div
              initial={{ opacity: 0, height: 0, overflow: 'hidden' }}
              animate={{ opacity: 1, height: 'auto', overflow: 'visible' }}
              exit={{ opacity: 0, height: 0, overflow: 'hidden' }}
              transition={{ type: 'spring', stiffness: 350, damping: 28 }}
              className="mb-6"
            >
              <Card>
                <CardHeader>
                  <div className="flex items-center justify-between">
                    <CardTitle>Filter</CardTitle>
                    <Button variant="ghost" size="sm" onClick={resetFilter}>
                      <X className="h-4 w-4 mr-1" /> Reset
                    </Button>
                  </div>
                </CardHeader>
                <CardContent>
                  <div className="space-y-4">
                    {!isFacilityTab && (
                      <div>
                        <Label>Status</Label>
                        <div className="flex flex-wrap gap-2 mt-1">
                          {statuses.map(s => {
                            const labels: any = { open: 'Baru', on_proses: 'Diproses', pending: 'Tertunda', solve: 'Selesai', reject: 'Ditolak', dibatalkan: 'Dibatalkan', waiting_approval: 'Menunggu Review', need_revision: 'Butuh Revisi' };
                            const isSelected = statusFilter.includes(s);

                            return (
                              <motion.div
                                key={s}
                                whileHover={{ scale: 1.05 }}
                                whileTap={{ scale: 0.92 }}
                              >
                                <Badge
                                  variant={isSelected ? 'default' : 'outline'}
                                  className="cursor-pointer select-none transition-colors"
                                  onClick={() => toggleStatus(s)}
                                >
                                  {labels[s] || s}
                                </Badge>
                              </motion.div>
                            );
                          })}
                        </div>
                      </div>
                    )}
                    <div className="flex flex-wrap gap-4">
                      <div>
                        <Label>Dari Tanggal</Label>
                        <Input
                          type="date"
                          value={dateFrom}
                          onChange={e => setDateFrom(e.target.value)}
                          className="mt-1"
                        />
                      </div>
                      <div>
                        <Label>Sampai Tanggal</Label>
                        <Input
                          type="date"
                          value={dateTo}
                          onChange={e => setDateTo(e.target.value)}
                          className="mt-1"
                        />
                      </div>
                    </div>
                    <motion.div whileTap={{ scale: 0.95 }} className="inline-block">
                      <Button onClick={applyFilter}>Terapkan Filter</Button>
                    </motion.div>
                  </div>
                </CardContent>
              </Card>
            </motion.div>
          )}
        </AnimatePresence>

        <Card className="shadow-sm border-slate-200/80">
          <CardHeader>
            <CardTitle>
              {isFacilityTab ? 'Peminjaman Alat, Ruangan & Kendaraan Kamu' : 'Daftar Tiket Kamu'}
            </CardTitle>
          </CardHeader>
          <CardContent>
            {hasNewerOnFirstPage && currentPage > 1 && (
              <div className="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs sm:text-sm text-emerald-900">
                <span>Ada tiket baru atau pembaruan di halaman 1.</span>
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  className="h-8 border-emerald-300 bg-white text-emerald-800 hover:bg-emerald-100"
                  onClick={() => {
                    clearNewerBanner();
                    visitWithParams();
                  }}
                >
                  Lihat halaman 1
                </Button>
              </div>
            )}
            <DataTable
              columns={isFacilityTab ? facilityColumns : defaultColumns}
              data={tickets.data || []}
              keyExtractor={(t: RiwayatTicket) => t.id}
              rowClassName={(t: RiwayatTicket) =>
                newlyArrivedIds.includes(t.id)
                  ? 'bg-emerald-50/90 hover:bg-emerald-100/70 [&_td:first-child]:shadow-[inset_3px_0_0_0_#10b981] transition-colors'
                  : undefined
              }
              emptyMessage={
                isFacilityTab
                  ? 'Belum ada peminjaman alat, ruangan, atau kendaraan pada filter ini.'
                  : 'Belum ada tiket yang diajukan.'
              }
            />
            <Pagination links={tickets.links} />
          </CardContent>
        </Card>
      </div>

      <ReportReturnEquipmentModal
        open={reportModalTicket !== null}
        onOpenChange={(open) => {
          if (!open) setReportModalTicket(null);
        }}
        ticket={reportModalTicket}
        submitRouteName="tiket.lapor-kembali-alat"
      />

      <Dialog
        open={finishTargetTicket !== null}
        onOpenChange={(open) => {
          if (!open && !finishingBooking) {
            setFinishTargetTicket(null);
            setFinishNote('');
          }
        }}
      >
        <DialogContent className="max-w-md">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2 text-base font-semibold">
              <CheckCircle2 className="w-5 h-5 text-emerald-600" />
              Selesaikan Pemakaian Ruangan?
            </DialogTitle>
            <DialogDescription>
              {finishTargetTicket?.booking_summary
                ? `Ruangan ${finishTargetTicket.booking_summary.nama_aset} akan langsung ditandai selesai dan kembali Tersedia di Live Monitor.`
                : 'Ruangan akan langsung ditandai selesai dan kembali Tersedia di Live Monitor.'}
            </DialogDescription>
          </DialogHeader>
          <form onSubmit={submitFinishBookingEarly} className="space-y-4">
            <div>
              <Label htmlFor="finish-room-note" className="text-xs font-semibold text-slate-700">
                Catatan <span className="text-slate-400 font-normal">(Opsional)</span>
              </Label>
              <textarea
                id="finish-room-note"
                rows={3}
                maxLength={500}
                value={finishNote}
                onChange={(e) => setFinishNote(e.target.value)}
                placeholder="Contoh: Rapat selesai lebih cepat, AC dan lampu sudah dimatikan."
                className="mt-1 w-full rounded-lg border border-slate-200 p-2.5 text-xs focus:outline-none focus:ring-1 focus:ring-emerald-500"
              />
            </div>
            <DialogFooter>
              <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={finishingBooking}
                onClick={() => setFinishTargetTicket(null)}
              >
                Batal
              </Button>
              <Button
                type="submit"
                size="sm"
                disabled={finishingBooking}
                className="bg-emerald-600 hover:bg-emerald-700 text-white"
              >
                {finishingBooking ? 'Menyimpan...' : 'Ya, Selesaikan Ruangan'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </UserLayout>
  );
}
