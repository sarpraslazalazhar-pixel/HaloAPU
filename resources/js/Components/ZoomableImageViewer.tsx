import { Download, Loader2, ZoomIn, ZoomOut } from 'lucide-react';
import React, { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';

export const IMAGE_ZOOM_MIN = 50;

export const IMAGE_ZOOM_MAX = 800;

export const IMAGE_ZOOM_HARD_CAP = 1200;

export const IMAGE_ZOOM_STEP = 25;

const IMAGE_WHEEL_STEP = 15;

const VIEWPORT_PADDING_PX = 24;

export function clampImageZoom(
  zoom: number,
  min = IMAGE_ZOOM_MIN,
  max = IMAGE_ZOOM_MAX,
): number {
  return Math.min(max, Math.max(min, zoom));
}

export function computeEffectiveMaxZoom(
  baseScale: number | null,
  baseMax = IMAGE_ZOOM_MAX,
  step = IMAGE_ZOOM_STEP,
): number {
  if (baseScale === null || baseScale <= 0) {
    return baseMax;
  }

  const target2x = Math.ceil(200 / baseScale / step) * step;

  return Math.min(IMAGE_ZOOM_HARD_CAP, Math.max(baseMax, target2x));
}

export interface ImageZoomToolbarProps {
  zoom: number;
  onZoomOut: () => void;
  onZoomIn: () => void;
  onReset: () => void;
  min?: number;
  max?: number;
  className?: string;
}

export function ImageZoomToolbar({
  zoom,
  onZoomOut,
  onZoomIn,
  onReset,
  min = IMAGE_ZOOM_MIN,
  max = IMAGE_ZOOM_MAX,
  className = '',
}: ImageZoomToolbarProps) {
  return (
    <div
      className={`inline-flex items-center rounded-lg border border-slate-200 bg-white p-0.5 ${className}`.trim()}
    >
      <button
        type="button"
        onClick={onZoomOut}
        disabled={zoom <= min}
        aria-label="Perkecil"
        title="Perkecil"
        className="p-1.5 text-slate-600 hover:bg-slate-100 rounded transition disabled:opacity-40 disabled:pointer-events-none"
      >
        <ZoomOut className="w-3.5 h-3.5" />
      </button>
      <button
        type="button"
        onClick={onReset}
        aria-label="Reset zoom 100%"
        title="Reset zoom 100%"
        className="min-w-[46px] px-2 text-xs font-medium text-slate-700 hover:bg-slate-100 rounded transition tabular-nums"
      >
        {zoom}%
      </button>
      <button
        type="button"
        onClick={onZoomIn}
        disabled={zoom >= max}
        aria-label="Perbesar"
        title="Perbesar"
        className="p-1.5 text-slate-600 hover:bg-slate-100 rounded transition disabled:opacity-40 disabled:pointer-events-none"
      >
        <ZoomIn className="w-3.5 h-3.5" />
      </button>
    </div>
  );
}

interface CanvasDimensions {
  width: number;
  height: number;
}

interface ScrollSnapshot {
  left: number;
  top: number;
  totalWidth: number;
  totalHeight: number;
}

interface DragPanState {
  startX: number;
  startY: number;
  startLeft: number;
  startTop: number;
}

interface PinchState {
  initialDistance: number;
  initialZoom: number;
}

export interface ZoomableImageCanvasProps {
  src: string;
  alt: string;
  zoom: number;
  onZoomChange: (nextZoom: number) => void;
  onMaxZoomChange?: (maxZoom: number) => void;
  min?: number;
  max?: number;
  downloadUrl?: string;
  className?: string;
}

function getTouchDistance(t1: Touch, t2: Touch): number {
  const dx = t1.clientX - t2.clientX;
  const dy = t1.clientY - t2.clientY;

  return Math.hypot(dx, dy);
}

export function ZoomableImageCanvas({
  src,
  alt,
  zoom,
  onZoomChange,
  onMaxZoomChange,
  min = IMAGE_ZOOM_MIN,
  max = IMAGE_ZOOM_MAX,
  downloadUrl,
  className = '',
}: ZoomableImageCanvasProps) {
  const viewportRef = useRef<HTMLDivElement | null>(null);
  const imgRef = useRef<HTMLImageElement | null>(null);
  const zoomRef = useRef(zoom);
  const maxZoomRef = useRef(max);
  const onZoomChangeRef = useRef(onZoomChange);
  const onMaxZoomChangeRef = useRef(onMaxZoomChange);
  const dragPanRef = useRef<DragPanState | null>(null);
  const pinchRef = useRef<PinchState | null>(null);
  const prevScrollRef = useRef<ScrollSnapshot | null>(null);
  const prevZoomRef = useRef(zoom);

  zoomRef.current = zoom;
  onZoomChangeRef.current = onZoomChange;
  onMaxZoomChangeRef.current = onMaxZoomChange;

  const [viewportSize, setViewportSize] = useState<CanvasDimensions>({ width: 0, height: 0 });
  const [naturalSize, setNaturalSize] = useState<CanvasDimensions | null>(null);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState(false);
  const [isDragging, setIsDragging] = useState(false);

  useEffect(() => {
    setLoading(true);
    setLoadError(false);
    setNaturalSize(null);
    prevScrollRef.current = null;
    prevZoomRef.current = zoomRef.current;

    const img = imgRef.current;

    if (img && img.complete) {
      if (img.naturalWidth > 0 && img.naturalHeight > 0) {
        setNaturalSize({ width: img.naturalWidth, height: img.naturalHeight });
        setLoading(false);
      }
    }
  }, [src]);

  useEffect(() => {
    const viewport = viewportRef.current;

    if (!viewport) {
      return;
    }

    const updateSize = () => {
      setViewportSize({
        width: viewport.clientWidth,
        height: viewport.clientHeight,
      });
    };

    updateSize();

    const ResizeObs = globalThis.ResizeObserver;

    if (!ResizeObs) {
      window.addEventListener('resize', updateSize);

      return () => window.removeEventListener('resize', updateSize);
    }

    const observer = new ResizeObs(() => {
      updateSize();
    });

    observer.observe(viewport);

    return () => observer.disconnect();
  }, []);

  const availW = Math.max(viewportSize.width - VIEWPORT_PADDING_PX, 1);
  const availH = Math.max(viewportSize.height - VIEWPORT_PADDING_PX, 1);

  let baseScale: number | null = null;
  let displayWidth: number | null = null;
  let displayHeight: number | null = null;

  if (naturalSize && naturalSize.width > 0 && naturalSize.height > 0 && viewportSize.width > 0 && viewportSize.height > 0) {
    baseScale = Math.min(availW / naturalSize.width, availH / naturalSize.height, 1);

    displayWidth = Math.max(1, Math.round(naturalSize.width * baseScale * (zoom / 100)));
    displayHeight = Math.max(1, Math.round(naturalSize.height * baseScale * (zoom / 100)));
  }

  const effectiveMaxZoom = computeEffectiveMaxZoom(baseScale, max, IMAGE_ZOOM_STEP);

  maxZoomRef.current = effectiveMaxZoom;

  useEffect(() => {
    onMaxZoomChangeRef.current?.(effectiveMaxZoom);
  }, [effectiveMaxZoom]);

  const canPan =
    displayWidth !== null &&
    displayHeight !== null &&
    (displayWidth > availW || displayHeight > availH);

  const captureScrollSnapshot = useCallback(() => {
    const viewport = viewportRef.current;

    if (!viewport) {
      return;
    }

    prevScrollRef.current = {
      left: viewport.scrollLeft,
      top: viewport.scrollTop,
      totalWidth: Math.max(viewport.scrollWidth, viewport.clientWidth),
      totalHeight: Math.max(viewport.scrollHeight, viewport.clientHeight),
    };
  }, []);

  useLayoutEffect(() => {
    const viewport = viewportRef.current;

    if (!viewport) {
      return;
    }

    const prevSnapshot = prevScrollRef.current;

    if (prevSnapshot && prevZoomRef.current !== zoom && prevSnapshot.totalWidth > 0 && prevSnapshot.totalHeight > 0) {
      const centerRatioX = (prevSnapshot.left + viewport.clientWidth / 2) / prevSnapshot.totalWidth;
      const centerRatioY = (prevSnapshot.top + viewport.clientHeight / 2) / prevSnapshot.totalHeight;
      const nextTotalWidth = Math.max(viewport.scrollWidth, viewport.clientWidth);
      const nextTotalHeight = Math.max(viewport.scrollHeight, viewport.clientHeight);

      viewport.scrollLeft = Math.max(0, centerRatioX * nextTotalWidth - viewport.clientWidth / 2);
      viewport.scrollTop = Math.max(0, centerRatioY * nextTotalHeight - viewport.clientHeight / 2);
    }

    prevZoomRef.current = zoom;
    captureScrollSnapshot();
  }, [zoom, displayWidth, displayHeight, captureScrollSnapshot]);

  useEffect(() => {
    const viewport = viewportRef.current;

    if (!viewport) {
      return;
    }

    const handleWheel = (event: WheelEvent) => {
      event.preventDefault();
      captureScrollSnapshot();

      const direction = event.deltaY < 0 ? 1 : -1;

      const nextZoom = clampImageZoom(
        zoomRef.current + direction * IMAGE_WHEEL_STEP,
        min,
        maxZoomRef.current,
      );

      if (nextZoom !== zoomRef.current) {
        onZoomChangeRef.current(nextZoom);
      }
    };

    const handleTouchStart = (event: TouchEvent) => {
      if (event.touches.length === 2) {
        const dist = getTouchDistance(event.touches[0], event.touches[1]);

        if (dist > 0) {
          pinchRef.current = {
            initialDistance: dist,
            initialZoom: zoomRef.current,
          };
        }

        return;
      }

      pinchRef.current = null;
    };

    const handleTouchMove = (event: TouchEvent) => {
      if (event.touches.length !== 2) {
        pinchRef.current = null;

        return;
      }

      const pinch = pinchRef.current;
      const currentDist = getTouchDistance(event.touches[0], event.touches[1]);

      if (!pinch || pinch.initialDistance <= 0) {
        if (currentDist > 0) {
          pinchRef.current = {
            initialDistance: currentDist,
            initialZoom: zoomRef.current,
          };
        }

        return;
      }

      event.preventDefault();
      captureScrollSnapshot();

      const rawZoom = Math.round(pinch.initialZoom * (currentDist / pinch.initialDistance));
      const nextZoom = clampImageZoom(rawZoom, min, maxZoomRef.current);

      if (nextZoom !== zoomRef.current) {
        onZoomChangeRef.current(nextZoom);
      }
    };

    const handleTouchEnd = (event: TouchEvent) => {
      if (event.touches.length < 2) {
        pinchRef.current = null;
      }
    };

    viewport.addEventListener('wheel', handleWheel, { passive: false });
    viewport.addEventListener('touchstart', handleTouchStart, { passive: true });
    viewport.addEventListener('touchmove', handleTouchMove, { passive: false });
    viewport.addEventListener('touchend', handleTouchEnd, { passive: true });
    viewport.addEventListener('touchcancel', handleTouchEnd, { passive: true });

    return () => {
      viewport.removeEventListener('wheel', handleWheel);
      viewport.removeEventListener('touchstart', handleTouchStart);
      viewport.removeEventListener('touchmove', handleTouchMove);
      viewport.removeEventListener('touchend', handleTouchEnd);
      viewport.removeEventListener('touchcancel', handleTouchEnd);
    };
  }, [min, max, captureScrollSnapshot]);

  useEffect(() => {
    if (!isDragging) {
      return;
    }

    const handleMouseMove = (event: MouseEvent) => {
      const viewport = viewportRef.current;
      const drag = dragPanRef.current;

      if (!viewport || !drag) {
        return;
      }

      viewport.scrollLeft = drag.startLeft - (event.clientX - drag.startX);
      viewport.scrollTop = drag.startTop - (event.clientY - drag.startY);
    };

    const handleMouseUp = () => {
      dragPanRef.current = null;
      setIsDragging(false);
      captureScrollSnapshot();
    };

    window.addEventListener('mousemove', handleMouseMove);
    window.addEventListener('mouseup', handleMouseUp);

    return () => {
      window.removeEventListener('mousemove', handleMouseMove);
      window.removeEventListener('mouseup', handleMouseUp);
    };
  }, [isDragging, captureScrollSnapshot]);

  const handleMouseDown = (event: React.MouseEvent<HTMLDivElement>) => {
    if (event.button !== 0 || !canPan) {
      return;
    }

    const viewport = viewportRef.current;

    if (!viewport) {
      return;
    }

    event.preventDefault();
    dragPanRef.current = {
      startX: event.clientX,
      startY: event.clientY,
      startLeft: viewport.scrollLeft,
      startTop: viewport.scrollTop,
    };
    setIsDragging(true);
  };

  const handleDoubleClick = () => {
    captureScrollSnapshot();

    let targetZoom = 100;

    if (zoom === 100) {
      if (baseScale !== null && baseScale > 0 && baseScale < 0.5) {
        const nativeTarget = Math.round(100 / baseScale / IMAGE_ZOOM_STEP) * IMAGE_ZOOM_STEP;

        targetZoom = clampImageZoom(nativeTarget, min, effectiveMaxZoom);
      } else {
        targetZoom = clampImageZoom(200, min, effectiveMaxZoom);
      }
    }

    onZoomChange(targetZoom);
  };

  const handleImageLoad = (event: React.SyntheticEvent<HTMLImageElement>) => {
    const img = event.currentTarget;

    setNaturalSize({
      width: img.naturalWidth,
      height: img.naturalHeight,
    });
    setLoading(false);
    setLoadError(false);
  };

  const handleImageError = () => {
    setLoading(false);
    setLoadError(true);
  };

  let cursorClass = 'cursor-default';

  if (canPan) {
    cursorClass = isDragging ? 'cursor-grabbing' : 'cursor-grab';
  }

  return (
    <div
      ref={viewportRef}
      onMouseDown={handleMouseDown}
      onScroll={captureScrollSnapshot}
      className={`relative flex-1 min-h-0 overflow-auto select-none ${cursorClass} ${className}`.trim()}
    >
      {loading && !loadError && (
        <div className="pointer-events-none absolute inset-0 flex items-center justify-center">
          <div className="inline-flex items-center gap-2 rounded-lg bg-white/90 px-3 py-2 text-xs font-medium text-slate-600 shadow-sm border border-slate-200">
            <Loader2 className="h-4 w-4 animate-spin text-blue-600" />
            <span>Memuat gambar...</span>
          </div>
        </div>
      )}

      {loadError ? (
        <div className="flex h-full min-h-[220px] flex-col items-center justify-center gap-3 p-6 text-center">
          <p className="text-sm font-medium text-rose-600">
            Gagal memuat preview gambar.
          </p>
          {downloadUrl && (
            <a
              href={downloadUrl}
              download={alt}
              className="inline-flex items-center gap-2 rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800 transition"
            >
              <Download className="h-4 w-4" />
              Unduh Gambar
            </a>
          )}
        </div>
      ) : (
        <div className="min-w-full min-h-full flex p-3">
          <div className="m-auto flex items-center justify-center">
            <img
              ref={imgRef}
              src={src}
              alt={alt}
              draggable={false}
              onLoad={handleImageLoad}
              onError={handleImageError}
              onDoubleClick={handleDoubleClick}
              style={
                displayWidth !== null && displayHeight !== null
                  ? {
                      width: `${displayWidth}px`,
                      height: `${displayHeight}px`,
                      maxWidth: 'none',
                      maxHeight: 'none',
                    }
                  : { maxWidth: '100%', maxHeight: '100%' }
              }
              className="block rounded shadow-sm bg-white"
            />
          </div>
        </div>
      )}
    </div>
  );
}
