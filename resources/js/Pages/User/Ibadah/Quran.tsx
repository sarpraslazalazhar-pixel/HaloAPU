import React from 'react';
import UserLayout from '@/Layouts/UserLayout';
import QuranListView from '@/Components/Ibadah/QuranListView';

export default function UserIbadahQuranPage() {
  return (
    <UserLayout title="Al-Qur'an">
      <QuranListView basePath="/ibadah" />
    </UserLayout>
  );
}
