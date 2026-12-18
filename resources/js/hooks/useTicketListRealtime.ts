import axios from 'axios';
import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { subscribe, type TicketListEvents } from '@/lib/realtime';

export interface TicketListPollResponse {
  signature: string;
  tab_counts?: Record<string, number>;
  total?: number;
  latest_ticket_id?: number | null;
}

export interface UseTicketListRealtimeOptions {
  pollUrl: string;
  pollSignature?: string | null;
  onlyProps: string[];
  currentPage: number;
  currentTicketIds: number[];
  currentTabKey: string;
  adminId?: number | null;
  userId?: number | null;
  paused?: boolean;
  enabled?: boolean;
}

const FALLBACK_POLL_MS = 5000;

const WS_SAFETY_POLL_MS = 30000;

const ECHO_DEBOUNCE_MS = 300;

const NEW_ROW_HIGHLIGHT_MS = 8500;

function isWebSocketReady(isSubscribed: boolean): boolean {
  return Boolean(window.Echo?.socketId()) && isSubscribed;
}

function buildPollTarget(pollUrl: string): string {
  if (typeof window === 'undefined') {
    return pollUrl;
  }

  const search = window.location.search;

  if (!search) {
    return pollUrl;
  }

  const separator = pollUrl.includes('?') ? '&' : '?';

  return `${pollUrl}${separator}${search.slice(1)}`;
}

export function useTicketListRealtime({
  pollUrl,
  pollSignature = null,
  onlyProps,
  currentPage,
  currentTicketIds,
  currentTabKey,
  adminId = null,
  userId = null,
  paused = false,
  enabled = true,
}: UseTicketListRealtimeOptions) {
  const [newlyArrivedIds, setNewlyArrivedIds] = useState<number[]>([]);
  const [hasNewerOnFirstPage, setHasNewerOnFirstPage] = useState(false);

  const signatureRef = useRef<string>(pollSignature ?? '');
  signatureRef.current = pollSignature ?? signatureRef.current;

  const onlyPropsRef = useRef<string[]>(onlyProps);
  onlyPropsRef.current = onlyProps;

  const currentPageRef = useRef<number>(currentPage);
  currentPageRef.current = currentPage;

  const pausedRef = useRef<boolean>(paused);
  pausedRef.current = paused;

  const pendingReloadRef = useRef<boolean>(false);
  const reloadFromRealtimeRef = useRef<boolean>(false);
  const inFlightPollRef = useRef<boolean>(false);
  const reloadActiveRef = useRef<boolean>(false);
  const pollAbortRef = useRef<AbortController | null>(null);
  const debounceTimerRef = useRef<number | null>(null);
  const highlightTimerRef = useRef<number | null>(null);
  const requestSeqRef = useRef<number>(0);

  const subscribedRef = useRef<boolean>(false);
  const knownIdsRef = useRef<Set<number>>(new Set(currentTicketIds));
  const prevTabKeyRef = useRef<string>(currentTabKey);
  const baselineLatestIdRef = useRef<number | null>(currentTicketIds[0] ?? null);
  const baselineTotalRef = useRef<number | null>(null);

  const clearNewerBanner = useCallback(() => {
    setHasNewerOnFirstPage(false);
  }, []);

  // Track newly arrived rows vs. manual tab/filter/page navigation.
  useEffect(() => {
    if (prevTabKeyRef.current !== currentTabKey) {
      prevTabKeyRef.current = currentTabKey;
      knownIdsRef.current = new Set(currentTicketIds);
      baselineLatestIdRef.current = currentTicketIds[0] ?? null;
      baselineTotalRef.current = null;
      reloadFromRealtimeRef.current = false;
      signatureRef.current = pollSignature ?? '';
      setNewlyArrivedIds([]);
      setHasNewerOnFirstPage(false);

      return;
    }

    if (pollSignature) {
      signatureRef.current = pollSignature;
    }

    if (reloadFromRealtimeRef.current) {
      reloadFromRealtimeRef.current = false;

      if (currentPage === 1) {
        const freshIds: number[] = [];

        for (const id of currentTicketIds) {
          if (!knownIdsRef.current.has(id)) {
            freshIds.push(id);
          }
        }

        if (freshIds.length > 0) {
          setNewlyArrivedIds(freshIds);

          if (highlightTimerRef.current !== null) {
            window.clearTimeout(highlightTimerRef.current);
          }

          highlightTimerRef.current = window.setTimeout(() => {
            setNewlyArrivedIds([]);
          }, NEW_ROW_HIGHLIGHT_MS);
        }
      }
    }

    knownIdsRef.current = new Set(currentTicketIds);
  }, [currentTabKey, currentTicketIds, currentPage, pollSignature]);

  useEffect(() => {
    return () => {
      if (highlightTimerRef.current !== null) {
        window.clearTimeout(highlightTimerRef.current);
      }
    };
  }, []);

  const triggerPartialReload = useCallback(() => {
    if (!enabled) {
      return;
    }

    if (pausedRef.current) {
      pendingReloadRef.current = true;

      return;
    }

    if (reloadActiveRef.current) {
      pendingReloadRef.current = true;

      return;
    }

    pendingReloadRef.current = false;
    reloadActiveRef.current = true;
    reloadFromRealtimeRef.current = true;

    router.reload({
      only: onlyPropsRef.current,
      async: true,
      showProgress: false,
      onFinish: () => {
        reloadActiveRef.current = false;

        if (pendingReloadRef.current && !pausedRef.current) {
          pendingReloadRef.current = false;
          triggerPartialReload();
        }
      },
    });
  }, [enabled]);

  useEffect(() => {
    if (!paused && pendingReloadRef.current) {
      triggerPartialReload();
    }
  }, [paused, triggerPartialReload]);

  const checkNow = useCallback(async () => {
    if (!enabled || !pollUrl || inFlightPollRef.current) {
      return;
    }

    if (typeof document !== 'undefined' && document.hidden) {
      return;
    }

    const requestSeq = ++requestSeqRef.current;

    if (pollAbortRef.current) {
      pollAbortRef.current.abort();
    }

    const controller = new AbortController();
    pollAbortRef.current = controller;
    inFlightPollRef.current = true;

    try {
      const target = buildPollTarget(pollUrl);

      const response = await axios.get<TicketListPollResponse>(target, {
        signal: controller.signal,
        headers: {
          'Cache-Control': 'no-cache',
        },
      });

      if (controller.signal.aborted || requestSeq !== requestSeqRef.current) {
        return;
      }

      const nextSignature = response.data?.signature ?? '';
      const nextTotal = response.data?.total;
      const nextLatestId = response.data?.latest_ticket_id ?? null;

      if (
        currentPageRef.current > 1 &&
        ((nextLatestId !== null &&
          baselineLatestIdRef.current !== null &&
          nextLatestId !== baselineLatestIdRef.current) ||
          (nextTotal !== undefined &&
            baselineTotalRef.current !== null &&
            nextTotal > baselineTotalRef.current))
      ) {
        setHasNewerOnFirstPage(true);
      }

      if (nextLatestId !== null) {
        baselineLatestIdRef.current = nextLatestId;
      }

      if (nextTotal !== undefined) {
        baselineTotalRef.current = nextTotal;
      }

      if (nextSignature && nextSignature !== signatureRef.current) {
        signatureRef.current = nextSignature;
        triggerPartialReload();
      }
    } catch {
      // Transient network errors or aborted checks recover on the next poll or Echo event.
    } finally {
      if (pollAbortRef.current === controller) {
        pollAbortRef.current = null;
      }

      inFlightPollRef.current = false;
    }
  }, [enabled, pollUrl, triggerPartialReload]);

  const scheduleCheck = useCallback(
    (delayMs: number) => {
      if (!enabled) {
        return;
      }

      if (debounceTimerRef.current !== null) {
        window.clearTimeout(debounceTimerRef.current);
      }

      debounceTimerRef.current = window.setTimeout(() => {
        debounceTimerRef.current = null;
        void checkNow();
      }, delayMs);
    },
    [enabled, checkNow]
  );

  useEffect(() => {
    if (!enabled) {
      subscribedRef.current = false;

      return;
    }

    subscribedRef.current = false;

    const cleanups: Array<() => void> = [];

    if (adminId !== null && adminId > 0) {
      cleanups.push(
        subscribe<TicketListEvents>('admin.tickets', {
          '.pusher:subscription_succeeded': () => {
            subscribedRef.current = true;
            scheduleCheck(100);
          },
          '.pusher:subscription_error': () => {
            subscribedRef.current = false;
          },
          '.TicketListUpdated': () => {
            scheduleCheck(ECHO_DEBOUNCE_MS);
          },
        })
      );

      cleanups.push(
        subscribe<TicketListEvents>(`App.Models.Admin.${adminId}`, {
          '.ActiveAssignedTicketChanged': () => {
            scheduleCheck(ECHO_DEBOUNCE_MS);
          },
          '.Illuminate\\Notifications\\Events\\BroadcastNotificationCreated': (notification) => {
            if (
              notification.ticket_id ||
              String(notification.type ?? '').includes('ticket')
            ) {
              scheduleCheck(ECHO_DEBOUNCE_MS);
            }
          },
        })
      );
    }

    if (userId !== null && userId > 0) {
      cleanups.push(
        subscribe<TicketListEvents>(`App.Models.User.${userId}`, {
          '.pusher:subscription_succeeded': () => {
            subscribedRef.current = true;
            scheduleCheck(100);
          },
          '.pusher:subscription_error': () => {
            subscribedRef.current = false;
          },
          '.TicketListUpdated': () => {
            scheduleCheck(ECHO_DEBOUNCE_MS);
          },
          '.Illuminate\\Notifications\\Events\\BroadcastNotificationCreated': (notification) => {
            if (
              notification.ticket_id ||
              String(notification.type ?? '').includes('ticket')
            ) {
              scheduleCheck(ECHO_DEBOUNCE_MS);
            }
          },
        })
      );
    }

    // Immediate sync on mount catches tickets created while navigating back.
    scheduleCheck(80);

    let lastPollAt = Date.now();

    const intervalId = window.setInterval(() => {
      if (typeof document !== 'undefined' && document.hidden) {
        return;
      }

      const wsReady = isWebSocketReady(subscribedRef.current);
      const targetMs = wsReady ? WS_SAFETY_POLL_MS : FALLBACK_POLL_MS;
      const now = Date.now();

      if (now - lastPollAt < targetMs - 200) {
        return;
      }

      lastPollAt = now;
      void checkNow();
    }, FALLBACK_POLL_MS);

    const handleVisibilityOrFocus = () => {
      if (typeof document !== 'undefined' && !document.hidden) {
        lastPollAt = Date.now();
        void checkNow();
      }
    };

    const handlePopState = () => {
      lastPollAt = Date.now();
      scheduleCheck(60);
    };

    const handlePageShow = (event: PageTransitionEvent) => {
      if (event.persisted) {
        lastPollAt = Date.now();
        void checkNow();
      }
    };

    document.addEventListener('visibilitychange', handleVisibilityOrFocus);
    window.addEventListener('focus', handleVisibilityOrFocus);
    window.addEventListener('popstate', handlePopState);
    window.addEventListener('pageshow', handlePageShow);

    return () => {
      for (const cleanup of cleanups) {
        cleanup();
      }

      window.clearInterval(intervalId);
      document.removeEventListener('visibilitychange', handleVisibilityOrFocus);
      window.removeEventListener('focus', handleVisibilityOrFocus);
      window.removeEventListener('popstate', handlePopState);
      window.removeEventListener('pageshow', handlePageShow);
      subscribedRef.current = false;

      if (debounceTimerRef.current !== null) {
        window.clearTimeout(debounceTimerRef.current);
        debounceTimerRef.current = null;
      }

      if (pollAbortRef.current) {
        pollAbortRef.current.abort();
        pollAbortRef.current = null;
      }
    };
  }, [enabled, adminId, userId, checkNow, scheduleCheck]);

  return {
    newlyArrivedIds,
    hasNewerOnFirstPage,
    clearNewerBanner,
  };
}
