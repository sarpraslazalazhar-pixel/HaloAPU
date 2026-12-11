import React from 'react';
import UserLayout from '@/Layouts/UserLayout';
import DzikirView from '@/Components/Ibadah/DzikirView';

export default function UserIbadahDzikirPage() {
  return (
    <UserLayout title="Dzikir Pagi & Petang">
      <DzikirView basePath="/ibadah" />
    </UserLayout>
  );
}
