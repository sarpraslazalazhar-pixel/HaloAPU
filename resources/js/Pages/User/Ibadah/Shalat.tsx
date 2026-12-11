import React from 'react';
import UserLayout from '@/Layouts/UserLayout';
import PrayerScheduleView from '@/Components/Ibadah/PrayerScheduleView';

export default function UserIbadahShalatPage() {
  return (
    <UserLayout title="Jadwal Shalat">
      <PrayerScheduleView basePath="/ibadah" />
    </UserLayout>
  );
}
