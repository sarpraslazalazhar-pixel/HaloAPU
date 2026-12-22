import React, { useState, useEffect, useRef, useCallback } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import toast, { Toaster } from 'react-hot-toast';
import {
 LayoutDashboard,
 Ticket,
 Database,
 FileEdit,
 Clock,
 Bell,
 Star,
 Settings,
 Users,
 Shield,
 LogOut,
 ChevronDown,
 ChevronLeft,
 ChevronRight,
 User,
 MoreHorizontal,
 Grid3X3,
 Sparkles,
 MessageSquare,
 Smartphone,
 Bot,
 ExternalLink,
  UserCheck,
  Activity,
  PlusCircle,
  BookOpen,
  ClipboardCheck,
  QrCode,
  CalendarClock,
} from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Sheet, SheetContent } from '@/Components/ui/sheet';
import {
 DropdownMenu,
 DropdownMenuContent,
 DropdownMenuGroup,
 DropdownMenuItem,
 DropdownMenuLabel,
 DropdownMenuTrigger,
} from "@/Components/ui/dropdown-menu";
import {
 Tooltip,
 TooltipContent,
 TooltipProvider,
 TooltipTrigger
} from "@/Components/ui/tooltip";

import { motion, AnimatePresence } from 'framer-motion';
import { accordionVariants, navItemHover } from '@/lib/animationConfig';
import { subscribe as subscribeChannel, type NotificationEvents } from '@/lib/realtime';
import PageTransition from '@/Components/PageTransition';
import ActiveAssignedTicket from '@/Components/ActiveAssignedTicket';
import NotificationBell from '@/Components/NotificationBell';
import WebUpdateButton from '@/Components/WebUpdateButton';
import { BottomNav } from '@/Components/BottomNav';
import type { BottomNavItem } from '@/Components/BottomNav';
import { useIdleTimer } from '@/hooks/useIdleTimer';
import { useWebPush } from '@/hooks/useWebPush';
import { useNotificationSound } from '@/hooks/useNotificationSound';
import { useChatUnread } from '@/hooks/useChatUnread';

const ProfileModal = React.lazy(() => import('@/Components/ProfileModal'));

interface AdminLayoutProps {
 children: React.ReactNode;
 title?: string;
 hideBottomNav?: boolean;
}

interface NavSubItem {
 label: string;
 icon?: any;
 route: string;
 permissionGroup?: string;
 superAdminOnly?: boolean;
 isExternal?: boolean;
}

interface NavItem {
  type: 'link' | 'header' | 'dropdown';
  label: string;
  icon?: any;
  route?: string;
  permissionGroup?: string;
  superAdminOnly?: boolean;
  isExternal?: boolean;
  children?: NavSubItem[];
  allowWorkloadAssessors?: boolean;
}

function isRouteActive(url: string, routePath?: string): boolean {
  if (!routePath) return false;
  const pathOnly = url.split('?')[0].split('#')[0];

  // /admin/tiket/buat hanya mengaktifkan "Ajukan Tiket", bukan "Tiketing"
  if (routePath === '/admin/tiket' && pathOnly === '/admin/tiket/buat') return false;

  return pathOnly === routePath || pathOnly.startsWith(routePath + '/');
}

const TICKET_REPORT_PATH = '/admin/laporan/tiket';

const adminNavItems: NavItem[] = [
  { type: 'link', label: 'Dasbor', icon: LayoutDashboard, route: '/admin/dashboard' },
  { type: 'link', label: 'Pesan', icon: MessageSquare, route: '/admin/chat' },
  { type: 'link', label: 'Tiketing', icon: Ticket, route: '/admin/tiket' },
  { type: 'link', label: 'Ajukan Tiket', icon: PlusCircle, route: '/admin/tiket/buat' },
  { type: 'link', label: 'Monitor Grid', icon: Grid3X3, route: '/admin/monitor' },
  {
    type: 'dropdown',
    label: 'Ibadah',
    icon: BookOpen,
    children: [
      { label: 'Jadwal Shalat', icon: Clock, route: '/admin/ibadah/shalat' },
      { label: 'Dzikir Pagi & Petang', icon: Sparkles, route: '/admin/ibadah/dzikir' },
      { label: "Al-Qur'an", icon: BookOpen, route: '/admin/ibadah/quran' },
    ]
  },

  { type: 'header', label: 'KEBERSIHAN OB', permissionGroup: 'akses-kelola-kebersihan' },
  {
    type: 'dropdown',
    label: 'Kebersihan OB',
    icon: ClipboardCheck,
    permissionGroup: 'akses-kelola-kebersihan',
    children: [
      { label: 'Master Area & QR', icon: QrCode, route: '/admin/cleaning/areas', permissionGroup: 'akses-kelola-kebersihan' },
      { label: 'Tugas & Jadwal', icon: CalendarClock, route: '/admin/cleaning/schedules', permissionGroup: 'akses-kelola-kebersihan' },
      { label: 'Monitoring OB', icon: ClipboardCheck, route: '/admin/cleaning/monitor', permissionGroup: 'akses-kelola-kebersihan' },
    ]
  },

  { type: 'header', label: 'MASTER DATA' },
  {
    type: 'dropdown',
    label: 'Layanan',
    icon: Database,
    permissionGroup: 'akses-layanan',
    children: [
      { label: 'Kanal Layanan', icon: Database, route: '/admin/master/unit', permissionGroup: 'akses-layanan' },
      { label: 'Jenis Layanan', icon: Database, route: '/admin/master/sub-unit', permissionGroup: 'akses-layanan' },
    ]
  },
  {
    type: 'dropdown',
    label: 'Struktur',
    icon: Users,
    permissionGroup: 'akses-struktur',
    children: [
      { label: 'Divisi', icon: Users, route: '/admin/master/divisi', permissionGroup: 'akses-struktur' },
      { label: 'Sub Divisi', icon: Users, route: '/admin/master/unit-organisasi', permissionGroup: 'akses-struktur' },
      { label: 'Jabatan', icon: Users, route: '/admin/master/jabatan', permissionGroup: 'akses-struktur' },
    ]
  },

  { type: 'header', label: 'KONFIGURASI', permissionGroup: 'akses-konfigurasi' },
  {
    type: 'dropdown',
    label: 'Konfigurasi',
    icon: Settings,
    permissionGroup: 'akses-konfigurasi',
    children: [
      { label: 'Form', icon: FileEdit, route: '/admin/peraturan-form', permissionGroup: 'akses-konfigurasi' },
      { label: 'SLA', icon: Clock, route: '/admin/sla-config', permissionGroup: 'akses-konfigurasi' },
      { label: 'Reminder', icon: Bell, route: '/admin/reminder-config', permissionGroup: 'akses-konfigurasi' },
      { label: 'Lock Device', icon: Smartphone, route: '/admin/device-lock-config', permissionGroup: 'akses-konfigurasi' },
      { label: 'Sistem', icon: Settings, route: '/admin/konfigurasi', permissionGroup: 'akses-konfigurasi' },
      { label: 'Pulse Monitor', icon: Activity, route: '/admin/pulse', isExternal: true, superAdminOnly: true },
    ]
  },

  { type: 'header', label: 'LAPORAN', permissionGroup: 'akses-laporan', allowWorkloadAssessors: true },
  { type: 'link', label: 'CSAT', icon: Star, route: '/admin/csat', permissionGroup: 'akses-laporan' },
  { type: 'link', label: 'Tiket', icon: Ticket, route: TICKET_REPORT_PATH, permissionGroup: 'akses-laporan', allowWorkloadAssessors: true },
  { type: 'link', label: 'Kinerja Individu', icon: UserCheck, route: '/admin/laporan/kinerja-operator', permissionGroup: 'akses-laporan' },

  { type: 'header', label: 'MANAJEMEN AKUN', permissionGroup: 'akses-manajemen-akun' },
  { type: 'link', label: 'Manajemen Peran', icon: Shield, route: '/admin/manajemen-peran', permissionGroup: 'akses-manajemen-akun' },
  { type: 'link', label: 'Manajemen Operator', icon: Shield, route: '/admin/manajemen-operator', permissionGroup: 'akses-manajemen-akun' },
  { type: 'link', label: 'Manajemen Pengguna', icon: Users, route: '/admin/manajemen-user', permissionGroup: 'akses-manajemen-akun' },
];

function NavLink({ item, active, isCollapsed, badge, badgeLabel, href = item.route!, onClick }: {
  item: NavItem;
  active: boolean;
  isCollapsed: boolean;
  badge?: number;
  badgeLabel?: string;
  href?: string;
  onClick?: () => void;
}) {
  const Icon = item.icon;

  const content = (
    <div
      title={badgeLabel ?? (isCollapsed ? item.label : undefined)}
      className={`group relative flex items-center transition-all duration-200 ${isCollapsed
        ? 'h-10 w-10 justify-center rounded-xl mx-auto'
        : 'gap-3 rounded-xl px-3.5 py-2.5 text-sm font-medium w-full'
      } ${active
        ? 'bg-sky-500/10 text-sky-600 font-semibold shadow-sm border border-sky-200/50 '
        : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground'
      }`}
    >
      <Icon className={`h-4 w-4 shrink-0 transition-transform duration-200 ${active ? 'scale-110 text-sky-500 ' : 'group-hover:scale-110'}`} />
      {!isCollapsed && <span className="truncate">{item.label}</span>}
      {!isCollapsed && item.isExternal && <ExternalLink className="ml-auto h-3 w-3 opacity-60 group-hover:opacity-100" />}
      {badge && badge > 0 ? (
        isCollapsed ? (
          <span className="absolute top-1.5 right-1.5 h-2.5 w-2.5 rounded-full bg-rose-500 ring-2 ring-white" />
        ) : (
          <span className={`ml-auto rounded-full px-1.5 py-0.5 text-[10px] font-bold leading-none text-white shadow-xs ${badgeLabel ? 'bg-rose-700' : 'bg-rose-500'}`}>
            {badge > 99 ? '99+' : badge}
          </span>
        )
      ) : null}
    </div>
  );

  return (
    <motion.div variants={navItemHover} initial="rest" whileHover="hover" className="w-full">
      {item.isExternal ? (
        <a href={item.route!} target="_blank" rel="noopener noreferrer" className="block w-full">
          {content}
        </a>
      ) : (
        <Link href={href} aria-label={badgeLabel ? `${item.label}, ${badgeLabel}` : isCollapsed ? item.label : undefined} onClick={onClick} className="block w-full">
          {content}
        </Link>
      )}
    </motion.div>
  );
}

function NavDropdown({ item, isCollapsed, url, permissions, isSuperAdmin }: { item: NavItem; isCollapsed: boolean; url: string; permissions?: string[]; isSuperAdmin?: boolean }) {
  const visibleChildren = item.children?.filter(child => {
    if (child.superAdminOnly && !isSuperAdmin) return false;

    return isSuperAdmin || !child.permissionGroup || (permissions && permissions.includes(child.permissionGroup));
  }) || [];

  if (visibleChildren.length === 0) return null;

  const isChildActive = visibleChildren.some(child => isRouteActive(url, child.route));
  const [isOpen, setIsOpen] = useState(isChildActive);
  const [popoverOpen, setPopoverOpen] = useState(false);
  const popoverRef = React.useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (isChildActive) {
      setIsOpen(true);
    }
  }, [url]);

  useEffect(() => {
    if (!popoverOpen) return;

    const handleClick = (e: MouseEvent) => {
      // SAFETY: MouseEvent.target is an EventTarget; contains() requires Node, which all DOM elements implement.
      if (popoverRef.current && !popoverRef.current.contains(e.target as Node)) {
        setPopoverOpen(false);
      }
    };

    document.addEventListener('mousedown', handleClick);

    return () => document.removeEventListener('mousedown', handleClick);
  }, [popoverOpen]);

  const Icon = item.icon;

  if (isCollapsed) {
    return (
      <div className="relative flex justify-center w-full">
        <DropdownMenu open={popoverOpen} onOpenChange={setPopoverOpen}>
          <DropdownMenuTrigger
            aria-label={item.label}
            className={`group relative flex h-10 w-10 items-center justify-center rounded-xl transition-all duration-200 cursor-pointer outline-none ${isChildActive || popoverOpen
              ? 'bg-sky-500/10 text-sky-600 font-semibold border border-sky-200/50 shadow-sm'
              : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground'
            }`}
          >
            <Icon className={`h-4 w-4 shrink-0 transition-transform duration-200 ${isChildActive || popoverOpen ? 'scale-110 text-sky-500 ' : 'group-hover:scale-110'}`} />
          </DropdownMenuTrigger>

          <DropdownMenuContent side="right" align="start" sideOffset={10} className="w-52 p-1.5 z-[100] shadow-xl border bg-popover">
            <div className="text-xs font-bold text-sky-600 px-2.5 py-1.5 border-b mb-1 flex items-center gap-2">
              <Icon className="h-3.5 w-3.5" />
              <span>{item.label}</span>
            </div>
            <div className="space-y-0.5">
              {visibleChildren.map((child, idx) => {
                const active = isRouteActive(url, child.route);
                const ChildIcon = child.icon || Icon;

                const linkContent = (
                  <>
                    <ChildIcon className={`h-3.5 w-3.5 shrink-0 ${active ? 'text-sky-500' : ''}`} />
                    <span className="truncate">{child.label}</span>
                    {child.isExternal && <ExternalLink className="ml-auto h-3 w-3 opacity-60" />}
                  </>
                );

                return child.isExternal ? (
                  <a
                    key={idx}
                    href={child.route}
                    target="_blank"
                    rel="noopener noreferrer"
                    onClick={() => setPopoverOpen(false)}
                    className={`flex items-center gap-2.5 px-2.5 py-2 text-xs font-medium rounded-lg cursor-pointer transition-colors w-full outline-none ${active
                      ? 'bg-sky-500/15 text-sky-600 font-semibold'
                      : 'text-muted-foreground hover:bg-muted/70 hover:text-foreground hover:bg-muted/50'
                    }`}
                  >
                    {linkContent}
                  </a>
                ) : (
                  <Link
                    key={idx}
                    href={child.route}
                    onClick={() => setPopoverOpen(false)}
                    className={`flex items-center gap-2.5 px-2.5 py-2 text-xs font-medium rounded-lg cursor-pointer transition-colors w-full outline-none ${active
                      ? 'bg-sky-500/15 text-sky-600 font-semibold'
                      : 'text-muted-foreground hover:bg-muted/70 hover:text-foreground hover:bg-muted/50'
                    }`}
                  >
                    {linkContent}
                  </Link>
                );
              })}
            </div>
          </DropdownMenuContent>
        </DropdownMenu>
      </div>
    );
  }

  return (
    <div className="flex flex-col gap-0.5">
      <button
        type="button"
        onClick={() => setIsOpen(!isOpen)}
        className={`group relative flex items-center justify-between gap-3 rounded-xl px-3.5 py-2.5 text-sm font-medium w-full transition-all duration-200 ${isChildActive
          ? 'bg-sky-500/10 text-sky-600 font-semibold'
          : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground'
        }`}
      >
        <div className="flex items-center gap-3 min-w-0">
          <Icon className={`h-4 w-4 shrink-0 transition-transform duration-200 ${isChildActive ? 'scale-110 text-sky-500 ' : 'group-hover:scale-110'}`} />
          <span className="truncate">{item.label}</span>
        </div>
        <ChevronDown className={`h-4 w-4 shrink-0 transition-transform duration-200 ${isOpen ? 'rotate-180 text-foreground' : 'text-muted-foreground'}`} />
      </button>

      <AnimatePresence initial={false}>
        {isOpen && (
          <motion.div
            variants={accordionVariants}
            initial="closed"
            animate="open"
            exit="closed"
            className="flex flex-col gap-0.5 ml-4 pl-3 border-l border-border/60 py-1"
          >
            {visibleChildren.map((child, idx) => {
              const active = isRouteActive(url, child.route);
              const ChildIcon = child.icon;

              const linkContent = (
                <>
                  {ChildIcon ? (
                    <ChildIcon className={`h-3.5 w-3.5 shrink-0 ${active ? 'text-sky-500' : ''}`} />
                  ) : (
                    <span className={`h-1.5 w-1.5 rounded-full shrink-0 ${active ? 'bg-sky-500' : 'bg-muted-foreground/40'}`} />
                  )}
                  <span className="truncate">{child.label}</span>
                  {child.isExternal && <ExternalLink className="ml-auto h-3 w-3 opacity-60" />}
                </>
              );

              return (
                <motion.div key={idx} variants={navItemHover} initial="rest" whileHover="hover">
                  {child.isExternal ? (
                    <a
                      href={child.route}
                      target="_blank"
                      rel="noopener noreferrer"
                      className={`flex items-center gap-2.5 rounded-lg px-3 py-2 text-xs font-medium transition-all duration-150 ${active
                        ? 'bg-sky-500/15 text-sky-600 font-semibold shadow-xs'
                        : 'text-muted-foreground hover:bg-muted/50 hover:text-foreground'
                      }`}
                    >
                      {linkContent}
                    </a>
                  ) : (
                    <Link
                      href={child.route}
                      className={`flex items-center gap-2.5 rounded-lg px-3 py-2 text-xs font-medium transition-all duration-150 ${active
                        ? 'bg-sky-500/15 text-sky-600 font-semibold shadow-xs'
                        : 'text-muted-foreground hover:bg-muted/50 hover:text-foreground'
                      }`}
                    >
                      {linkContent}
                    </Link>
                  )}
                </motion.div>
              );
            })}
          </motion.div>
        )}
      </AnimatePresence>
    </div>
  );
}

export default function AdminLayout({ children, title, hideBottomNav }: AdminLayoutProps) {
 const { auth, flash, appConfig, activeAssignedTicket, errors: pageErrors } = usePage<any>().props;
 const admin = auth.admin || auth.user;
 const [profileOpen, setProfileOpen] = useState(false);
 const [sidebarOpen, setSidebarOpen] = useState(false);
 const { subscribe } = useWebPush(admin);

  // Sound URL
  const soundUrl = appConfig?.notification_sound_path
    ? `/system/notification-sound?v=${encodeURIComponent(appConfig.notification_sound_path)}`
    : '/sounds/ting-ting-ting.wav';

  const soundEnabled = admin?.notify_sound !== false;
  const { isMuted, play } = useNotificationSound({ soundUrl, enabled: soundEnabled });
  const isMutedRef = useRef(isMuted);

  // Sync isMuted state ke ref
  useEffect(() => {
    isMutedRef.current = isMuted;
  }, [isMuted]);

  const playNotificationSound = useCallback(() => {
    if (!isMutedRef.current && soundEnabled) {
      play();
    }
  }, [play, soundEnabled]);

  // Collapsed sidebar state with localStorage persistence
  const [isCollapsed, setIsCollapsed] = useState<boolean>(() => {
    if (typeof window !== 'undefined') {
      return localStorage.getItem('admin_sidebar_collapsed') === 'true';
    }

    return false;
  });

  const toggleCollapse = () => {
    setIsCollapsed(prev => {
      const next = !prev;

      if (typeof window !== 'undefined') {
        localStorage.setItem('admin_sidebar_collapsed', String(next));
      }

      return next;
    });
  };

  useIdleTimer('/admin/logout', undefined, !(auth?.remembered?.admin ?? false));

  useEffect(() => {
    if (flash?.success) toast.success(flash.success, { id: 'flash-success' });

    if (flash?.error) toast.error(flash.error, { id: 'flash-error' });

    if (flash?.message) toast(flash.message, { id: 'flash-message' });

    // Validation errors (back()->withErrors(...)) were previously swallowed outside forms.
    const firstError = Object.values(pageErrors ?? {}).flat()[0];

    if (firstError && firstError !== flash?.error) {
      toast.error(String(firstError), { id: 'page-error' });
    }

    // Listen for Echo notifications
    if (window.Echo && admin) {
      // Cek apakah sudah ditanya hari ini
      const lastAskedStr = localStorage.getItem('notif_last_asked');
      const lastAsked = lastAskedStr ? parseInt(lastAskedStr, 10) : 0;
      const now = Date.now();
      const oneDay = 24 * 60 * 60 * 1000;
      const shouldAsk = (now - lastAsked) > oneDay;

      // Proactive notification permission request
      if ('Notification' in window && Notification.permission === 'default' && shouldAsk) {
        toast((t) => (
          <div className="flex flex-col gap-2">
            <span className="text-sm font-medium">Aktifkan Notifikasi Browser</span>
            <span className="text-xs text-muted-foreground">Terima pemberitahuan saat ada tiket baru atau update.</span>
            <div className="flex gap-2 justify-end mt-1">
              <Button size="sm" variant="outline" onClick={() => {
                localStorage.setItem('notif_last_asked', Date.now().toString());
                toast.dismiss(t.id);
              }}>Nanti</Button>
              <Button size="sm" onClick={() => {
                localStorage.setItem('notif_last_asked', Date.now().toString());
                toast.dismiss(t.id);
                Notification.requestPermission().then((permission) => {
                  if (permission === 'granted') {
                    subscribe();
                    toast.success('Notifikasi diaktifkan!');
                  }
                });
              }}>Aktifkan</Button>
            </div>
          </div>
        ), { duration: Infinity, id: 'notif-request', position: 'bottom-right' });
      }

      // Ref-counted: chat hooks and page listeners share this same channel.
      const leave = subscribeChannel<NotificationEvents>(`App.Models.Admin.${admin.id}`, {
        '.Illuminate\\Notifications\\Events\\BroadcastNotificationCreated': (notification) => {
          // Mainkan suara notifikasi jika diizinkan
          if (admin?.notify_sound !== false) {
            playNotificationSound();
          }

          if (admin?.notify_browser !== false && 'Notification' in window && Notification.permission === 'granted') {
            const n = new Notification(notification.title || 'Pemberitahuan Baru', {
              body: notification.message || '',
              icon: '/images/logo.png',
              // Tag = id notifikasi, sama dengan jalur polling => tidak dobel.
              tag: notification.id ? `notif-${notification.id}` : undefined,
            });

            n.onclick = () => {
              window.focus();

              if (notification.url) {
                window.location.href = notification.url;
              }

              n.close();
            };
          }

          if (admin?.notify_inapp !== false) {
            toast.success(notification.title || 'Pemberitahuan Baru', { id: `notif-${Date.now()}` });
          }
        },
      });

      return leave;
    }
  }, [flash, pageErrors, admin]);

  const url = usePage().url;
  const isActive = (routePath: string) => isRouteActive(url, routePath);

  const systemName = appConfig?.nama_sistem || 'HALO APU';
  const faviconUrl = appConfig?.favicon_path ? `/storage/${appConfig.favicon_path}` : '/favicon.ico';
  const logoUrl = appConfig?.logo_path ? `/storage/${appConfig.logo_path}` : null;

  const { unreadCount } = useChatUnread({
    user: admin,
    isAdmin: true,
    pageTitle: title,
    systemName,
    faviconUrl,
  });

  const [workloadCount, setWorkloadCount] = useState(0);
  const canAssessWorkload = !!auth?.can_assess_ticket_workload;
  const workloadBadge = canAssessWorkload ? workloadCount : 0;
  const workloadLabel = workloadBadge > 0 ? `${workloadBadge} tiket perlu dinilai` : undefined;

  useEffect(() => {
    if (!canAssessWorkload) return;

    let request: AbortController | undefined;

    const refresh = async () => {
      if (document.hidden) return;
      request?.abort();
      const controller = new AbortController();
      request = controller;

      try {
        const response = await fetch(route('admin.laporan.tiket.workload-count'), {
          headers: { Accept: 'application/json' },
          signal: controller.signal,
        });

        if (response.ok) {
          const { count } = await response.json();

          if (!controller.signal.aborted) setWorkloadCount(count);
        } else if (!controller.signal.aborted && (response.status === 401 || response.status === 403)) {
          setWorkloadCount(0);
        }
      } catch {
        // Keep the last count until the next refresh.
      }
    };

    void refresh();
    const interval = window.setInterval(refresh, 30000);
    const stopListening = router.on('success', refresh);
    document.addEventListener('visibilitychange', refresh);

    return () => {
      request?.abort();
      window.clearInterval(interval);
      stopListening();
      document.removeEventListener('visibilitychange', refresh);
    };
  }, [canAssessWorkload, auth?.admin?.id]);

  const renderSidebar = (collapsed: boolean) => (
    <div className="flex h-full min-h-0 flex-col justify-between">
      {/* Header / Brand Logo */}
      <div className={`flex h-14 shrink-0 items-center border-b px-4 lg:h-[60px] transition-all duration-300 ${collapsed ? 'justify-center' : 'justify-between'
      }`}>
        <Link href="/admin/dashboard" className="flex items-center gap-2.5 min-w-0">
          {collapsed ? (
            <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-sky-500/10 p-1.5 transition-all hover:scale-105 border border-sky-200/50 shadow-sm">
              <img
                src={faviconUrl}
                alt="Favicon"
                className="h-full w-full object-contain"
                onError={(e) => {
                  // SAFETY: onError target is the <img> HTMLElement; the event is synthetic React SyntheticEvent whose target has a style property.
                  (e.target as HTMLElement).style.display = 'none';
                }}
              />
            </div>
          ) : (
            logoUrl ? (
              <img id="displayBannerImg" src={logoUrl} alt="Banner Logo" width={180} height={40} loading="eager" decoding="async" className="h-10 max-w-[180px] object-contain transition-all" />
            ) : (
              <div className="flex items-center gap-2">
                <Sparkles className="h-5 w-5 text-sky-500" />
                <span className="text-base font-bold tracking-tight text-foreground">{systemName}</span>
              </div>
            )
          )}
        </Link>
      </div>

      {/* Navigation Items */}
      <div className="flex-1 min-h-0 overflow-y-auto py-4 px-2.5 sidebar-scroll">
        <nav className="flex flex-col gap-1 pb-6">
          {adminNavItems.map((item, index) => {
            // Check superAdminOnly
            if (item.superAdminOnly && !auth?.is_super_admin) {
              return null;
            }

            // Check permissions
            const allowedAsAssessor = item.allowWorkloadAssessors && !!auth?.can_assess_ticket_workload;

            if (!allowedAsAssessor && !auth?.is_super_admin && item.permissionGroup && auth.permissions && !auth.permissions.includes(item.permissionGroup)) {
              return null;
            }

            if (item.type === 'header') {
              if (collapsed) {
                return (
                  <div key={index} className="my-2 border-t border-border/60 mx-2" />
                );
              }

              return (
                <div key={index} className="px-3 pt-4 pb-1">
                  <p className="text-[11px] font-bold text-muted-foreground/70 uppercase tracking-widest">
                    {item.label}
                  </p>
                </div>
              );
            }

            if (item.type === 'dropdown') {
              return (
                <NavDropdown
                  key={index}
                  item={item}
                  isCollapsed={collapsed}
                  url={url}
                  permissions={auth.permissions}
                  isSuperAdmin={auth?.is_super_admin}
                />
              );
            }

            const active = item.route ? isActive(item.route) : false;
            const isTicketReport = item.route === TICKET_REPORT_PATH;
            const badge = item.label === 'Pesan' ? unreadCount : isTicketReport ? workloadBadge : undefined;

            return (
              <NavLink
                key={index}
                item={item}
                active={active}
                isCollapsed={collapsed}
                badge={badge}
                badgeLabel={isTicketReport ? workloadLabel : undefined}
                href={isTicketReport && workloadLabel ? `${TICKET_REPORT_PATH}?workload=unassessed#rincian-tiket` : item.route}
                onClick={isTicketReport ? () => setSidebarOpen(false) : undefined}
              />
            );
          })}
        </nav>
      </div>

      {/* Footer User Info */}
      <div className="shrink-0 border-t p-2.5 bg-background">
        {collapsed ? (
          <Tooltip>
            <TooltipTrigger className="mx-auto">
              <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-muted/70 hover:bg-muted cursor-pointer border shadow-sm transition-all">
                {admin?.avatar_path ? (
                  <img src={`/storage/${admin.avatar_path}`} alt="Avatar" className="h-full w-full rounded-xl object-cover" />
                ) : (
                  <User className="h-4 w-4 text-sky-600 " />
                )}
              </div>
            </TooltipTrigger>
            <TooltipContent side="right" className="flex flex-col gap-0.5 text-xs bg-zinc-900 text-white ">
              <span className="font-semibold">{admin?.name || admin?.username || 'Admin'}</span>
              <span className="text-[10px] text-zinc-400 ">{admin?.email || ''}</span>
            </TooltipContent>
          </Tooltip>
        ) : (
          <div className="rounded-xl bg-muted/50 border border-border/50 p-2.5">
            <div className="flex items-center gap-2.5">
              <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-sky-500/10 overflow-hidden">
                {admin?.avatar_path ? (
                  <img src={`/storage/${admin.avatar_path}`} alt="Avatar" className="h-full w-full object-cover" />
                ) : (
                  <User className="h-4 w-4 text-sky-600 " />
                )}
              </div>
              <div className="min-w-0">
                <p className="text-xs font-semibold text-foreground truncate">{admin?.name || admin?.username || 'Admin'}</p>
                <p className="text-[10px] text-muted-foreground truncate">{admin?.email || ''}</p>
              </div>
            </div>
          </div>
        )}
      </div>
    </div>
  );

  const bottomNavItems: BottomNavItem[] = [
    { label: 'Dasbor', icon: LayoutDashboard, route: '/admin/dashboard' },
    { label: 'Tiket', icon: Ticket, route: '/admin/tiket' },
    { label: 'Ajukan', icon: PlusCircle, route: '/admin/tiket/buat' },
    { label: 'Monitor', icon: Grid3X3, route: '/admin/monitor' },
    {
      label: 'Pesan',
      icon: MessageSquare,
      route: '/admin/chat',
      badge: unreadCount > 0 ? (
        <span className="px-1.5 py-0.5 text-[9px] font-bold bg-rose-500 text-white rounded-full leading-none shadow-xs">
          {unreadCount > 99 ? '99+' : unreadCount}
        </span>
      ) : undefined,
    },
    {
      label: 'Lainnya',
      icon: MoreHorizontal,
      onClick: () => setSidebarOpen(true),
      badgeLabel: workloadLabel,
      badge: workloadLabel ? <span aria-hidden="true" className="block h-2.5 w-2.5 rounded-full bg-rose-700" /> : undefined,
    },
  ];

 return (
 <div className={`grid h-screen w-full overflow-hidden bg-background transition-all duration-300 ease-in-out ${isCollapsed ? 'md:grid-cols-[72px_1fr]' : 'md:grid-cols-[250px_1fr]'
 }`}>
 <Toaster position="top-center" toastOptions={{ duration: 4000 }} />
 {title && <Head title={title} />}

 {/* Mobile Sheet Sidebar */}
 <Sheet open={sidebarOpen} onOpenChange={setSidebarOpen}>
 <SheetContent side="left" className="flex flex-col p-0 w-72">
 {renderSidebar(false)}
 </SheetContent>
 </Sheet>

 {/* Desktop Sidebar (Collapsible) */}
 <div className="relative hidden border-r bg-white md:flex flex-col h-full max-h-screen overflow-visible transition-all duration-300 ease-in-out">
 {renderSidebar(isCollapsed)}

 {/* Floating Collapse/Expand Toggle Button */}
 <Button
 variant="outline"
 size="icon"
 onClick={toggleCollapse}
 className="absolute -right-3.5 top-5 z-30 hidden md:flex h-7 w-7 rounded-full border bg-background shadow-md hover:bg-accent text-foreground transition-transform hover:scale-110"
 title={isCollapsed ? "Buka Sidebar" : "Tutup Sidebar"}
 >
 {isCollapsed ? (
 <ChevronRight className="h-3.5 w-3.5 text-sky-600 " />
 ) : (
 <ChevronLeft className="h-3.5 w-3.5 text-sky-600 " />
 )}
 </Button>
 </div>

 {/* Main Content Area */}
 <div className="flex flex-col min-w-0 overflow-hidden bg-zinc-50">
 <header className="relative z-50 flex h-14 shrink-0 items-center gap-3 border-b bg-white/80 backdrop-blur-md supports-[backdrop-filter]:bg-white/60 px-4 lg:h-[60px] lg:px-6">
  <div className="flex-1" />

  {/* HaloAPU AI Icon Button */}
  <TooltipProvider>
    <Tooltip>
      <TooltipTrigger asChild>
        <Link href="/admin/ai">
          <Button
            variant="ghost"
            size="icon"
            className={`rounded-full h-8 w-8 text-zinc-600 hover:text-sky-600 hover:bg-sky-50 transition-colors ${
              url.startsWith('/admin/ai') ? 'bg-sky-50 text-sky-600 ring-1 ring-sky-200' : ''
            }`}
            title="HaloAPU AI"
          >
            <Bot className="h-4 w-4" />
            <span className="sr-only">HaloAPU AI</span>
          </Button>
        </Link>
      </TooltipTrigger>
      <TooltipContent side="bottom">
        <p className="text-xs">HaloAPU AI</p>
      </TooltipContent>
    </Tooltip>
  </TooltipProvider>

  <WebUpdateButton portal="admin" />

  <NotificationBell />


 <DropdownMenu>
 <DropdownMenuTrigger asChild>
 <Button variant="ghost" size="icon" aria-label="Menu Pengguna Admin" className="rounded-full h-8 w-8 border overflow-hidden">
 {admin?.avatar_path ? (
 <img src={`/storage/${admin.avatar_path}`} alt="Avatar" width={32} height={32} loading="lazy" decoding="async" className="h-full w-full object-cover" />
 ) : (
 <User className="h-4 w-4" />
 )}
 </Button>
 </DropdownMenuTrigger>
 <DropdownMenuContent align="end" className="w-56">
 <DropdownMenuGroup>
 <DropdownMenuLabel>
 <div className="flex flex-col gap-0.5">
 <span className="text-sm font-medium">{admin?.name || admin?.username || 'Admin'}</span>
 <span className="text-xs font-normal text-muted-foreground">{admin?.email || ''}</span>
 </div>
 </DropdownMenuLabel>
 </DropdownMenuGroup>
 <div className="border-t my-1" />
 <DropdownMenuItem onClick={() => setProfileOpen(true)} className="cursor-pointer">
 <User className="h-4 w-4 mr-2" />
 Ubah Profil
 </DropdownMenuItem>
 <DropdownMenuItem className="p-0">
 <Link href="/admin/logout" method="post" as="button" className="flex w-full cursor-pointer items-center gap-2 px-2 py-1.5 text-sm text-red-600 transition-colors hover:bg-red-50 rounded-md">
 <LogOut className="h-4 w-4" />
 Keluar
 </Link>
 </DropdownMenuItem>
 </DropdownMenuContent>
 </DropdownMenu>

 {profileOpen && (
   <React.Suspense fallback={null}>
     <ProfileModal open={profileOpen} onOpenChange={setProfileOpen} user={admin} isAdmin={true} />
   </React.Suspense>
 )}
        </header>
        {auth.admin && (
          <ActiveAssignedTicket
            key={auth.admin.id}
            adminId={auth.admin.id}
            initialPayload={activeAssignedTicket ?? null}
          />
        )}
        <main className="flex-1 overflow-y-auto flex flex-col">
          <PageTransition className="mx-auto w-full max-w-7xl p-4 lg:p-6 xl:p-8 pb-[calc(64px+env(safe-area-inset-bottom,16px))] md:pb-0">
            {children}
          </PageTransition>
        </main>
      </div>
      {!hideBottomNav && <BottomNav items={bottomNavItems} />}
    </div>
  );
}
