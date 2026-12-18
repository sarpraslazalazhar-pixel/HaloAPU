export type WebUpdateAudience = 'all' | 'admins' | 'users';

export type WebUpdateFeatureCategory = 'new' | 'improved' | 'fixed';

export interface WebUpdateFeatureItem {
  category: WebUpdateFeatureCategory;
  title: string;
  description: string;
}

export interface WebUpdateEntry {
  id: number;
  version: string | null;
  title: string;
  summary: string | null;
  features: WebUpdateFeatureItem[];
  image_url: string | null;
  target_audience: WebUpdateAudience;
  show_popup: boolean;
  published_at: string | null;
  is_read?: boolean;
}

export interface AdminWebUpdateEntry extends WebUpdateEntry {
  is_published: boolean;
  admin_reads_count: number;
  user_reads_count: number;
  created_by_name?: string | null;
  created_at?: string | null;
}

export interface WebUpdateSummary {
  total_count: number;
  unread_count: number;
  popup_update: WebUpdateEntry | null;
}

export const AUDIENCE_META: Record<
  WebUpdateAudience,
  { label: string; shortLabel: string; description: string; badgeClass: string }
> = {
  all: {
    label: 'Keduanya (Admin & User)',
    shortLabel: 'Admin & User',
    description: 'Muncul di portal Admin/Operator dan portal Pengaju (User).',
    badgeClass: 'border-sky-200 bg-sky-50 text-sky-800',
  },
  admins: {
    label: 'Admin / Operator Saja',
    shortLabel: 'Khusus Admin',
    description: 'Hanya muncul bagi Admin, Koordinator, Operator, dan Super Admin.',
    badgeClass: 'border-indigo-200 bg-indigo-50 text-indigo-800',
  },
  users: {
    label: 'Pengaju (User) Saja',
    shortLabel: 'Khusus User',
    description: 'Hanya muncul bagi pengguna pengaju layanan di portal User.',
    badgeClass: 'border-teal-200 bg-teal-50 text-teal-800',
  },
};

export const FEATURE_CATEGORY_META: Record<
  WebUpdateFeatureCategory,
  { label: string; badgeClass: string; dotClass: string }
> = {
  new: {
    label: 'Fitur Baru',
    badgeClass: 'border-emerald-200 bg-emerald-50 text-emerald-800',
    dotClass: 'bg-emerald-500',
  },
  improved: {
    label: 'Peningkatan',
    badgeClass: 'border-sky-200 bg-sky-50 text-sky-800',
    dotClass: 'bg-sky-500',
  },
  fixed: {
    label: 'Perbaikan',
    badgeClass: 'border-amber-200 bg-amber-50 text-amber-800',
    dotClass: 'bg-amber-500',
  },
};

export const WEB_UPDATE_AUDIENCES: readonly WebUpdateAudience[] = [
  'all',
  'admins',
  'users',
];
