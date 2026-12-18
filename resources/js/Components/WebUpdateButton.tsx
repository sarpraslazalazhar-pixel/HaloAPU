import axios from 'axios';
import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import {
  Check,
  CheckCheck,
  ExternalLink,
  Loader2,
  Maximize2,
  Sparkles,
} from 'lucide-react';
import {
  IMAGE_ZOOM_MAX,
  IMAGE_ZOOM_MIN,
  IMAGE_ZOOM_STEP,
  ImageZoomToolbar,
  ZoomableImageCanvas,
  clampImageZoom,
} from '@/Components/ZoomableImageViewer';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from '@/Components/ui/dialog';
import {
  Tooltip,
  TooltipContent,
  TooltipProvider,
  TooltipTrigger,
} from '@/Components/ui/tooltip';
import { formatDateId } from '@/lib/utils';
import {
  AUDIENCE_META,
  FEATURE_CATEGORY_META,
  type WebUpdateEntry,
  type WebUpdateSummary,
} from '@/types/webUpdate';

interface WebUpdateArticleProps {
  entry: WebUpdateEntry;
  showAudienceBadge?: boolean;
  onZoomImage?: (imageUrl: string) => void;
}

function WebUpdateArticle({
  entry,
  showAudienceBadge = false,
  onZoomImage,
}: WebUpdateArticleProps) {
  const audienceMeta = AUDIENCE_META[entry.target_audience];

  return (
    <div className="space-y-4">
      <div className="space-y-2">
        <div className="flex flex-wrap items-center gap-2">
          {entry.version && (
            <Badge variant="secondary" className="font-mono text-xs">
              {entry.version}
            </Badge>
          )}
          {showAudienceBadge && (
            <Badge variant="outline" className={audienceMeta.badgeClass}>
              {audienceMeta.shortLabel}
            </Badge>
          )}
          {entry.published_at && (
            <span className="text-xs text-slate-500">
              {formatDateId(entry.published_at)}
            </span>
          )}
        </div>

        <h3 className="text-lg font-bold text-slate-900 sm:text-xl break-words">
          {entry.title}
        </h3>

        {entry.summary && (
          <p className="text-sm leading-relaxed text-slate-600 break-words">
            {entry.summary}
          </p>
        )}
      </div>

      {entry.image_url && (
        <div className="overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
          {onZoomImage ? (
            <button
              type="button"
              onClick={() => onZoomImage(entry.image_url ?? '')}
              aria-label={`Perbesar gambar ${entry.title}`}
              className="group relative block w-full cursor-zoom-in text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-500"
            >
              <img
                src={entry.image_url}
                alt={entry.title}
                className="max-h-72 w-full bg-slate-100/70 object-contain transition-transform duration-200 group-hover:scale-[1.01]"
              />
              <span className="pointer-events-none absolute right-2.5 bottom-2.5 inline-flex items-center gap-1.5 rounded-lg bg-slate-900/80 px-2.5 py-1.5 text-xs font-medium text-white shadow-sm transition-colors group-hover:bg-slate-900">
                <Maximize2 className="h-3.5 w-3.5" />
                Perbesar Gambar
              </span>
            </button>
          ) : (
            <img
              src={entry.image_url}
              alt={entry.title}
              className="max-h-72 w-full bg-slate-100/70 object-contain"
            />
          )}
        </div>
      )}

      {entry.features.length > 0 && (
        <div className="space-y-2.5">
          <h4 className="text-xs font-bold tracking-wider text-slate-500 uppercase">
            Rincian Fitur &amp; Pembaruan
          </h4>
          <div className="space-y-2.5">
            {entry.features.map((feat, idx) => {
              const catMeta = FEATURE_CATEGORY_META[feat.category];

              return (
                <div
                  key={`${entry.id}-detail-feat-${idx}`}
                  className="rounded-xl border border-slate-200/90 bg-white p-3.5 shadow-2xs"
                >
                  <div className="flex flex-wrap items-center gap-2">
                    <span
                      className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold ${catMeta.badgeClass}`}
                    >
                      <span className={`h-1.5 w-1.5 rounded-full ${catMeta.dotClass}`} />
                      {catMeta.label}
                    </span>
                    <span className="text-sm font-semibold text-slate-900 break-words">
                      {feat.title}
                    </span>
                  </div>
                  {feat.description && (
                    <p className="mt-1.5 text-sm leading-relaxed text-slate-600 whitespace-pre-wrap break-words">
                      {feat.description}
                    </p>
                  )}
                </div>
              );
            })}
          </div>
        </div>
      )}
    </div>
  );
}

interface WebUpdateZoomDialogProps {
  imageUrl: string | null;
  title: string;
  onClose: () => void;
}

function WebUpdateZoomDialog({
  imageUrl,
  title,
  onClose,
}: WebUpdateZoomDialogProps) {
  const [zoom, setZoom] = useState(100);
  const [maxZoom, setMaxZoom] = useState(IMAGE_ZOOM_MAX);

  useEffect(() => {
    setZoom(100);
    setMaxZoom(IMAGE_ZOOM_MAX);
  }, [imageUrl]);

  return (
    <Dialog
      open={Boolean(imageUrl)}
      onOpenChange={(nextOpen) => {
        if (!nextOpen) {
          onClose();
        }
      }}
    >
      <DialogContent className="z-[70] flex h-[88vh] max-h-[88vh] w-[95vw] max-w-5xl flex-col gap-0 overflow-hidden border-slate-200 bg-white p-0 shadow-2xl sm:max-w-5xl">
        <DialogHeader className="shrink-0 border-b border-slate-200 bg-slate-50 px-4 py-3 pr-12">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <DialogTitle className="truncate text-sm font-semibold text-slate-900 sm:text-base">
              {title}
            </DialogTitle>

            <div className="flex flex-wrap items-center gap-2 shrink-0">
              <ImageZoomToolbar
                zoom={zoom}
                min={IMAGE_ZOOM_MIN}
                max={maxZoom}
                onZoomOut={() =>
                  setZoom((z) => clampImageZoom(z - IMAGE_ZOOM_STEP, IMAGE_ZOOM_MIN, maxZoom))
                }
                onZoomIn={() =>
                  setZoom((z) => clampImageZoom(z + IMAGE_ZOOM_STEP, IMAGE_ZOOM_MIN, maxZoom))
                }
                onReset={() => setZoom(100)}
              />

              {imageUrl && (
                <a
                  href={imageUrl}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-100"
                >
                  <ExternalLink className="h-3.5 w-3.5" />
                  Tab Baru
                </a>
              )}
            </div>
          </div>
        </DialogHeader>

        {imageUrl && (
          <ZoomableImageCanvas
            src={imageUrl}
            alt={title}
            zoom={zoom}
            max={maxZoom}
            onZoomChange={setZoom}
            onMaxZoomChange={setMaxZoom}
            downloadUrl={imageUrl}
            className="bg-slate-900/95"
          />
        )}
      </DialogContent>
    </Dialog>
  );
}

interface WebUpdatePreviewDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  entry: WebUpdateEntry;
}

export function WebUpdatePreviewDialog({
  open,
  onOpenChange,
  entry,
}: WebUpdatePreviewDialogProps) {
  const [zoomedImageUrl, setZoomedImageUrl] = useState<string | null>(null);

  useEffect(() => {
    if (!open) {
      setZoomedImageUrl(null);
    }
  }, [open]);

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="flex max-h-[88vh] w-[95vw] max-w-2xl flex-col gap-0 overflow-hidden bg-white p-0 transition-all duration-200 data-[nested-dialog-open]:scale-[0.985] data-[nested-dialog-open]:brightness-75 sm:max-w-2xl">
        <DialogHeader className="shrink-0 border-b border-slate-200 bg-slate-50/90 px-5 py-4 pr-12">
          <div className="flex items-center gap-2">
            <span className="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-sky-100 text-sky-700">
              <Sparkles className="h-4 w-4" />
            </span>
            <DialogTitle className="text-base font-bold text-slate-900">
              Pratinjau Pemberitahuan Update Web
            </DialogTitle>
          </div>
        </DialogHeader>

        <div className="flex-1 overflow-y-auto px-5 py-4">
          <WebUpdateArticle
            entry={entry}
            showAudienceBadge
            onZoomImage={(imageUrl) => setZoomedImageUrl(imageUrl)}
          />
        </div>

        <div className="flex shrink-0 justify-end border-t bg-slate-50 px-5 py-3">
          <Button type="button" onClick={() => onOpenChange(false)}>
            Tutup Pratinjau
          </Button>
        </div>

        <WebUpdateZoomDialog
          imageUrl={zoomedImageUrl}
          title={entry.title}
          onClose={() => setZoomedImageUrl(null)}
        />
      </DialogContent>
    </Dialog>
  );
}

interface WebUpdateButtonProps {
  portal: 'admin' | 'user';
}

interface WebUpdateFeedResponse {
  updates: WebUpdateEntry[];
  summary: WebUpdateSummary;
}

interface WebUpdateMarkReadResponse {
  success: boolean;
  summary: WebUpdateSummary;
}

const EMPTY_SUMMARY: WebUpdateSummary = {
  total_count: 0,
  unread_count: 0,
  popup_update: null,
};

export default function WebUpdateButton({ portal }: WebUpdateButtonProps) {
  const { url, props } = usePage<{ webUpdateSummary?: WebUpdateSummary | null }>();
  const sharedSummary = props.webUpdateSummary ?? EMPTY_SUMMARY;

  const [summary, setSummary] = useState<WebUpdateSummary>(sharedSummary);
  const [open, setOpen] = useState(false);
  const [loading, setLoading] = useState(false);
  const [updates, setUpdates] = useState<WebUpdateEntry[]>([]);
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [popupEntry, setPopupEntry] = useState<WebUpdateEntry | null>(null);
  const [zoomedImageUrl, setZoomedImageUrl] = useState<string | null>(null);

  const autoShownIdsRef = useRef<Set<number>>(new Set());
  const markingRef = useRef<Set<number>>(new Set());

  const feedUrl = route(portal === 'admin' ? 'admin.web-updates.feed' : 'web-updates.feed');

  const markReadUrl = route(
    portal === 'admin' ? 'admin.web-updates.mark-read' : 'web-updates.mark-read'
  );

  useEffect(() => {
    setSummary(sharedSummary);
  }, [sharedSummary]);

  const markIdsAsRead = useCallback(
    async (ids: number[]) => {
      const pendingIds: number[] = [];

      for (const id of ids) {
        if (!markingRef.current.has(id)) {
          markingRef.current.add(id);
          pendingIds.push(id);
        }
      }

      if (pendingIds.length === 0) {
        return;
      }

      try {
        const res = await axios.post<WebUpdateMarkReadResponse>(markReadUrl, {
          update_ids: pendingIds,
        });

        if (res.data?.summary) {
          setSummary(res.data.summary);
        }

        const markedSet = new Set(pendingIds);

        setUpdates((prev) =>
          prev.map((item) => (markedSet.has(item.id) ? { ...item, is_read: true } : item))
        );
      } catch {
        for (const id of pendingIds) {
          markingRef.current.delete(id);
        }
      }
    },
    [markReadUrl]
  );

  const fetchFeed = useCallback(async () => {
    setLoading(true);

    try {
      const res = await axios.get<WebUpdateFeedResponse>(feedUrl);
      const list = res.data?.updates ?? [];

      setUpdates(list);

      if (res.data?.summary) {
        setSummary(res.data.summary);
      }

      if (list.length > 0) {
        const firstUnread = list.find((item) => !item.is_read);
        const initialSelection = firstUnread ?? list[0];

        setSelectedId(initialSelection.id);

        if (!initialSelection.is_read) {
          void markIdsAsRead([initialSelection.id]);
        }
      } else {
        setSelectedId(null);
      }
    } catch {
      // Keep existing state if feed fetch fails transiently.
    } finally {
      setLoading(false);
    }
  }, [feedUrl, markIdsAsRead]);

  // Auto-open popup once per unread update that enables show_popup.
  useEffect(() => {
    if (portal === 'admin' && url.startsWith('/admin/konfigurasi')) {
      return;
    }

    const candidate = summary.popup_update;

    if (!candidate) {
      return;
    }

    if (autoShownIdsRef.current.has(candidate.id) || open) {
      return;
    }

    autoShownIdsRef.current.add(candidate.id);
    setPopupEntry(candidate);
    setSelectedId(candidate.id);
    setUpdates((prev) =>
      prev.some((item) => item.id === candidate.id) ? prev : [candidate, ...prev]
    );
    setOpen(true);
  }, [portal, url, summary.popup_update, open]);

  const handleOpenManual = () => {
    setPopupEntry(null);
    setOpen(true);
    void fetchFeed();
  };

  const handleCloseModal = () => {
    const activePopupId = popupEntry?.id ?? null;

    setOpen(false);
    setPopupEntry(null);
    setZoomedImageUrl(null);

    if (activePopupId !== null) {
      void markIdsAsRead([activePopupId]);
    }
  };

  const handleSelectUpdate = (entry: WebUpdateEntry) => {
    setPopupEntry(null);
    setSelectedId(entry.id);

    if (!entry.is_read) {
      void markIdsAsRead([entry.id]);
    }
  };

  const handleMarkAllRead = () => {
    const unreadIds: number[] = [];

    for (const item of updates) {
      if (!item.is_read) {
        unreadIds.push(item.id);
      }
    }

    if (unreadIds.length > 0) {
      void markIdsAsRead(unreadIds);
    } else if (summary.unread_count > 0) {
      void axios.post<WebUpdateMarkReadResponse>(markReadUrl, {}).then((res) => {
        if (res.data?.summary) {
          setSummary(res.data.summary);
        }
      });
    }
  };

  const activeEntry = useMemo(() => {
    if (popupEntry && selectedId === popupEntry.id) {
      return popupEntry;
    }

    return updates.find((item) => item.id === selectedId) ?? popupEntry ?? updates[0] ?? null;
  }, [popupEntry, updates, selectedId]);

  const unreadCount = summary.unread_count;

  return (
    <>
      <TooltipProvider>
        <Tooltip>
          <TooltipTrigger asChild>
            <Button
              type="button"
              variant="ghost"
              size="icon"
              onClick={handleOpenManual}
              aria-label={
                unreadCount > 0
                  ? `Info Update dan Fitur Baru, ${unreadCount} belum dibaca`
                  : 'Info Update dan Fitur Baru'
              }
              title="Info Update & Fitur HaloAPU"
              className={`relative h-8 w-8 rounded-full text-zinc-600 transition-colors hover:bg-sky-50 hover:text-sky-600 ${
                open ? 'bg-sky-50 text-sky-600 ring-1 ring-sky-200' : ''
              }`}
            >
              <Sparkles className="h-4 w-4" />
              {unreadCount > 0 && (
                <span className="absolute -top-0.5 -right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-sky-600 px-1 text-[9px] font-bold leading-none text-white ring-2 ring-white">
                  {unreadCount > 9 ? '9+' : unreadCount}
                </span>
              )}
            </Button>
          </TooltipTrigger>
          <TooltipContent side="bottom">
            <p className="text-xs">
              {unreadCount > 0
                ? `Info Update & Fitur (${unreadCount} baru)`
                : 'Info Update & Fitur'}
            </p>
          </TooltipContent>
        </Tooltip>
      </TooltipProvider>

      <Dialog
        open={open}
        onOpenChange={(nextOpen) => {
          if (!nextOpen) {
            handleCloseModal();
          } else {
            setOpen(true);
          }
        }}
      >
        <DialogContent className="flex max-h-[88vh] w-[95vw] max-w-3xl flex-col gap-0 overflow-hidden bg-white p-0 transition-all duration-200 data-[nested-dialog-open]:scale-[0.985] data-[nested-dialog-open]:brightness-75 sm:max-w-3xl">
          <DialogHeader className="shrink-0 border-b border-slate-200 bg-gradient-to-r from-sky-50 via-white to-indigo-50/60 px-5 py-4 pr-12">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <div className="flex items-center gap-2.5">
                <span className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-sky-600 text-white shadow-xs">
                  <Sparkles className="h-4 w-4" />
                </span>
                <div>
                  <DialogTitle className="text-base font-bold text-slate-900 sm:text-lg">
                    Apa yang Baru di HaloAPU
                  </DialogTitle>
                  <p className="text-xs text-slate-500">
                    Panduan singkat pembaruan dan fitur terbaru portal web
                  </p>
                </div>
              </div>

              {unreadCount > 0 && updates.length > 1 && (
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={handleMarkAllRead}
                  className="h-8 gap-1.5 bg-white text-xs"
                >
                  <CheckCheck className="h-3.5 w-3.5 text-sky-600" />
                  Tandai Semua Dibaca
                </Button>
              )}
            </div>
          </DialogHeader>

          <div className="flex min-h-0 flex-1 flex-col md:flex-row">
            {updates.length > 1 && (
              <aside className="shrink-0 border-b border-slate-200 bg-slate-50/70 p-3 md:w-64 md:overflow-y-auto md:border-r md:border-b-0">
                <p className="mb-2 hidden px-1 text-[11px] font-bold tracking-wider text-slate-400 uppercase md:block">
                  Riwayat Pembaruan
                </p>
                <div className="flex gap-2 overflow-x-auto pb-1 md:flex-col md:overflow-visible md:pb-0">
                  {updates.map((item) => {
                    const isSelected = activeEntry?.id === item.id;
                    const isUnread = item.is_read === false;

                    return (
                      <button
                        key={item.id}
                        type="button"
                        onClick={() => handleSelectUpdate(item)}
                        className={`flex shrink-0 flex-col items-start gap-1 rounded-xl border px-3 py-2.5 text-left transition-all md:w-full ${
                          isSelected
                            ? 'border-sky-300 bg-white shadow-xs ring-1 ring-sky-200'
                            : 'border-transparent hover:bg-white/80'
                        }`}
                      >
                        <div className="flex w-full items-center justify-between gap-2">
                          <span className="font-mono text-[11px] font-semibold text-sky-700">
                            {item.version || 'Update'}
                          </span>
                          {isUnread && (
                            <span className="h-2 w-2 rounded-full bg-sky-600" />
                          )}
                        </div>
                        <span className="line-clamp-2 text-xs font-semibold text-slate-800">
                          {item.title}
                        </span>
                        {item.published_at && (
                          <span className="text-[10px] text-slate-400">
                            {formatDateId(item.published_at)}
                          </span>
                        )}
                      </button>
                    );
                  })}
                </div>
              </aside>
            )}

            <div className="flex-1 overflow-y-auto px-5 py-4">
              {loading && updates.length === 0 ? (
                <div className="flex flex-col items-center justify-center gap-2 py-12 text-slate-500">
                  <Loader2 className="h-6 w-6 animate-spin text-sky-600" />
                  <p className="text-sm">Memuat informasi pembaruan...</p>
                </div>
              ) : activeEntry ? (
                <WebUpdateArticle
                  entry={activeEntry}
                  onZoomImage={(imageUrl) => setZoomedImageUrl(imageUrl)}
                />
              ) : (
                <div className="py-12 text-center">
                  <Sparkles className="mx-auto h-8 w-8 text-slate-300" />
                  <p className="mt-2 text-sm font-medium text-slate-700">
                    Belum ada pemberitahuan pembaruan fitur
                  </p>
                  <p className="mt-1 text-xs text-slate-500">
                    Informasi fitur baru dan peningkatan web HaloAPU akan tampil di sini.
                  </p>
                </div>
              )}
            </div>
          </div>

          <div className="flex shrink-0 items-center justify-between border-t bg-slate-50 px-5 py-3">
            {popupEntry && updates.length <= 1 ? (
              <button
                type="button"
                onClick={() => {
                  setPopupEntry(null);
                  void fetchFeed();
                }}
                className="text-xs font-medium text-sky-700 hover:underline"
              >
                Lihat riwayat update lainnya
              </button>
            ) : (
              <span className="text-xs text-slate-400">
                HaloAPU Web Updates
              </span>
            )}

            <Button type="button" onClick={handleCloseModal} className="gap-1.5">
              <Check className="h-4 w-4" />
              Mengerti
            </Button>
          </div>

          <WebUpdateZoomDialog
            imageUrl={zoomedImageUrl}
            title={activeEntry?.title ?? 'Ilustrasi Pembaruan'}
            onClose={() => setZoomedImageUrl(null)}
          />
        </DialogContent>
      </Dialog>
    </>
  );
}
