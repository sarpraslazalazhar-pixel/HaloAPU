import React from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import QuranSurahView from '@/Components/Ibadah/QuranSurahView';

interface AdminIbadahQuranSurahPageProps {
  nomor: number;
}

export default function AdminIbadahQuranSurahPage({ nomor }: AdminIbadahQuranSurahPageProps) {
  return (
    <AdminLayout title="Baca Al-Qur'an">
      <QuranSurahView basePath="/admin/ibadah" nomor={nomor} />
    </AdminLayout>
  );
}
