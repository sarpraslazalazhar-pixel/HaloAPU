import React, { useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import {
  ArrowDown,
  ArrowUp,
  Edit3,
  Eye,
  EyeOff,
  Globe,
  ImagePlus,
  Megaphone,
  Plus,
  Shield,
  Sparkles,
  Trash2,
  Users,
  X,
} from 'lucide-react';
import { ConfirmDialog } from '@/Components/ConfirmDialog';
import { WebUpdatePreviewDialog } from '@/Components/WebUpdateButton';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';
import { formatDateId } from '@/lib/utils';
import {
  AUDIENCE_META,
  FEATURE_CATEGORY_META,
  WEB_UPDATE_AUDIENCES,
  type AdminWebUpdateEntry,
  type WebUpdateAudience,
  type WebUpdateEntry,
  type WebUpdateFeatureItem,
} from '@/types/webUpdate';

interface WebUpdateTabProps {
  webUpdates: AdminWebUpdateEntry[];
}

interface WebUpdateFormState {
  version: string;
  title: string;
  summary: string;
  target_audience: WebUpdateAudience;
  show_popup: boolean;
  is_published: boolean;
  features: WebUpdateFeatureItem[];
  image: File | null;
  remove_image: boolean;
  existing_image_url: string | null;
}

const createEmptyFeature = (): WebUpdateFeatureItem => ({
  category: 'new',
  title: '',
  description: '',
});

const createInitialFormState = (): WebUpdateFormState => ({
  version: '',
  title: '',
  summary: '',
  target_audience: 'all',
  show_popup: true,
  is_published: true,
  features: [createEmptyFeature()],
  image: null,
  remove_image: false,
  existing_image_url: null,
});

export default function WebUpdateTab({ webUpdates }: WebUpdateTabProps) {
  const [dialogOpen, setDialogOpen] = useState(false);
  const [editingItem, setEditingItem] = useState<AdminWebUpdateEntry | null>(null);
  const [formState, setFormState] = useState<WebUpdateFormState>(createInitialFormState);
  const [formErrors, setFormErrors] = useState<Record<string, string>>({});
  const [submitting, setSubmitting] = useState(false);
  const [busyId, setBusyId] = useState<number | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<AdminWebUpdateEntry | null>(null);
  const [previewEntry, setPreviewEntry] = useState<WebUpdateEntry | null>(null);

  const localPreviewUrl = useMemo(() => {
    if (!formState.image) {
      return null;
    }

    return URL.createObjectURL(formState.image);
  }, [formState.image]);

  useEffect(() => {
    return () => {
      if (localPreviewUrl) {
        URL.revokeObjectURL(localPreviewUrl);
      }
    };
  }, [localPreviewUrl]);

  const countsByAudience = useMemo(() => {
    let allCount = 0;
    let adminCount = 0;
    let userCount = 0;

    for (const item of webUpdates) {
      if (!item.is_published) {
        continue;
      }

      if (item.target_audience === 'all') {
        allCount += 1;
      } else if (item.target_audience === 'admins') {
        adminCount += 1;
      } else if (item.target_audience === 'users') {
        userCount += 1;
      }
    }

    return {
      all: allCount,
      admins: adminCount,
      users: userCount,
    };
  }, [webUpdates]);

  const openCreateDialog = () => {
    setEditingItem(null);
    setFormState(createInitialFormState());
    setFormErrors({});
    setDialogOpen(true);
  };

  const openEditDialog = (item: AdminWebUpdateEntry) => {
    setEditingItem(item);
    setFormState({
      version: item.version ?? '',
      title: item.title,
      summary: item.summary ?? '',
      target_audience: item.target_audience,
      show_popup: item.show_popup,
      is_published: item.is_published,
      features:
        item.features.length > 0
          ? item.features.map((f) => ({ ...f }))
          : [createEmptyFeature()],
      image: null,
      remove_image: false,
      existing_image_url: item.image_url,
    });
    setFormErrors({});
    setDialogOpen(true);
  };

  const addFeatureRow = () => {
    setFormState((prev) => ({
      ...prev,
      features: [...prev.features, createEmptyFeature()],
    }));
  };

  const updateFeatureRow = (
    index: number,
    patch: Partial<WebUpdateFeatureItem>
  ) => {
    setFormState((prev) => ({
      ...prev,
      features: prev.features.map((item, idx) =>
        idx === index ? { ...item, ...patch } : item
      ),
    }));
  };

  const removeFeatureRow = (index: number) => {
    setFormState((prev) => {
      if (prev.features.length <= 1) {
        return prev;
      }

      return {
        ...prev,
        features: prev.features.filter((_, idx) => idx !== index),
      };
    });
  };

  const moveFeatureRow = (index: number, direction: -1 | 1) => {
    const targetIdx = index + direction;

    if (targetIdx < 0 || targetIdx >= formState.features.length) {
      return;
    }

    setFormState((prev) => {
      const next = [...prev.features];
      const current = next[index];
      next[index] = next[targetIdx];
      next[targetIdx] = current;

      return { ...prev, features: next };
    });
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();

    if (submitting) {
      return;
    }

    const payload = new window.FormData();

    if (editingItem) {
      payload.append('_method', 'PUT');
    }

    payload.append('version', formState.version.trim());
    payload.append('title', formState.title.trim());
    payload.append('summary', formState.summary.trim());
    payload.append('target_audience', formState.target_audience);
    payload.append('show_popup', formState.show_popup ? '1' : '0');
    payload.append('is_published', formState.is_published ? '1' : '0');
    payload.append('remove_image', formState.remove_image ? '1' : '0');
    payload.append('features', JSON.stringify(formState.features));

    if (formState.image) {
      payload.append('image', formState.image);
    }

    const targetUrl = editingItem
      ? route('admin.web-updates.update', editingItem.id)
      : route('admin.web-updates.store');

    setSubmitting(true);
    setFormErrors({});

    router.post(targetUrl, payload, {
      forceFormData: true,
      preserveScroll: true,
      onSuccess: () => {
        setDialogOpen(false);
        setEditingItem(null);
        setFormState(createInitialFormState());
      },
      onError: (errors) => {
        setFormErrors(errors);
      },
      onFinish: () => {
        setSubmitting(false);
      },
    });
  };

  const handleTogglePublish = (item: AdminWebUpdateEntry) => {
    if (busyId !== null) {
      return;
    }

    setBusyId(item.id);

    router.patch(
      route('admin.web-updates.toggle-publish', item.id),
      {},
      {
        preserveScroll: true,
        onFinish: () => setBusyId(null),
      }
    );
  };

  const handleConfirmDelete = () => {
    if (!deleteTarget || busyId !== null) {
      return;
    }

    const targetId = deleteTarget.id;
    setBusyId(targetId);

    router.delete(route('admin.web-updates.destroy', targetId), {
      preserveScroll: true,
      onSuccess: () => setDeleteTarget(null),
      onFinish: () => setBusyId(null),
    });
  };

  const activeImagePreview =
    localPreviewUrl ?? (formState.remove_image ? null : formState.existing_image_url);

  return (
    <div className="space-y-5">
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <Card className="border-sky-200/80 bg-sky-50/40">
          <CardContent className="flex items-center justify-between p-4">
            <div>
              <p className="text-xs font-medium text-sky-700">Tayang: Admin &amp; User</p>
              <p className="mt-1 text-2xl font-bold text-slate-900">{countsByAudience.all}</p>
            </div>
            <Globe className="h-8 w-8 text-sky-500/80" />
          </CardContent>
        </Card>

        <Card className="border-indigo-200/80 bg-indigo-50/40">
          <CardContent className="flex items-center justify-between p-4">
            <div>
              <p className="text-xs font-medium text-indigo-700">Tayang: Khusus Admin</p>
              <p className="mt-1 text-2xl font-bold text-slate-900">{countsByAudience.admins}</p>
            </div>
            <Shield className="h-8 w-8 text-indigo-500/80" />
          </CardContent>
        </Card>

        <Card className="border-teal-200/80 bg-teal-50/40">
          <CardContent className="flex items-center justify-between p-4">
            <div>
              <p className="text-xs font-medium text-teal-700">Tayang: Khusus User</p>
              <p className="mt-1 text-2xl font-bold text-slate-900">{countsByAudience.users}</p>
            </div>
            <Users className="h-8 w-8 text-teal-500/80" />
          </CardContent>
        </Card>
      </div>

      <Card>
        <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div className="space-y-1">
            <CardTitle className="flex items-center gap-2 text-lg">
              <Megaphone className="h-5 w-5 text-sky-600" />
              Pemberitahuan Update Web HaloAPU
            </CardTitle>
            <p className="text-sm text-muted-foreground">
              Bagikan catatan rilis &amp; penjelasan fitur terbaru khusus versi web ke Admin, User pengaju, atau keduanya melalui tombol di navbar samping HaloAPU AI / Pusat Bantuan.
            </p>
          </div>
          <Button type="button" onClick={openCreateDialog} className="shrink-0 gap-1.5">
            <Plus className="h-4 w-4" />
            Buat Pemberitahuan Update
          </Button>
        </CardHeader>

        <CardContent className="space-y-4">
          {webUpdates.length === 0 ? (
            <div className="rounded-xl border border-dashed border-slate-200 bg-slate-50/70 p-8 text-center">
              <Sparkles className="mx-auto h-8 w-8 text-sky-500/80" />
              <p className="mt-2 text-sm font-semibold text-slate-800">
                Belum ada pemberitahuan update web
              </p>
              <p className="mt-1 text-xs text-slate-500">
                Klik tombol &ldquo;Buat Pemberitahuan Update&rdquo; untuk menjelaskan fitur baru kepada Admin atau User.
              </p>
            </div>
          ) : (
            <div className="space-y-3">
              {webUpdates.map((item) => {
                const audienceInfo = AUDIENCE_META[item.target_audience];
                const isBusy = busyId === item.id;

                return (
                  <div
                    key={item.id}
                    className={`rounded-xl border p-4 transition-colors ${
                      item.is_published
                        ? 'border-slate-200 bg-white'
                        : 'border-dashed border-slate-300 bg-slate-50/70'
                    }`}
                  >
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                      <div className="min-w-0 flex-1 space-y-2">
                        <div className="flex flex-wrap items-center gap-1.5">
                          <Badge
                            variant="outline"
                            className={
                              item.is_published
                                ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                                : 'border-slate-300 bg-slate-100 text-slate-700'
                            }
                          >
                            {item.is_published ? 'Tayang' : 'Draf'}
                          </Badge>
                          <Badge variant="outline" className={audienceInfo.badgeClass}>
                            {audienceInfo.shortLabel}
                          </Badge>
                          {item.version && (
                            <Badge variant="secondary" className="font-mono text-[11px]">
                              {item.version}
                            </Badge>
                          )}
                          {item.show_popup && (
                            <Badge
                              variant="outline"
                              className="border-purple-200 bg-purple-50 text-purple-800"
                            >
                              Pop-up 1x
                            </Badge>
                          )}
                        </div>

                        <div>
                          <h3 className="text-base font-semibold text-slate-900 break-words">
                            {item.title}
                          </h3>
                          {item.summary && (
                            <p className="mt-0.5 text-sm text-slate-600 break-words">
                              {item.summary}
                            </p>
                          )}
                        </div>

                        <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
                          <span>
                            {item.published_at
                              ? `Terbit ${formatDateId(item.published_at)}`
                              : `Dibuat ${formatDateId(item.created_at)}`}
                          </span>
                          <span>{item.features.length} poin fitur</span>
                          {item.target_audience !== 'users' && (
                            <span>Dibaca {item.admin_reads_count} Admin</span>
                          )}
                          {item.target_audience !== 'admins' && (
                            <span>Dibaca {item.user_reads_count} User</span>
                          )}
                        </div>
                      </div>

                      {item.image_url && (
                        <img
                          src={item.image_url}
                          alt={item.title}
                          className="h-20 w-32 shrink-0 rounded-lg border border-slate-200 object-cover"
                        />
                      )}
                    </div>

                    {item.features.length > 0 && (
                      <ul className="mt-3 space-y-1.5 border-t border-slate-100 pt-3">
                        {item.features.slice(0, 4).map((feat, idx) => {
                          const catMeta = FEATURE_CATEGORY_META[feat.category];

                          return (
                            <li
                              key={`${item.id}-feat-${idx}`}
                              className="flex flex-wrap items-baseline gap-2 text-xs text-slate-700"
                            >
                              <span
                                className={`inline-flex shrink-0 items-center rounded border px-1.5 py-0.5 text-[10px] font-semibold ${catMeta.badgeClass}`}
                              >
                                {catMeta.label}
                              </span>
                              <span className="font-semibold text-slate-900">{feat.title}</span>
                              {feat.description && (
                                <span className="text-slate-500 line-clamp-1">
                                  — {feat.description}
                                </span>
                              )}
                            </li>
                          );
                        })}
                        {item.features.length > 4 && (
                          <li className="text-[11px] font-medium text-slate-400">
                            +{item.features.length - 4} poin lainnya...
                          </li>
                        )}
                      </ul>
                    )}

                    <div className="mt-3 flex flex-wrap items-center justify-end gap-2 border-t border-slate-100 pt-3">
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setPreviewEntry(item)}
                        className="h-8 text-xs"
                      >
                        <Eye className="mr-1 h-3.5 w-3.5" />
                        Pratinjau
                      </Button>
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={isBusy}
                        onClick={() => handleTogglePublish(item)}
                        className="h-8 text-xs"
                      >
                        {item.is_published ? (
                          <>
                            <EyeOff className="mr-1 h-3.5 w-3.5" />
                            Jadikan Draf
                          </>
                        ) : (
                          <>
                            <Eye className="mr-1 h-3.5 w-3.5" />
                            Tayangkan
                          </>
                        )}
                      </Button>
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={isBusy}
                        onClick={() => openEditDialog(item)}
                        className="h-8 text-xs"
                      >
                        <Edit3 className="mr-1 h-3.5 w-3.5" />
                        Edit
                      </Button>
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={isBusy}
                        onClick={() => setDeleteTarget(item)}
                        className="h-8 border-rose-200 text-xs text-rose-600 hover:bg-rose-50 hover:text-rose-700"
                      >
                        <Trash2 className="mr-1 h-3.5 w-3.5" />
                        Hapus
                      </Button>
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </CardContent>
      </Card>

      <Dialog
        open={dialogOpen}
        onOpenChange={(nextOpen) => {
          if (!submitting) {
            setDialogOpen(nextOpen);
          }
        }}
      >
        <DialogContent className="flex max-h-[90vh] w-[95vw] max-w-2xl flex-col gap-0 overflow-hidden p-0 sm:max-w-2xl">
          <DialogHeader className="shrink-0 border-b bg-slate-50 px-5 py-4 pr-12">
            <DialogTitle>
              {editingItem ? 'Edit Pemberitahuan Update Web' : 'Buat Pemberitahuan Update Web'}
            </DialogTitle>
            <DialogDescription>
              Jelaskan fitur baru atau perbaikan khusus versi web dan pilih siapa yang menerima pengumuman ini.
            </DialogDescription>
          </DialogHeader>

          <form onSubmit={handleSubmit} className="flex min-h-0 flex-1 flex-col">
            <div className="flex-1 space-y-5 overflow-y-auto px-5 py-4">
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div className="space-y-1.5 sm:col-span-2">
                  <Label htmlFor="web-update-title">
                    Judul Pemberitahuan <span className="text-rose-600">*</span>
                  </Label>
                  <Input
                    id="web-update-title"
                    value={formState.title}
                    onChange={(e) =>
                      setFormState((prev) => ({ ...prev, title: e.target.value }))
                    }
                    placeholder="Contoh: Pembaruan Live Tiketing & Pembaca Pengajuan"
                    required
                    maxLength={150}
                  />
                  {formErrors.title && (
                    <p className="text-xs text-rose-600">{formErrors.title}</p>
                  )}
                </div>

                <div className="space-y-1.5">
                  <Label htmlFor="web-update-version">Versi / Periode</Label>
                  <Input
                    id="web-update-version"
                    value={formState.version}
                    onChange={(e) =>
                      setFormState((prev) => ({ ...prev, version: e.target.value }))
                    }
                    placeholder="Contoh: v2.8 / Des 2026"
                    maxLength={50}
                  />
                  {formErrors.version && (
                    <p className="text-xs text-rose-600">{formErrors.version}</p>
                  )}
                </div>
              </div>

              <div className="space-y-2">
                <Label>
                  Target Penerima (Khusus Web) <span className="text-rose-600">*</span>
                </Label>
                <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                  {WEB_UPDATE_AUDIENCES.map((audience) => {
                    const meta = AUDIENCE_META[audience];
                    const selected = formState.target_audience === audience;

                    return (
                      <button
                        key={audience}
                        type="button"
                        onClick={() =>
                          setFormState((prev) => ({ ...prev, target_audience: audience }))
                        }
                        aria-pressed={selected}
                        className={`rounded-xl border p-3 text-left transition-all ${
                          selected
                            ? 'border-sky-600 bg-sky-50/70 ring-1 ring-sky-600'
                            : 'border-slate-200 bg-white hover:border-slate-300'
                        }`}
                      >
                        <div className="text-xs font-semibold text-slate-900">
                          {meta.label}
                        </div>
                        <p className="mt-1 text-[11px] leading-snug text-slate-500">
                          {meta.description}
                        </p>
                      </button>
                    );
                  })}
                </div>
                {formErrors.target_audience && (
                  <p className="text-xs text-rose-600">{formErrors.target_audience}</p>
                )}
              </div>

              <div className="space-y-1.5">
                <Label htmlFor="web-update-summary">Ringkasan Singkat (Opsional)</Label>
                <Textarea
                  id="web-update-summary"
                  rows={2}
                  maxLength={500}
                  value={formState.summary}
                  onChange={(e) =>
                    setFormState((prev) => ({ ...prev, summary: e.target.value }))
                  }
                  placeholder="Pengantar singkat mengenai tujuan pembaruan kali ini..."
                />
                {formErrors.summary && (
                  <p className="text-xs text-rose-600">{formErrors.summary}</p>
                )}
              </div>

              <div className="space-y-3">
                <div className="flex items-center justify-between gap-2">
                  <div>
                    <Label>
                      Poin Penjelasan Fitur <span className="text-rose-600">*</span>
                    </Label>
                    <p className="text-xs text-slate-500">
                      Tambahkan poin fitur baru, peningkatan, atau perbaikan agar mudah dipahami pengguna.
                    </p>
                  </div>
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={addFeatureRow}
                    disabled={formState.features.length >= 20}
                    className="shrink-0 gap-1 text-xs"
                  >
                    <Plus className="h-3.5 w-3.5" />
                    Tambah Poin
                  </Button>
                </div>

                {formErrors.features && (
                  <p className="text-xs text-rose-600">{formErrors.features}</p>
                )}

                <div className="space-y-3">
                  {formState.features.map((feat, idx) => (
                    <div
                      key={idx}
                      className="rounded-xl border border-slate-200 bg-slate-50/60 p-3 space-y-2.5"
                    >
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2">
                          <span className="text-xs font-semibold text-slate-500">
                            #{idx + 1}
                          </span>
                          <select
                            aria-label={`Kategori fitur ${idx + 1}`}
                            value={feat.category}
                            onChange={(e) => {
                              const val = e.target.value;

                              if (val === 'new' || val === 'improved' || val === 'fixed') {
                                updateFeatureRow(idx, {
                                  category: val,
                                });
                              }
                            }}
                            className="rounded-md border border-input bg-white px-2.5 py-1 text-xs font-medium"
                          >
                            <option value="new">Fitur Baru</option>
                            <option value="improved">Peningkatan</option>
                            <option value="fixed">Perbaikan</option>
                          </select>
                        </div>

                        <div className="flex items-center gap-1">
                          <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            disabled={idx === 0}
                            onClick={() => moveFeatureRow(idx, -1)}
                            aria-label="Naikkan urutan poin"
                          >
                            <ArrowUp className="h-3.5 w-3.5" />
                          </Button>
                          <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            disabled={idx === formState.features.length - 1}
                            onClick={() => moveFeatureRow(idx, 1)}
                            aria-label="Turunkan urutan poin"
                          >
                            <ArrowDown className="h-3.5 w-3.5" />
                          </Button>
                          {formState.features.length > 1 && (
                            <Button
                              type="button"
                              variant="ghost"
                              size="icon-sm"
                              onClick={() => removeFeatureRow(idx)}
                              aria-label="Hapus poin fitur"
                              className="text-rose-600 hover:bg-rose-50 hover:text-rose-700"
                            >
                              <Trash2 className="h-3.5 w-3.5" />
                            </Button>
                          )}
                        </div>
                      </div>

                      <Input
                        value={feat.title}
                        onChange={(e) => updateFeatureRow(idx, { title: e.target.value })}
                        placeholder="Judul singkat fitur (cth: Tiket baru langsung masuk otomatis)"
                        maxLength={120}
                        required
                        className="bg-white text-sm"
                      />
                      {formErrors[`features.${idx}.title`] && (
                        <p className="text-xs text-rose-600">
                          {formErrors[`features.${idx}.title`]}
                        </p>
                      )}

                      <Textarea
                        rows={2}
                        value={feat.description}
                        onChange={(e) =>
                          updateFeatureRow(idx, { description: e.target.value })
                        }
                        placeholder="Jelaskan cara kerja atau manfaat fitur ini bagi pengguna..."
                        maxLength={1000}
                        className="bg-white text-xs"
                      />
                    </div>
                  ))}
                </div>
              </div>

              <div className="space-y-2">
                <Label htmlFor="web-update-image">
                  Gambar Ilustrasi / Screenshot (Opsional)
                </Label>
                <p className="text-xs text-slate-500">
                  Format JPG, PNG, atau WEBP (maks. 3 MB) untuk membantu pengguna memahami fitur baru.
                </p>

                {activeImagePreview ? (
                  <div className="relative inline-block overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
                    <img
                      src={activeImagePreview}
                      alt="Pratinjau gambar update"
                      className="max-h-48 w-auto object-contain"
                    />
                    <button
                      type="button"
                      onClick={() =>
                        setFormState((prev) => ({
                          ...prev,
                          image: null,
                          remove_image: true,
                        }))
                      }
                      aria-label="Hapus gambar ilustrasi"
                      className="absolute top-2 right-2 rounded-full bg-slate-900/75 p-1.5 text-white hover:bg-slate-900"
                    >
                      <X className="h-3.5 w-3.5" />
                    </button>
                  </div>
                ) : (
                  <label
                    htmlFor="web-update-image"
                    className="flex cursor-pointer items-center gap-2 rounded-xl border border-dashed border-slate-300 bg-slate-50/70 px-4 py-3 text-xs font-medium text-slate-600 hover:border-sky-400 hover:bg-sky-50/40"
                  >
                    <ImagePlus className="h-4 w-4 text-sky-600" />
                    <span>Pilih gambar screenshot atau ilustrasi fitur...</span>
                  </label>
                )}

                <Input
                  id="web-update-image"
                  type="file"
                  accept="image/jpeg,image/png,image/webp"
                  className="hidden"
                  onChange={(e) => {
                    const file = e.target.files?.[0] ?? null;

                    if (file) {
                      setFormState((prev) => ({
                        ...prev,
                        image: file,
                        remove_image: false,
                      }));
                    }

                    e.target.value = '';
                  }}
                />
                {formErrors.image && (
                  <p className="text-xs text-rose-600">{formErrors.image}</p>
                )}
              </div>

              <div className="space-y-3 rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                <div className="flex items-center justify-between gap-4">
                  <div>
                    <Label htmlFor="web-update-publish" className="text-sm font-semibold">
                      Publikasikan Sekarang (Tayang)
                    </Label>
                    <p className="text-xs text-slate-500">
                      Jika dimatikan, pengumuman disimpan sebagai draf dan belum tampil ke penerima.
                    </p>
                  </div>
                  <Switch
                    id="web-update-publish"
                    checked={formState.is_published}
                    onCheckedChange={(checked) =>
                      setFormState((prev) => ({ ...prev, is_published: checked }))
                    }
                  />
                </div>

                <div className="flex items-center justify-between gap-4 border-t border-slate-200/80 pt-3">
                  <div>
                    <Label htmlFor="web-update-popup" className="text-sm font-semibold">
                      Tampilkan Pop-up Otomatis 1x saat Pertama Buka
                    </Label>
                    <p className="text-xs text-slate-500">
                      Pop-up otomatis muncul 1 kali per akun. Jika dimatikan, hanya tampil tanda belum dibaca di tombol navbar samping AI / Bantuan.
                    </p>
                  </div>
                  <Switch
                    id="web-update-popup"
                    checked={formState.show_popup}
                    onCheckedChange={(checked) =>
                      setFormState((prev) => ({ ...prev, show_popup: checked }))
                    }
                  />
                </div>
              </div>
            </div>

            <DialogFooter className="mx-0 mb-0 shrink-0 rounded-b-2xl border-t bg-slate-50 px-5 py-3.5">
              <Button
                type="button"
                variant="outline"
                disabled={submitting}
                onClick={() => setDialogOpen(false)}
              >
                Batal
              </Button>
              <Button type="submit" disabled={submitting}>
                {submitting
                  ? 'Menyimpan...'
                  : editingItem
                    ? 'Simpan Perubahan'
                    : 'Simpan Pemberitahuan'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <ConfirmDialog
        open={deleteTarget !== null}
        onOpenChange={(open) => {
          if (!open && busyId === null) {
            setDeleteTarget(null);
          }
        }}
        title="Hapus Pemberitahuan Update?"
        message={
          deleteTarget
            ? `Pemberitahuan "${deleteTarget.title}" akan dihapus permanen dari daftar update web.`
            : ''
        }
        confirmText={busyId !== null ? 'Menghapus...' : 'Ya, Hapus'}
        cancelText="Batal"
        onConfirm={handleConfirmDelete}
      />

      {previewEntry && (
        <WebUpdatePreviewDialog
          open={previewEntry !== null}
          onOpenChange={(open) => {
            if (!open) {
              setPreviewEntry(null);
            }
          }}
          entry={previewEntry}
        />
      )}
    </div>
  );
}
