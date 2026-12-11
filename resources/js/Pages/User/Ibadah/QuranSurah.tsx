import React from 'react';
import UserLayout from '@/Layouts/UserLayout';
import QuranSurahView from '@/Components/Ibadah/QuranSurahView';

interface UserIbadahQuranSurahPageProps {
  nomor: number;
}

export default function UserIbadahQuranSurahPage({ nomor }: UserIbadahQuranSurahPageProps) {
  return (
    <UserLayout title="Baca Al-Qur'an">
      <QuranSurahView basePath="/ibadah" nomor={nomor} />
    </UserLayout>
  );
}
