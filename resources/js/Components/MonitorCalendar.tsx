import React, { useEffect, useState } from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Badge } from '@/Components/ui/badge';
import { Link } from '@inertiajs/react';
import { CalendarDays, Car, DoorOpen } from 'lucide-react';

export interface CalendarBookingItem {
  nama_aset: string;
  tipe: string;
  jam_mulai: string;
  jam_selesai: string;
  is_multi_day?: boolean;
  day_index?: number;
  total_days?: number;
  is_full_day?: boolean;
  waktu_hari_ini?: string;
  rentang_lengkap?: string;
  user: string;
  status: string;
  booking_id?: number;
  ticket_url?: string | null;
}

export interface CalendarDay {
  date: string;
  tanggal: string;
  bookings: CalendarBookingItem[];
}

interface MonitorCalendarProps {
  calendarData: CalendarDay[];
}

const isVehicleAsset = (tipe?: string, name?: string) => {
  const t = (tipe || '').toLowerCase();
  const n = (name || '').toLowerCase();

  if (t.includes('kendaraan') || t.includes('mobil') || t.includes('car') || t.includes('vehicle')) {
    return true;
  }

  const vehicleKeywords = ['panther', 'apv', 'grand max', 'elf', 'innova', 'avanza', 'xenia', 'mobil', 'bus', 'hiace'];

  return vehicleKeywords.some(keyword => n.includes(keyword));
};

const formatBookingStatus = (status: string) => {
  switch ((status || '').toLowerCase()) {
    case 'open':
      return 'Menunggu Persetujuan';
    case 'on_proses':
    case 'disetujui':
      return 'Disetujui';
    default:
      return status;
  }
};

const isApprovedStatus = (status: string) =>
  ['on_proses', 'disetujui', 'solve'].includes((status || '').toLowerCase());

export default function MonitorCalendar({ calendarData = [] }: MonitorCalendarProps) {
  const [selectedDate, setSelectedDate] = useState(
    calendarData.length > 0 ? calendarData[0].date : ''
  );

  useEffect(() => {
    if (calendarData.length === 0) {
      if (selectedDate !== '') setSelectedDate('');

      return;
    }

    if (!selectedDate) {
      const now = new Date();
      const todayStr = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
      const todayMatch = calendarData.find(d => d.date === todayStr);
      setSelectedDate(todayMatch ? todayMatch.date : calendarData[0].date);
    }
  }, [calendarData, selectedDate]);

  const activeDay = calendarData.find(d => d.date === selectedDate);

  return (
    <div className="space-y-4">
      <div className="flex items-center gap-3">
        <CalendarDays className="h-5 w-5 text-muted-foreground" />
        <Input
          type="date"
          value={selectedDate}
          onChange={e => setSelectedDate(e.target.value)}
          className="w-auto"
        />
        {activeDay && (
          <span className="text-sm text-muted-foreground">
            {activeDay.bookings.length} booking
          </span>
        )}
      </div>

      {calendarData.length > 0 && (
        <div className="flex flex-wrap gap-2">
          {calendarData.map(day => (
            <button
              key={day.date}
              onClick={() => setSelectedDate(day.date)}
              className={`px-3 py-1.5 rounded-lg text-sm border transition-colors ${
                day.date === selectedDate
                  ? 'bg-primary text-primary-foreground border-primary'
                  : 'bg-card hover:bg-accent border-border'
              }`}
            >
              <div className="font-medium">{day.tanggal}</div>
              <div className="text-xs opacity-70">{day.bookings.length} booking</div>
            </button>
          ))}
        </div>
      )}

      {activeDay && activeDay.bookings.length > 0 ? (
        <Card>
          <CardHeader>
            <CardTitle className="text-base">
              Booking — {activeDay.tanggal}
            </CardTitle>
          </CardHeader>
          <CardContent>
            <div className="overflow-x-auto">
              <table className="w-full text-left">
                <thead>
                  <tr className="border-b text-sm text-muted-foreground">
                    <th className="py-2 pr-4">Aset</th>
                    <th className="py-2 pr-4">Jam</th>
                    <th className="py-2 pr-4">Peminjam</th>
                    <th className="py-2">Status</th>
                  </tr>
                </thead>
                <tbody>
                  {activeDay.bookings.map((b, i) => (
                    <tr key={`${b.booking_id ?? b.nama_aset}-${i}`} className="border-b last:border-0">
                      <td className="py-2 pr-4">
                        <div className="flex items-center gap-2">
                          {isVehicleAsset(b.tipe, b.nama_aset)
                            ? <Car className="h-4 w-4 text-muted-foreground shrink-0" />
                            : <DoorOpen className="h-4 w-4 text-muted-foreground shrink-0" />
                          }
                          {b.ticket_url ? (
                            <Link
                              href={b.ticket_url}
                              className="rounded-sm font-medium text-blue-700 underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                            >
                              {b.nama_aset}
                              <span className="sr-only"> — buka tiket</span>
                            </Link>
                          ) : (
                            <span className="font-medium">{b.nama_aset}</span>
                          )}
                        </div>
                      </td>
                      <td className="py-2 pr-4 text-sm">
                        <div className="flex flex-wrap items-center gap-1.5">
                          <span className="font-medium">
                            {b.waktu_hari_ini || `${b.jam_mulai} — ${b.jam_selesai}`}
                          </span>
                          {b.is_multi_day && b.day_index != null && b.total_days != null && (
                            <Badge variant="outline" className="border-amber-300 bg-amber-50 text-[11px] font-semibold text-amber-800">
                              Hari {b.day_index}/{b.total_days}
                            </Badge>
                          )}
                        </div>
                        {b.is_multi_day && b.rentang_lengkap && (
                          <div className="text-xs text-muted-foreground mt-0.5">
                            Rentang: {b.rentang_lengkap}
                          </div>
                        )}
                      </td>
                      <td className="py-2 pr-4 text-sm">{b.user}</td>
                      <td className="py-2">
                        <Badge variant={isApprovedStatus(b.status) ? 'default' : 'secondary'}>
                          {formatBookingStatus(b.status)}
                        </Badge>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </CardContent>
        </Card>
      ) : selectedDate ? (
        <div className="text-center py-8 text-muted-foreground border rounded-lg">
          Tidak ada booking di tanggal ini.
        </div>
      ) : (
        <div className="text-center py-8 text-muted-foreground border rounded-lg">
          Pilih tanggal untuk melihat booking.
        </div>
      )}
    </div>
  );
}