<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Models\SubUnit;
use Illuminate\Http\Request;

class ServiceController extends Controller
{
    /**
     * Get all active Units along with their active SubUnits and ordered FormFields
     * so mobile clients can cache full ticket forms in one request for offline mode.
     */
    public function index()
    {
        $units = Unit::aktif()
            ->with([
                'subUnits' => fn ($q) => $q->aktif()->with([
                    'formFields' => fn ($fq) => $fq->orderBy('urutan'),
                ]),
            ])
            ->get();

        return response()->json([
            'data' => $units,
        ]);
    }

    /**
     * Get form fields for a specific SubUnit.
     */
    public function fields($subUnitId)
    {
        $subUnit = SubUnit::with(['formFields' => function ($query) {
            $query->orderBy('urutan');
        }])->findOrFail($subUnitId);

        return response()->json([
            'data' => $subUnit->formFields
        ]);
    }
}
