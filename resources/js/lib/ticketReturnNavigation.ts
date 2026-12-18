import { router } from '@inertiajs/react';

export type TicketPortal = 'admin' | 'user';

const STORAGE_KEYS: Record<TicketPortal, string> = {
  admin: 'haloapu:ticket_return:admin',
  user: 'haloapu:ticket_return:user',
};

const ADMIN_DETAIL_PATH = /^\/admin\/tiket\/\d+(?:[/?#]|$)/;

const USER_DETAIL_PATH = /^\/tiket\/\d+(?:[/?#]|$)/;

const ADMIN_FORM_PATHS = [
  /^\/admin\/tiket\/buat(?:[/?#]|$)/,
  /^\/admin\/tickets\/bulk-create(?:[/?#]|$)/,
];

const USER_FORM_PATHS = [
  /^\/tiket\/buat(?:[/?#]|$)/,
  /^\/tiket\/buat-banyak(?:[/?#]|$)/,
];

const USER_RECORDABLE_PREFIXES = [
  '/tiket/riwayat',
  '/dashboard',
  '/monitor',
  '/csat/riwayat',
  '/chat',
  '/notifications',
];

function stripHash(rawUrl: string): string {
  const hashIndex = rawUrl.indexOf('#');

  return hashIndex >= 0 ? rawUrl.slice(0, hashIndex) : rawUrl;
}

function normalizeRelativeUrl(rawUrl: string): string | null {
  const trimmed = rawUrl.trim();

  if (!trimmed) {
    return null;
  }

  if (trimmed.startsWith('/') && !trimmed.startsWith('//')) {
    return stripHash(trimmed);
  }

  if (typeof window === 'undefined') {
    return null;
  }

  try {
    const parsed = new URL(trimmed, window.location.origin);

    if (parsed.origin !== window.location.origin) {
      return null;
    }

    return `${parsed.pathname}${parsed.search}`;
  } catch {
    return null;
  }
}

export function isTicketDetailUrl(url: string, portal: TicketPortal): boolean {
  const normalized = normalizeRelativeUrl(url);

  if (!normalized) {
    return false;
  }

  return portal === 'admin'
    ? ADMIN_DETAIL_PATH.test(normalized)
    : USER_DETAIL_PATH.test(normalized);
}

function isRecordableUrl(url: string, portal: TicketPortal): boolean {
  if (portal === 'admin') {
    if (!url.startsWith('/admin')) {
      return false;
    }

    if (ADMIN_DETAIL_PATH.test(url)) {
      return false;
    }

    return !ADMIN_FORM_PATHS.some((pattern) => pattern.test(url));
  }

  if (url.startsWith('/admin') || USER_DETAIL_PATH.test(url)) {
    return false;
  }

  if (USER_FORM_PATHS.some((pattern) => pattern.test(url))) {
    return false;
  }

  const pathname = url.split('?')[0] ?? '';

  return USER_RECORDABLE_PREFIXES.some(
    (prefix) => pathname === prefix || pathname.startsWith(`${prefix}/`)
  );
}

export function recordTicketReturnUrl(rawUrl: string): void {
  if (typeof window === 'undefined') {
    return;
  }

  const normalized = normalizeRelativeUrl(rawUrl);

  if (!normalized) {
    return;
  }

  const portal: TicketPortal = normalized.startsWith('/admin') ? 'admin' : 'user';

  if (!isRecordableUrl(normalized, portal)) {
    return;
  }

  try {
    window.sessionStorage.setItem(STORAGE_KEYS[portal], normalized);
  } catch {
    // Ignore storage quota or private browsing errors.
  }
}

export function resolveTicketReturnUrl(portal: TicketPortal, fallbackUrl: string): string {
  const safeFallback = normalizeRelativeUrl(fallbackUrl) ?? (portal === 'admin' ? '/admin/tiket' : '/tiket/riwayat');

  if (typeof window === 'undefined') {
    return safeFallback;
  }

  try {
    const stored = window.sessionStorage.getItem(STORAGE_KEYS[portal]);

    if (!stored) {
      return safeFallback;
    }

    const normalized = normalizeRelativeUrl(stored);

    if (!normalized || !isRecordableUrl(normalized, portal)) {
      return safeFallback;
    }

    return normalized;
  } catch {
    return safeFallback;
  }
}

export function navigateBackFromTicketDetail(portal: TicketPortal, fallbackUrl: string): void {
  const targetUrl = resolveTicketReturnUrl(portal, fallbackUrl);

  router.visit(targetUrl, {
    fresh: true,
    preserveState: false,
    preserveScroll: false,
  });
}
