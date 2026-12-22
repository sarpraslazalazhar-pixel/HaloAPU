import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { QRCodeSVG } from 'qrcode.react';
import { Button } from '@/Components/ui/button';
import { ArrowLeft, Printer } from 'lucide-react';

interface PrintableArea {
    id: number;
    name: string;
    parent_name: string | null;
    code: string | null;
    floor_or_building: string | null;
    qr_token: string;
}

interface Props {
    areas: PrintableArea[];
    floors: string[];
    selectedFloor: string;
}

export default function CleaningPrintQr({ areas, floors, selectedFloor }: Props) {
    const [columns, setColumns] = useState<2 | 3 | 4>(3);

    const gridClass = columns === 2
        ? 'grid-cols-2'
        : columns === 4
            ? 'grid-cols-4'
            : 'grid-cols-3';

    const qrSize = columns === 2 ? 172 : columns === 4 ? 112 : 140;

    return (
        <div className="min-h-screen bg-slate-100 print:bg-white">
            <Head title="Cetak Stiker QR Kebersihan OB" />

            <style>{`
                @media print {
                    @page {
                        size: A4 portrait;
                        margin: 10mm;
                    }
                    body {
                        background: #ffffff !important;
                        -webkit-print-color-adjust: exact;
                        print-color-adjust: exact;
                    }
                }
            `}</style>

            <div className="print:hidden sticky top-0 z-10 border-b bg-white px-4 py-3 shadow-sm">
                <div className="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <Link href={route('admin.cleaning.areas.index')}>
                            <Button variant="outline" size="sm" className="gap-1.5">
                                <ArrowLeft className="h-4 w-4" />
                                Kembali
                            </Button>
                        </Link>
                        <div>
                            <h1 className="text-sm font-semibold text-slate-900">
                                Pratinjau Cetak Stiker QR ({areas.length} ruangan)
                            </h1>
                            <p className="text-xs text-muted-foreground">Ukuran kertas disarankan A4 Portrait, skala 100%.</p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <select
                            aria-label="Filter lantai"
                            value={selectedFloor}
                            onChange={(e) => {
                                const val = e.target.value;

                                router.get(
                                    route('admin.cleaning.areas.print-qr'),
                                    val ? { floor: val } : {},
                                    { preserveState: false }
                                );
                            }}
                            className="h-8 rounded-md border border-input bg-background px-2.5 text-xs"
                        >
                            <option value="">Semua Gedung/Lantai</option>
                            {floors.map((f) => (
                                <option key={f} value={f}>{f}</option>
                            ))}
                        </select>

                        <select
                            aria-label="Jumlah kolom cetak"
                            value={columns}
                            onChange={(e) => {
                                const parsed = Number(e.target.value);

                                if (parsed === 2 || parsed === 3 || parsed === 4) {
                                    setColumns(parsed);
                                }
                            }}
                            className="h-8 rounded-md border border-input bg-background px-2.5 text-xs"
                        >
                            <option value={2}>2 kolom / baris</option>
                            <option value={3}>3 kolom / baris</option>
                            <option value={4}>4 kolom / baris</option>
                        </select>

                        <Button size="sm" onClick={() => window.print()} className="gap-1.5 bg-sky-600 hover:bg-sky-700 text-white">
                            <Printer className="h-4 w-4" />
                            Cetak Sekarang
                        </Button>
                    </div>
                </div>
            </div>

            <div className="mx-auto max-w-5xl p-6 print:max-w-none print:p-0">
                {areas.length === 0 ? (
                    <div className="rounded-xl border border-dashed bg-white p-12 text-center text-sm text-muted-foreground">
                        Tidak ada ruangan aktif yang dipilih untuk dicetak.
                    </div>
                ) : (
                    <div className={`grid ${gridClass} gap-4 print:gap-3`}>
                        {areas.map((area) => (
                            <div
                                key={area.id}
                                className="flex flex-col items-center justify-between rounded-xl border-2 border-slate-800 bg-white p-4 text-center break-inside-avoid print:border print:border-slate-700 print:rounded-lg print:p-3"
                            >
                                <div className="w-full border-b border-slate-200 pb-2 mb-3">
                                    <p className="text-[10px] font-bold uppercase tracking-[0.2em] text-sky-700">
                                        HaloAPU · Kebersihan OB
                                    </p>
                                    {area.floor_or_building && (
                                        <p className="text-[10px] text-slate-500 mt-0.5 truncate">{area.floor_or_building}</p>
                                    )}
                                </div>

                                <div className="bg-white p-1">
                                    <QRCodeSVG value={area.qr_token} size={qrSize} level="M" />
                                </div>

                                <div className="mt-3 w-full">
                                    {area.parent_name && (
                                        <p className="text-[10px] text-slate-500 truncate">{area.parent_name}</p>
                                    )}
                                    <p className="text-sm font-bold text-slate-900 leading-tight">{area.name}</p>
                                    {area.code && (
                                        <p className="mt-1 inline-block rounded bg-slate-100 px-2 py-0.5 font-mono text-[10px] font-semibold text-slate-700">
                                            {area.code}
                                        </p>
                                    )}
                                    <p className="mt-2 text-[9px] text-slate-500">
                                        Pindai dengan aplikasi HaloAPU Mobile
                                    </p>
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </div>
    );
}
