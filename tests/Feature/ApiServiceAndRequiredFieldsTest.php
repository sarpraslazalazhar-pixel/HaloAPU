<?php

namespace Tests\Feature;

use App\Models\FormField;
use App\Models\SubUnit;
use App\Models\Ticket;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiServiceAndRequiredFieldsTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_services_bundles_ordered_form_fields_per_sub_unit(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        $unit = Unit::create([
            'nama_unit' => 'IT Support',
            'deskripsi' => 'Unit IT',
            'aktif' => true,
        ]);

        $subUnit = SubUnit::create([
            'unit_id' => $unit->id,
            'nama_layanan' => 'Perbaikan Laptop',
            'deskripsi' => 'Perbaikan',
            'aktif' => true,
        ]);

        $second = FormField::create([
            'sub_unit_id' => $subUnit->id,
            'label' => 'Detail Tambahan',
            'tipe_field' => 'teks_panjang',
            'wajib' => false,
            'urutan' => 2,
        ]);
        $first = FormField::create([
            'sub_unit_id' => $subUnit->id,
            'label' => 'Keluhan Utama',
            'tipe_field' => 'teks_pendek',
            'wajib' => true,
            'urutan' => 1,
        ]);

        $response = $this->getJson('/api/services')->assertOk();
        $fields = $response->json('data.0.sub_units.0.form_fields');

        $this->assertIsArray($fields);
        $this->assertCount(2, $fields);
        $this->assertSame($first->id, $fields[0]['id']);
        $this->assertSame($second->id, $fields[1]['id']);
    }

    public function test_api_ticket_store_rejects_empty_required_fields_and_uploads_while_respecting_branches(): void
    {
        Storage::fake('attachments');
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        $unit = Unit::create([
            'nama_unit' => 'Umum',
            'deskripsi' => 'Unit Umum',
            'aktif' => true,
        ]);

        $subUnit = SubUnit::create([
            'unit_id' => $unit->id,
            'nama_layanan' => 'Permintaan Khusus',
            'deskripsi' => 'Layanan',
            'aktif' => true,
        ]);

        $infoField = FormField::create([
            'sub_unit_id' => $subUnit->id,
            'label' => 'Harap isi dengan benar',
            'tipe_field' => 'info_peraturan',
            'wajib' => true,
            'urutan' => 1,
        ]);
        $mainField = FormField::create([
            'sub_unit_id' => $subUnit->id,
            'label' => 'Judul Permintaan',
            'tipe_field' => 'teks_pendek',
            'wajib' => true,
            'urutan' => 2,
        ]);
        $checkField = FormField::create([
            'sub_unit_id' => $subUnit->id,
            'label' => 'Setuju Syarat',
            'tipe_field' => 'checkbox',
            'wajib' => true,
            'urutan' => 3,
        ]);
        $branchTrigger = FormField::create([
            'sub_unit_id' => $subUnit->id,
            'label' => 'Kategori',
            'tipe_field' => 'dropdown',
            'opsi' => ['Standar', 'Darurat'],
            'wajib' => true,
            'urutan' => 4,
        ]);
        $branchChild = FormField::create([
            'sub_unit_id' => $subUnit->id,
            'label' => 'Alasan Darurat',
            'tipe_field' => 'teks_pendek',
            'wajib' => true,
            'parent_field_id' => $branchTrigger->id,
            'trigger_value' => 'Darurat',
            'urutan' => 5,
        ]);
        $requiredUpload = FormField::create([
            'sub_unit_id' => $subUnit->id,
            'label' => 'Surat Tugas',
            'tipe_field' => 'upload_file',
            'wajib' => true,
            'urutan' => 6,
        ]);

        // 1. Payload kosong sama sekali -> 422 pada mainField
        $this->postJson('/api/tickets', [
            'sub_unit_id' => $subUnit->id,
            'form_data' => [],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['form_data.'.$mainField->id]);
        $this->assertSame(0, Ticket::count());

        // 2. Main terisi spasi saja atau checkbox false -> 422
        $this->postJson('/api/tickets', [
            'sub_unit_id' => $subUnit->id,
            'form_data' => [
                (string) $mainField->id => '   ',
                (string) $checkField->id => true,
                (string) $branchTrigger->id => 'Standar',
            ],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['form_data.'.$mainField->id]);

        $this->postJson('/api/tickets', [
            'sub_unit_id' => $subUnit->id,
            'form_data' => [
                (string) $mainField->id => '0',
                (string) $checkField->id => false,
                (string) $branchTrigger->id => 'Standar',
            ],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['form_data.'.$checkField->id]);

        // 3. Cabang Darurat dipilih tanpa Alasan Darurat -> 422
        $this->postJson('/api/tickets', [
            'sub_unit_id' => $subUnit->id,
            'form_data' => [
                (string) $mainField->id => '0',
                (string) $checkField->id => true,
                (string) $branchTrigger->id => 'Darurat',
            ],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['form_data.'.$branchChild->id]);

        // 4. Wajib upload kosong -> 422
        $this->postJson('/api/tickets', [
            'sub_unit_id' => $subUnit->id,
            'form_data' => [
                (string) $mainField->id => '0',
                (string) $checkField->id => true,
                (string) $branchTrigger->id => 'Standar',
            ],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['attachments.'.$requiredUpload->id]);
        $this->assertSame(0, Ticket::count());

        // 5. Semua field wajib terlihat + lampiran wajib terisi -> 201 sukses (meski info_peraturan & branchChild kosong)
        $pdf = UploadedFile::fake()->create('surat.pdf', 120, 'application/pdf');
        $this->post('/api/tickets', [
            'sub_unit_id' => $subUnit->id,
            'form_data' => json_encode([
                (string) $mainField->id => '0',
                (string) $checkField->id => true,
                (string) $branchTrigger->id => 'Standar',
            ]),
            'attachments' => [
                $requiredUpload->id => [$pdf],
            ],
        ])->assertCreated();

        $this->assertSame(1, Ticket::count());
        $this->assertArrayNotHasKey((string) $infoField->id, Ticket::firstOrFail()->form_data);
    }
}
