import React from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import QuranListView from '@/Components/Ibadah/QuranListView';

export default function AdminIbadahQuranPage() {
  return (
    <AdminLayout title="Al-Qur'an">
      <QuranListView basePath="/admin/ibadah" />
    </AdminLayout>
  );
}
