import React from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import DzikirView from '@/Components/Ibadah/DzikirView';

export default function AdminIbadahDzikirPage() {
  return (
    <AdminLayout title="Dzikir Pagi & Petang">
      <DzikirView basePath="/admin/ibadah" />
    </AdminLayout>
  );
}
