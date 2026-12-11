import React, { useState } from 'react';
import { Link, router, usePoll } from '@inertiajs/react';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { ConfirmDialog } from '@/Components/ConfirmDialog';
import { Car, DoorOpen, User, Clock, Grid3X3, CalendarDays, ExternalLink, CheckCircle2, AlertTriangle } from 'lucide-react';
import MonitorCalendar from '@/Components/MonitorCalendar';

interface AssetData {
  nama_aset: string;
  tipe: string;
  status: 'Tersedia' | 'Dipesan' | 'Sedang Dipakai' | 'Menunggu Persetujuan' | 'Selesai Digunakan';
  user: string | null;
  waktu_mulai?: string | null;
  waktu_selesai?: string | null;
  waktu?: string | null;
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

interface MonitorGridProps {
  assets: AssetData[];
  calendarData: CalendarDay[];
  lastUpdated: string;
  finishRouteName?: 'admin.tiket.selesaikan-booking' | 'tiket.selesaikan-booking';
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

const STATUS_COLORS = {
  'Tersedia': 'bg-green-500/10 border-green-500/30 ',
  'Dipesan': 'bg-yellow-500/10 border-yellow-500/30 ',
  'Sedang Dipakai': 'bg-red-500/10 border-red-500/30 ',
  'Menunggu Persetujuan': 'bg-blue-500/10 border-blue-500/30 ',
  'Selesai Digunakan': 'bg-slate-500/10 border-slate-500/30 ',
} satisfies Record<string, string>;

const STATUS_BADGE_COLORS = {
  'Tersedia': 'bg-green-500 text-white hover:bg-green-600',
  'Dipesan': 'bg-yellow-500 text-black hover:bg-yellow-600',
  'Sedang Dipakai': 'bg-red-500 text-white hover:bg-red-600',
  'Menunggu Persetujuan': 'bg-blue-500 text-white hover:bg-blue-600',
  'Selesai Digunakan': 'bg-slate-600 text-white hover:bg-slate-700',
} satisfies Record<string, string>;

export default function MonitorGrid({ assets = [], calendarData = [], lastUpdated, finishRouteName }: MonitorGridProps) {
  const [view, setView] = useState<'grid' | 'calendar'>('grid');
  const [finishTarget, setFinishTarget] = useState<AssetData | null>(null);

  usePoll(10000);

  if (view === 'calendar') {
    return (
      <div className="space-y-8">
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold">Monitor Langsung</h1>
            <p className="text-sm text-muted-foreground">
              Status diperbarui otomatis setiap 10 detik
            </p>
          </div>
          <div className="flex items-center gap-2">
            <Button
              size="sm"
              onClick={() => setView('grid')}
              className="bg-white hover:bg-gray-100 text-gray-700 border border-gray-200"
            >
              <Grid3X3 className="h-4 w-4 mr-1" /> Grid
            </Button>
            <Button
              size="sm"
              onClick={() => setView('calendar')}
              className={view === 'calendar'
                ? 'bg-amber-500 hover:bg-amber-600 text-white shadow-xs font-semibold'
                : 'bg-white hover:bg-gray-100 text-gray-700 border border-gray-200'
              }
            >
              <CalendarDays className="h-4 w-4 mr-1" /> Kalender
            </Button>
            <div className="flex items-center gap-2 text-sm text-muted-foreground ml-2">
              <div className="w-2 h-2 rounded-full bg-green-500 animate-pulse" />
              Terakhir: {lastUpdated}
            </div>
          </div>
        </div>
        <MonitorCalendar calendarData={calendarData} />
      </div>
    );
  }

  const groupedAssets: Record<string, AssetData[]> = {};

  for (const asset of assets) {
    const type = asset.tipe || 'Lainnya';

    if (!groupedAssets[type]) {
      groupedAssets[type] = [];
    }

    groupedAssets[type].push(asset);
  }

  const renderAssetCard = (asset: AssetData) => {
    const cardKey = `${asset.tipe}-${asset.nama_aset}`;

    const card = (
      <Card
        key={cardKey}
        className={`h-full border-2 transition-all duration-300 ${STATUS_COLORS[asset.status]}`}
      >
        <CardHeader className="pb-2">
          <div className="flex flex-col items-start gap-2">
            <div className="flex min-w-0 items-center gap-2">
              {isVehicleAsset(asset.tipe, asset.nama_aset)
                ? <Car className="h-5 w-5 shrink-0 text-muted-foreground" />
                : <DoorOpen className="h-5 w-5 shrink-0 text-muted-foreground" />
              }
              <CardTitle className="break-words text-base font-semibold">{asset.nama_aset}</CardTitle>
            </div>
            <Badge className={STATUS_BADGE_COLORS[asset.status]}>
              {asset.status}
            </Badge>
          </div>
        </CardHeader>
        <CardContent>
          {asset.status !== 'Tersedia' ? (
            <div className="space-y-1 text-sm">
              <div className="flex items-center gap-2">
                <User className="h-4 w-4 text-muted-foreground" />
                <span>{asset.user}</span>
              </div>
              <div className="flex items-center gap-2">
                <Clock className="h-4 w-4 text-muted-foreground" />
                <span>{asset.waktu}</span>
              </div>
              {asset.user_confirmation_label && (
                <div className="pt-1 space-y-1">
                  <Badge
                    variant="outline"
                    className={`gap-1 text-[11px] font-medium ${
                      asset.user_confirmation_status === 'confirmed_cancel'
                        ? 'border-amber-300 bg-amber-50 text-amber-900'
                        : 'border-emerald-300 bg-emerald-50 text-emerald-900'
                    }`}
                  >
                    {asset.user_confirmation_status === 'confirmed_cancel' ? (
                      <AlertTriangle className="h-3 w-3 text-amber-600" />
                    ) : (
                      <CheckCircle2 className="h-3 w-3 text-emerald-600" />
                    )}
                    <span>{asset.user_confirmation_label}</span>
                  </Badge>
                  {asset.user_confirmation_note && (
                    <p className="text-[11px] text-slate-600 line-clamp-2">
                      {asset.user_confirmation_note}
                    </p>
                  )}
                </div>
              )}
              {asset.ticket_url && (
                <div className="flex items-center gap-2 pt-1 font-medium text-blue-700">
                  <ExternalLink className="h-4 w-4" />
                  <span>Buka tiket</span>
                </div>
              )}
              {asset.can_finish_early && asset.ticket_id && finishRouteName && (
                <div className="pt-2">
                  <Button
                    type="button"
                    size="sm"
                    className="w-full bg-emerald-600 hover:bg-emerald-700 text-white text-xs gap-1.5"
                    onClick={(e) => {
                      e.preventDefault();
                      e.stopPropagation();
                      setFinishTarget(asset);
                    }}
                  >
                    <CheckCircle2 className="h-3.5 w-3.5" />
                    <span>Selesaikan Ruangan</span>
                  </Button>
                </div>
              )}
            </div>
          ) : (
            <p className="text-sm text-muted-foreground">
              Tidak ada booking saat ini
            </p>
          )}
        </CardContent>
      </Card>
    );

    if (asset.ticket_url) {
      return (
        <Link
          key={cardKey}
          href={asset.ticket_url}
          aria-label={`Buka tiket ${asset.nama_aset} (${asset.status})`}
          className="block h-full rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
        >
          {card}
        </Link>
      );
    }

    return card;
  };

  return (
    <div className="space-y-8">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold">Live Monitor</h1>
          <p className="text-sm text-muted-foreground">
            Status diperbarui otomatis setiap 10 detik
          </p>
        </div>
        <div className="flex items-center gap-2">
          <Button
            size="sm"
            onClick={() => setView('grid')}
            className={view === 'grid'
              ? 'bg-amber-500 hover:bg-amber-600 text-white shadow-xs font-semibold'
              : 'bg-white hover:bg-gray-100 text-gray-700 border border-gray-200'
            }
          >
            <Grid3X3 className="h-4 w-4 mr-1" /> Grid
          </Button>
          <Button
            size="sm"
            onClick={() => setView('calendar')}
            className="bg-white hover:bg-gray-100 text-gray-700 border border-gray-200"
          >
            <CalendarDays className="h-4 w-4 mr-1" /> Kalender
          </Button>
          <div className="flex items-center gap-2 text-sm text-muted-foreground ml-2">
            <div className="w-2 h-2 rounded-full bg-green-500 animate-pulse" />
            Terakhir: {lastUpdated}
          </div>
        </div>
      </div>

      {/* Legenda */}
      <div className="flex gap-4 flex-wrap">
        <div className="flex items-center gap-2">
          <div className="w-3 h-3 rounded-full bg-green-500" />
          <span className="text-sm">Tersedia</span>
        </div>
        <div className="flex items-center gap-2">
          <div className="w-3 h-3 rounded-full bg-blue-500" />
          <span className="text-sm">Menunggu Persetujuan</span>
        </div>
        <div className="flex items-center gap-2">
          <div className="w-3 h-3 rounded-full bg-yellow-500" />
          <span className="text-sm">Dipesan</span>
        </div>
        <div className="flex items-center gap-2">
          <div className="w-3 h-3 rounded-full bg-red-500" />
          <span className="text-sm">Sedang Dipakai</span>
        </div>
      </div>

      {Object.keys(groupedAssets).length > 0 ? (
        Object.entries(groupedAssets).map(([tipe, items]) => (
          <section key={tipe}>
            <h2 className="text-lg font-semibold mb-4 flex items-center gap-2 border-b pb-2">
              {isVehicleAsset(tipe) ? <Car className="h-5 w-5 text-primary" /> : <DoorOpen className="h-5 w-5 text-primary" />}
              <span className="bg-primary/10 text-primary px-2 py-1 rounded text-sm">{tipe}</span>
            </h2>
            <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
              {items.map(renderAssetCard)}
            </div>
          </section>
        ))
      ) : (
        <div className="text-center py-12 border rounded-lg bg-slate-50 ">
          <p className="text-muted-foreground">Tidak ada data aset untuk ditampilkan.</p>
        </div>
      )}

      {finishRouteName && (
        <ConfirmDialog
          open={finishTarget !== null}
          variant="default"
          onOpenChange={(open) => {
            if (!open) setFinishTarget(null);
          }}
          title="Selesaikan Pemakaian Ruangan?"
          message={
            finishTarget
              ? `Ruangan ${finishTarget.nama_aset} akan ditandai selesai sekarang dan statusnya di Live Monitor langsung kembali Tersedia. Lanjutkan?`
              : ''
          }
          confirmText="Ya, Selesaikan Ruangan"
          cancelText="Batal"
          onConfirm={() => {
            if (!finishTarget?.ticket_id) return;

            router.post(
              route(finishRouteName, finishTarget.ticket_id),
              {},
              {
                preserveScroll: true,
                onSuccess: () => setFinishTarget(null),
                onFinish: () => setFinishTarget(null),
              },
            );
          }}
        />
      )}
    </div>
  );
}