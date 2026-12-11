import React from 'react';
import { Head } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import MonitorGrid from '@/Components/MonitorGrid';
import MonitorAlat, { AlatPinjamItem, KetersediaanAlatItem } from '@/Components/MonitorAlat';

interface AssetData {
  nama_aset: string;
  tipe: 'ruang' | 'kendaraan';
  status: 'Tersedia' | 'Dipesan' | 'Sedang Dipakai' | 'Menunggu Persetujuan' | 'Selesai Digunakan';
  user: string | null;
  waktu_mulai: string | null;
  waktu_selesai: string | null;
  booking_id: number | null;
  ticket_id?: number | null;
  can_finish_early?: boolean;
  user_confirmation_status?: string | null;
  user_confirmation_label?: string | null;
  user_confirmation_note?: string | null;
  ticket_url?: string | null;
}

interface CalendarDay {
 date: string;
 tanggal: string;
 bookings: {
 nama_aset: string;
 tipe: string;
 jam_mulai: string;
 jam_selesai: string;
  user: string;
  status: string;
  ticket_url?: string | null;
 }[];
}

interface AdminMonitorProps {
 assets: AssetData[];
 calendarData: CalendarDay[];
 alatPinjam?: AlatPinjamItem[];
 ketersediaanAlat?: KetersediaanAlatItem[];
 lastUpdated: string;
}

export default function AdminMonitor({ assets, calendarData, alatPinjam = [], ketersediaanAlat = [], lastUpdated }: AdminMonitorProps) {
 return (
 <AdminLayout title="Live Monitor">
 <Head title="Live Monitor" />
 <div className="container mx-auto py-6">
 <MonitorGrid assets={assets} calendarData={calendarData || []} lastUpdated={lastUpdated} finishRouteName="admin.tiket.selesaikan-booking" />
 <MonitorAlat items={alatPinjam} ketersediaan={ketersediaanAlat} canQuickAction={true} />
 </div>
 </AdminLayout>
 );
}
