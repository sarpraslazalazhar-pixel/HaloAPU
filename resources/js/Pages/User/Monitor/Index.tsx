import React from 'react';
import { Head } from '@inertiajs/react';
import UserLayout from '@/Layouts/UserLayout';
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

interface UserMonitorProps {
 assets: AssetData[];
 calendarData: CalendarDay[];
 alatPinjam?: AlatPinjamItem[];
 ketersediaanAlat?: KetersediaanAlatItem[];
 lastUpdated: string;
}

export default function UserMonitor({ assets, calendarData, alatPinjam = [], ketersediaanAlat = [], lastUpdated }: UserMonitorProps) {
 return (
 <UserLayout title="Live Monitor">
 <Head title="Live Monitor" />
 <div className="container mx-auto py-6">
 <MonitorGrid assets={assets} calendarData={calendarData || []} lastUpdated={lastUpdated} finishRouteName="tiket.selesaikan-booking" />
 <MonitorAlat items={alatPinjam} ketersediaan={ketersediaanAlat} canQuickAction={false} />
 </div>
 </UserLayout>
 );
}
