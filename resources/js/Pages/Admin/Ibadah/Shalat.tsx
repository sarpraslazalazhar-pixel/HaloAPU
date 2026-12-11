import React from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import PrayerScheduleView from '@/Components/Ibadah/PrayerScheduleView';

export default function AdminIbadahShalatPage() {
  return (
    <AdminLayout title="Jadwal Shalat">
      <PrayerScheduleView basePath="/admin/ibadah" />
    </AdminLayout>
  );
}
