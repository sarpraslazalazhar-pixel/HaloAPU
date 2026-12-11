import React, { useState, useEffect } from 'react';
import axios from 'axios';
import toast from 'react-hot-toast';
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from '@/Components/ui/dialog';
import { Button } from '@/Components/ui/button';
import { Globe, PlusCircle } from 'lucide-react';

export interface PlatformOption {
  value: string;
  label: string;
}

export interface OperatorOption {
  id: number;
  name: string;
  username: string;
}

interface StoreItemResponse {
  message?: string;
}

interface ApiErrorResponse {
  message?: string;
}

interface ExternalOutputFormDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  platformOptions: PlatformOption[];
  operators: OperatorOption[];
  defaultAdminId?: number;
  lockAdmin?: boolean;
  onSaved: () => void;
}

const SUGGESTED_CATEGORIES = [
  'Berita',
  'Artikel',
  'Reels / Video Pendek',
  'Video YouTube',
  'Feed / Desain',
  'Live / Liputan',
  'Laporan',
];

function getTodayDateString(): string {
  const now = new Date();
  const y = now.getFullYear();
  const m = String(now.getMonth() + 1).padStart(2, '0');
  const d = String(now.getDate()).padStart(2, '0');

  return `${y}-${m}-${d}`;
}

export default function ExternalOutputFormDialog({
  open,
  onOpenChange,
  platformOptions,
  operators,
  defaultAdminId,
  lockAdmin = false,
  onSaved,
}: ExternalOutputFormDialogProps) {
  const [adminId, setAdminId] = useState(defaultAdminId ? String(defaultAdminId) : '');
  const [selectedPlatform, setSelectedPlatform] = useState('instagram');
  const [customPlatform, setCustomPlatform] = useState('');
  const [category, setCategory] = useState('Reels / Video Pendek');
  const [title, setTitle] = useState('');
  const [publishedAt, setPublishedAt] = useState(getTodayDateString());
  const [url, setUrl] = useState('');
  const [excerpt, setExcerpt] = useState('');
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    if (open) {
      setAdminId(defaultAdminId ? String(defaultAdminId) : '');
      setPublishedAt(getTodayDateString());
    }
  }, [open, defaultAdminId]);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();

    if (saving) return;

    const sourceValue =
      selectedPlatform === '__custom__' ? customPlatform.trim() : selectedPlatform;

    if (!adminId) {
      toast.error('Pilih individu terlebih dahulu.');

      return;
    }

    if (!sourceValue) {
      toast.error('Isi nama platform eksternal.');

      return;
    }

    if (!category.trim() || !title.trim() || !publishedAt) {
      toast.error('Kategori, judul, dan tanggal publikasi wajib diisi.');

      return;
    }

    setSaving(true);

    try {
      const res = await axios.post<StoreItemResponse>(
        route('admin.api.external-publications.items.store'),
        {
          admin_id: Number(adminId),
          source: sourceValue,
          category: category.trim(),
          title: title.trim(),
          published_at: publishedAt,
          url: url.trim() || null,
          excerpt: excerpt.trim() || null,
        }
      );

      toast.success(res.data?.message || 'Aktivitas platform eksternal berhasil dicatat.');
      setTitle('');
      setUrl('');
      setExcerpt('');
      onOpenChange(false);
      onSaved();
    } catch (err) {
      const msg = axios.isAxiosError<ApiErrorResponse>(err)
        ? err.response?.data?.message || err.message
        : err instanceof Error
          ? err.message
          : 'Gagal mencatat aktivitas platform eksternal.';

      toast.error(msg || 'Gagal mencatat aktivitas platform eksternal.');
    } finally {
      setSaving(false);
    }
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-w-lg max-h-[90vh] overflow-y-auto p-6">
        <DialogHeader className="border-b pb-3">
          <DialogTitle className="flex items-center gap-2 text-lg font-bold">
            <Globe className="w-5 h-5 text-cyan-600" />
            <span>Catat Output Platform Eksternal</span>
          </DialogTitle>
          <p className="text-xs text-muted-foreground mt-1">
            Rekam produktivitas yang dikerjakan di luar aplikasi HaloAPU (Instagram, YouTube, TikTok, web lain, dll.) agar ikut terhitung di KPI individu.
          </p>
        </DialogHeader>

        <form onSubmit={handleSubmit} className="space-y-4 pt-3">
          <div className="space-y-1.5">
            <label className="text-xs font-semibold text-slate-700">Individu</label>
            <select
              className="w-full rounded-md border border-input bg-background text-sm h-9 px-3 disabled:opacity-60"
              value={adminId}
              onChange={(e) => setAdminId(e.target.value)}
              disabled={lockAdmin}
              required
            >
              <option value="">-- Pilih Individu --</option>
              {operators.map((op) => (
                <option key={op.id} value={op.id}>
                  {op.name} (@{op.username})
                </option>
              ))}
            </select>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div className="space-y-1.5">
              <label className="text-xs font-semibold text-slate-700">Platform</label>
              <select
                className="w-full rounded-md border border-input bg-background text-sm h-9 px-3"
                value={selectedPlatform}
                onChange={(e) => setSelectedPlatform(e.target.value)}
              >
                {platformOptions.map((opt) => (
                  <option key={opt.value} value={opt.value}>
                    {opt.label}
                  </option>
                ))}
                <option value="__custom__">+ Platform Lainnya...</option>
              </select>
            </div>

            <div className="space-y-1.5">
              <label className="text-xs font-semibold text-slate-700">Tanggal Selesai / Terbit</label>
              <input
                type="date"
                className="w-full rounded-md border border-input bg-background text-sm h-9 px-3"
                value={publishedAt}
                onChange={(e) => setPublishedAt(e.target.value)}
                required
              />
            </div>
          </div>

          {selectedPlatform === '__custom__' && (
            <div className="space-y-1.5">
              <label className="text-xs font-semibold text-slate-700">Nama Platform Kustom</label>
              <input
                type="text"
                placeholder="Misal: Canva / Threads / Portal Zakat"
                className="w-full rounded-md border border-input bg-background text-sm h-9 px-3"
                value={customPlatform}
                onChange={(e) => setCustomPlatform(e.target.value)}
                required
              />
            </div>
          )}

          <div className="space-y-1.5">
            <label className="text-xs font-semibold text-slate-700">Kategori / Jenis Output</label>
            <input
              type="text"
              placeholder="Misal: Reels, Video, Berita, Desain..."
              className="w-full rounded-md border border-input bg-background text-sm h-9 px-3"
              value={category}
              onChange={(e) => setCategory(e.target.value)}
              required
            />
            <div className="flex flex-wrap gap-1 pt-0.5">
              {SUGGESTED_CATEGORIES.map((cat) => (
                <button
                  key={cat}
                  type="button"
                  onClick={() => setCategory(cat)}
                  className={`text-[11px] px-2 py-0.5 rounded-full border transition-colors ${
                    category === cat
                      ? 'bg-cyan-600 text-white border-cyan-600'
                      : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'
                  }`}
                >
                  {cat}
                </button>
              ))}
            </div>
          </div>

          <div className="space-y-1.5">
            <label className="text-xs font-semibold text-slate-700">Judul Konten / Aktivitas</label>
            <input
              type="text"
              placeholder="Contoh: Reels Penyaluran Zakat Fitrah Jawa Tengah"
              className="w-full rounded-md border border-input bg-background text-sm h-9 px-3"
              value={title}
              onChange={(e) => setTitle(e.target.value)}
              required
            />
          </div>

          <div className="space-y-1.5">
            <label className="text-xs font-semibold text-slate-700">Tautan / URL (Opsional)</label>
            <input
              type="url"
              placeholder="https://..."
              className="w-full rounded-md border border-input bg-background text-sm h-9 px-3"
              value={url}
              onChange={(e) => setUrl(e.target.value)}
            />
          </div>

          <div className="space-y-1.5">
            <label className="text-xs font-semibold text-slate-700">Catatan Singkat (Opsional)</label>
            <textarea
              rows={2}
              placeholder="Keterangan hasil atau konteks pekerjaan..."
              className="w-full rounded-md border border-input bg-background text-sm p-2.5"
              value={excerpt}
              onChange={(e) => setExcerpt(e.target.value)}
            />
          </div>

          <div className="flex justify-end gap-2 pt-2 border-t">
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => onOpenChange(false)}
              disabled={saving}
            >
              Batal
            </Button>
            <Button
              type="submit"
              size="sm"
              disabled={saving}
              className="bg-cyan-600 hover:bg-cyan-700 text-white"
            >
              <PlusCircle className="w-4 h-4 mr-1.5" />
              {saving ? 'Menyimpan...' : 'Simpan Output'}
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  );
}