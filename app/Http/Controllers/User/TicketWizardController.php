<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\FormField;
use App\Models\RoomVehicleBooking;
use App\Models\SubUnit;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketLog;
use App\Models\Unit;
use App\Notifications\TicketCreatedAdminNotification;
use App\Notifications\TicketCreatedUserNotification;
use App\Services\BookingService;
use App\Services\FormFieldDateValidator;
use App\Services\SlaCalculator;
use App\Services\SparcIntegrationService;
use App\Services\TicketSlaSchedule;
use App\Support\UploadValidation;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class TicketWizardController extends Controller
{
    public function create()
    {
        return Inertia::render('User/Tiket/Wizard', [
            'unitList' => Unit::aktif()->orderBy('nama_unit')->get(),
        ]);
    }

    public function store(Request $request, SlaCalculator $slaCalculator)
    {
        // Decode form_data from JSON string (prevents FormData nesting loss with files)
        if (is_string($request->form_data)) {
            $request->merge([
                'form_data' => json_decode($request->form_data, true) ?? [],
            ]);
        }

        // Validasi dasar
        $request->validate([
            'unit_id' => 'required|exists:units,id',
            'sub_unit_id' => 'required|exists:sub_units,id',
            'form_data' => 'required|array',
            'attachments' => 'nullable|array',
            'attachments.*' => 'nullable|array|max:3',
            'attachments.*.*' => UploadValidation::attachmentRules(3072), // max 3MB per file
            'general_attachments' => 'nullable|array|max:3',
            'general_attachments.*' => UploadValidation::attachmentRules(3072),
        ], array_merge(
            ['form_data.required' => 'Isian formulir kosong. Muat ulang halaman lalu isi kembali formulir.'],
            UploadValidation::messages('attachments.*.*', 3, 3),
            UploadValidation::messages('general_attachments.*', 3, 3)
        ));

        // Validasi form_data berdasarkan form_fields yang wajib (hanya yg visible)
        $formData = (array) $request->form_data;
        $formFields = FormField::where('sub_unit_id', $request->sub_unit_id)->get();
        foreach ($formFields as $field) {
            if (! $field->wajib || $field->isUpload() || $field->tipe_field === 'info_peraturan') {
                continue;
            }
            // Skip hidden conditional fields
            if (! FormFieldDateValidator::isFieldVisible($field, $formData)) {
                continue;
            }
            $fieldKey = (string) $field->id;
            if ($this->isEmptyAnswer($formData[$fieldKey] ?? null)) {
                return back()->withErrors([
                    'form_data.'.$fieldKey => "Field \"{$field->label}\" wajib diisi.",
                ]);
            }
        }

        $formData = FormFieldDateValidator::validateAndNormalize($formFields, $formData);

        $subUnit = SubUnit::findOrFail($request->sub_unit_id);
        $window = TicketSlaSchedule::window(TicketSlaSchedule::inputs($subUnit, $formFields, $formData));
        $formDeadline = TicketSlaSchedule::extensionDeadline(TicketSlaSchedule::extensionInput($subUnit, $formFields, $formData));

        $ticket = DB::transaction(function () use ($request, $formData, $formFields, $slaCalculator, $subUnit, $window, $formDeadline) {
            $isWorkingHours = $slaCalculator->isWithinWorkingHours(now());
            $initialStatus = $isWorkingHours ? 'open' : 'pending';

            $user = auth()->user();

            // 1. Buat tiket
            $ticket = Ticket::create([
                'user_id' => $user->id,
                'divisi_id' => $user->divisi_id,
                'org_unit_id' => $user->org_unit_id,
                'jabatan_id' => $user->jabatan_id,
                'unit_id' => $request->unit_id,
                'sub_unit_id' => $request->sub_unit_id,
                'form_data' => $formData,
                'status' => $initialStatus,
                'assignment_resume_status' => $isWorkingHours ? null : 'open',
                'source' => 'web',
            ]);

            // 2. Simpan attachments
            $uploadedFiles = $request->file('attachments');
            if (! empty($uploadedFiles) && is_array($uploadedFiles)) {
                foreach ($uploadedFiles as $fieldId => $filesArray) {
                    if (! is_array($filesArray)) {
                        continue;
                    }
                    $field = $formFields->firstWhere('id', $fieldId);

                    foreach ($filesArray as $file) {
                        if (! $file || ! is_a($file, UploadedFile::class) || ! $file->isValid()) {
                            \Log::error("Invalid file upload for field $fieldId", [
                                'is_file' => $file ? is_a($file, UploadedFile::class) : false,
                                'valid' => $file ? $file->isValid() : false,
                            ]);

                            continue;
                        }

                        // Bypass getRealPath() bug in Windows by passing string path
                        $path = Storage::disk('attachments')->putFileAs(
                            "ticket-attachments/{$ticket->id}",
                            $file->getPathname(),
                            $file->hashName()
                        );

                        TicketAttachment::create([
                            'ticket_id' => $ticket->id,
                            'field_id' => $fieldId,
                            'file_path' => $path,
                            'original_name' => $file->getClientOriginalName(),
                            'mime_type' => $file->getMimeType(),
                            'file_size' => $file->getSize(),
                            'wajib' => $field ? $field->wajib : false,
                        ]);
                    }
                }
            }

            // Simpan general attachments
            $generalFiles = $request->file('general_attachments');
            if (! empty($generalFiles) && is_array($generalFiles)) {
                foreach ($generalFiles as $file) {
                    if (! $file || ! is_a($file, UploadedFile::class) || ! $file->isValid()) {
                        continue;
                    }

                    $path = Storage::disk('attachments')->putFileAs(
                        "ticket-attachments/{$ticket->id}",
                        $file->getPathname(),
                        $file->hashName()
                    );

                    TicketAttachment::create([
                        'ticket_id' => $ticket->id,
                        'field_id' => null,
                        'ticket_log_id' => null,
                        'file_path' => $path,
                        'original_name' => $file->getClientOriginalName(),
                        'mime_type' => $file->getMimeType(),
                        'file_size' => $file->getSize(),
                        'wajib' => false,
                    ]);
                }
            }

            $slaCalculator->createTracking($ticket, $window, $formDeadline);

            // 4. Log awal
            TicketLog::create([
                'ticket_id' => $ticket->id,
                'admin_id' => null,
                'aksi' => 'dibuat',
                'catatan' => 'Tiket dibuat oleh '.auth()->user()->username,
            ]);

            // 5. Integrasi Live Monitor (Booking Aset Generik)
            if ($subUnit->is_monitored) {
                $bookingPayload = BookingService::resolveBookingForCreation(
                    $subUnit,
                    $formData,
                    $formFields,
                    lockForUpdate: true,
                );

                RoomVehicleBooking::create([
                    'ticket_id' => $ticket->id,
                    'tipe' => $bookingPayload['tipe'],
                    'nama_aset' => $bookingPayload['asset_name'],
                    'tanggal_mulai' => $bookingPayload['start'],
                    'tanggal_selesai' => $bookingPayload['end'],
                    'status' => 'open',
                ]);
            }

            return $ticket;
        });

        // 6. Notifikasi WA & In-App (di luar transaksi agar tidak mengganggu DB)
        try {
            $ticket->load('user', 'subUnit');
            // Notifikasi ke User (database + WA jika punya no_wa)
            $ticket->user->notify(new TicketCreatedUserNotification($ticket));
            // Notifikasi ke Admin yang berlangganan Kanal Layanan (Unit) atau memiliki role superadmin
            $notifiedAdmins = Admin::where(function ($q) use ($ticket) {
                $q->whereHas('units', function ($query) use ($ticket) {
                    $query->where('units.id', $ticket->unit_id);
                })->orWhereHas('roles', function ($roleQuery) {
                    $roleQuery->whereIn('name', ['Super Admin', 'superadmin']);
                });
            })->whereDoesntHave('roles', function ($q) {
                $q->where('name', 'Operator');
            })->get();

            if ($notifiedAdmins->isNotEmpty()) {
                Notification::send($notifiedAdmins, new TicketCreatedAdminNotification($ticket));
            } else {
                // Fallback: kirim WA ke nomor_wa_utama via AnonymousNotifiable
                Notification::send(new AnonymousNotifiable, new TicketCreatedAdminNotification($ticket));
            }
        } catch (\Exception $e) {
            \Log::error("Gagal mengirim notifikasi untuk tiket #{$ticket->id}: ".$e->getMessage());
        }

        app(SparcIntegrationService::class)->notifyIfEligible($ticket, 'ticket.created');

        return redirect()->route('tiket.riwayat')->with('success', 'Tiket berhasil diajukan!');
    }

    /** Angka `0` adalah jawaban yang sah, jadi `empty()` tidak bisa dipakai di sini. */
    private function isEmptyAnswer(mixed $value): bool
    {
        return match (true) {
            is_string($value) => trim($value) === '',
            default => $value === null || $value === false || $value === [],
        };
    }
}
