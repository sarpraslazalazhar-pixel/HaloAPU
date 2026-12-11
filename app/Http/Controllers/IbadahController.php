<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class IbadahController extends Controller
{
    public function userShalat(): Response
    {
        return Inertia::render('User/Ibadah/Shalat');
    }

    public function userDzikir(): Response
    {
        return Inertia::render('User/Ibadah/Dzikir');
    }

    public function userQuran(): Response
    {
        return Inertia::render('User/Ibadah/Quran');
    }

    public function userQuranSurah(int $nomor): Response
    {
        if ($nomor < 1 || $nomor > 114) {
            abort(404);
        }

        return Inertia::render('User/Ibadah/QuranSurah', [
            'nomor' => $nomor,
        ]);
    }

    public function adminShalat(): Response
    {
        return Inertia::render('Admin/Ibadah/Shalat');
    }

    public function adminDzikir(): Response
    {
        return Inertia::render('Admin/Ibadah/Dzikir');
    }

    public function adminQuran(): Response
    {
        return Inertia::render('Admin/Ibadah/Quran');
    }

    public function adminQuranSurah(int $nomor): Response
    {
        if ($nomor < 1 || $nomor > 114) {
            abort(404);
        }

        return Inertia::render('Admin/Ibadah/QuranSurah', [
            'nomor' => $nomor,
        ]);
    }
}
