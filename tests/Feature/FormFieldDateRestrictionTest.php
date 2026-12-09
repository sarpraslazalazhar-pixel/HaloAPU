<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\FormField;
use App\Models\RoomVehicleBooking;
use App\Models\SubUnit;
use App\Models\Ticket;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FormFieldDateRestrictionTest extends TestCase
{
    use RefreshDatabase;

    private Unit $unit;

    private SubUnit $subUnit;

    private User $user;

    private Admin $admin;

    private FormField $textField;

    private FormField $restrictedDateField;

    private FormField $freeDateField;

    private FormField $triggerParentField;

    private FormField $conditionalRestrictedDateField;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.timezone' => 'Asia/Jakarta']);
        Notification::fake();

        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00', 'Asia/Jakarta'));

        Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'admin']);
        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'admin']);
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'admin']);

        $this->unit = Unit::create(['nama_unit' => 'Unit Layanan', 'deskripsi' => 'Layanan', 'aktif' => true]);
        $this->subUnit = SubUnit::create([
            'unit_id' => $this->unit->id,
            'nama_layanan' => 'Permohonan Jadwal',
            'deskripsi' => 'Jadwal',
            'aktif' => true,
            'is_monitored' => false,
        ]);

        $this->user = User::factory()->create(['username' => 'user_date_test']);
        $this->admin = Admin::factory()->create(['username' => 'admin_date_test']);
        $this->admin->assignRole('superadmin');
        $this->admin->units()->attach($this->unit->id);

        $this->textField = FormField::create([
            'sub_unit_id' => $this->subUnit->id,
            'label' => 'Keperluan',
            'tipe_field' => 'teks_pendek',
            'wajib' => true,
            'urutan' => 1,
        ]);

        $this->restrictedDateField = FormField::create([
            'sub_unit_id' => $this->subUnit->id,
            'label' => 'Tanggal Pelaksanaan',
            'tipe_field' => 'tanggal',
            'wajib' => false,
            'restrict_to_submission_month' => true,
            'urutan' => 2,
        ]);

        $this->freeDateField = FormField::create([
            'sub_unit_id' => $this->subUnit->id,
            'label' => 'Tanggal Estimasi Bebas',
            'tipe_field' => 'tanggal',
            'wajib' => false,
            'restrict_to_submission_month' => false,
            'urutan' => 3,
        ]);

        $this->triggerParentField = FormField::create([
            'sub_unit_id' => $this->subUnit->id,
            'label' => 'Butuh Tanggal Khusus?',
            'tipe_field' => 'dropdown',
            'wajib' => false,
            'opsi' => ['Ya', 'Tidak'],
            'urutan' => 4,
        ]);

        $this->conditionalRestrictedDateField = FormField::create([
            'sub_unit_id' => $this->subUnit->id,
            'label' => 'Tanggal Khusus',
            'tipe_field' => 'tanggal',
            'wajib' => false,
            'restrict_to_submission_month' => true,
            'parent_field_id' => $this->triggerParentField->id,
            'trigger_value' => 'Ya',
            'urutan' => 5,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_form_field_crud_stores_and_resets_restrict_to_submission_month(): void
    {
        // Store date field omitting flags -> defaults to false (Mulai hari ini - bebas bulan)
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.peraturan-form.store', $this->subUnit->id), [
                'label' => 'Tanggal Default Bebas Bulan',
                'tipe_field' => 'tanggal',
                'wajib' => false,
            ])
            ->assertSessionHasNoErrors();

        $defaultFreeMonth = FormField::where('label', 'Tanggal Default Bebas Bulan')->firstOrFail();
        $this->assertFalse($defaultFreeMonth->restrict_to_submission_month);
        $this->assertFalse($defaultFreeMonth->allow_past_dates);
        $this->assertFalse($defaultFreeMonth->isRestrictedToSubmissionMonth());
        $this->assertFalse($defaultFreeMonth->allowsPastDates());

        // Store month-restricted date field (`true` = Maksimal akhir bulan pengajuan)
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.peraturan-form.store', $this->subUnit->id), [
                'label' => 'Tanggal Maks Bulan',
                'tipe_field' => 'tanggal',
                'wajib' => false,
                'restrict_to_submission_month' => true,
            ])
            ->assertSessionHasNoErrors();

        $restrictedMonth = FormField::where('label', 'Tanggal Maks Bulan')->firstOrFail();
        $this->assertTrue($restrictedMonth->restrict_to_submission_month);
        $this->assertTrue($restrictedMonth->isRestrictedToSubmissionMonth());

        // Verify `Maks. Bulan` rejects next month, while default (`Mulai hari ini - bebas bulan`) accepts next month and rejects yesterday
        $this->actingAs($this->user, 'web')
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->subUnit->id,
                'form_data' => [
                    (string) $this->textField->id => 'Uji Maks Bulan',
                    (string) $restrictedMonth->id => '2027-01-05',
                ],
            ])
            ->assertSessionHasErrors('form_data.'.$restrictedMonth->id);

        $this->actingAs($this->user, 'web')
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->subUnit->id,
                'form_data' => [
                    (string) $this->textField->id => 'Uji Default Bebas Bulan',
                    (string) $defaultFreeMonth->id => '2027-01-05',
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->user, 'web')
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->subUnit->id,
                'form_data' => [
                    (string) $this->textField->id => 'Uji Default Tolak Kemarin',
                    (string) $defaultFreeMonth->id => '2026-12-09',
                ],
            ])
            ->assertSessionHasErrors('form_data.'.$defaultFreeMonth->id);

        $this->app['auth']->forgetGuards();

        // Update restricted field to `teks_pendek` -> resets restrict_to_submission_month to false
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.peraturan-form.update', $restrictedMonth->id), [
                'label' => 'Tanggal Maks Bulan',
                'tipe_field' => 'teks_pendek',
                'wajib' => true,
                'restrict_to_submission_month' => true,
            ])
            ->assertSessionHasNoErrors();

        $this->assertFalse($restrictedMonth->fresh()->restrict_to_submission_month);

        // Update `teks_pendek` back to `tanggal` omitting flag -> defaults to false (Mulai hari ini - bebas bulan)
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.peraturan-form.update', $restrictedMonth->id), [
                'label' => 'Tanggal Maks Bulan',
                'tipe_field' => 'tanggal',
                'wajib' => true,
            ])
            ->assertSessionHasNoErrors();

        $this->assertFalse($restrictedMonth->fresh()->restrict_to_submission_month);
        $this->assertFalse($restrictedMonth->fresh()->allow_past_dates);
    }

    public function test_user_wizard_enforces_submission_month_limit_and_ignores_hidden_conditional_fields(): void
    {
        $baseFormData = [
            (string) $this->textField->id => 'Pengajuan Rapat',
            (string) $this->triggerParentField->id => 'Tidak',
        ];

        // Restricted: today (2026-12-10) passes
        $this->actingAs($this->user)
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->subUnit->id,
                'form_data' => $baseFormData + [
                    (string) $this->restrictedDateField->id => '2026-12-10',
                ],
            ])
            ->assertSessionHasNoErrors();

        // Restricted: end of submission month (2026-12-31) passes
        $this->actingAs($this->user)
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->subUnit->id,
                'form_data' => $baseFormData + [
                    (string) $this->restrictedDateField->id => '2026-12-31',
                ],
            ])
            ->assertSessionHasNoErrors();

        // Restricted: next month (2027-01-01) rejected
        $this->actingAs($this->user)
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->subUnit->id,
                'form_data' => $baseFormData + [
                    (string) $this->restrictedDateField->id => '2027-01-01',
                ],
            ])
            ->assertSessionHasErrors('form_data.'.$this->restrictedDateField->id);

        // Restricted: yesterday (2026-12-09) rejected
        $this->actingAs($this->user)
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->subUnit->id,
                'form_data' => $baseFormData + [
                    (string) $this->restrictedDateField->id => '2026-12-09',
                ],
            ])
            ->assertSessionHasErrors('form_data.'.$this->restrictedDateField->id);

        // Invalid calendar date (2026-02-30) rejected
        $this->actingAs($this->user)
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->subUnit->id,
                'form_data' => $baseFormData + [
                    (string) $this->restrictedDateField->id => '2026-02-30',
                ],
            ])
            ->assertSessionHasErrors('form_data.'.$this->restrictedDateField->id);

        // Unrestricted field: future month (2027-03-15) passes, yesterday (2026-12-09) rejected
        $this->actingAs($this->user)
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->subUnit->id,
                'form_data' => $baseFormData + [
                    (string) $this->freeDateField->id => '2027-03-15',
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->user)
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->subUnit->id,
                'form_data' => $baseFormData + [
                    (string) $this->freeDateField->id => '2026-12-09',
                ],
            ])
            ->assertSessionHasErrors('form_data.'.$this->freeDateField->id);

        // Hidden conditional child date with out-of-range value must NOT block submit
        $this->actingAs($this->user)
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->subUnit->id,
                'form_data' => $baseFormData + [
                    (string) $this->restrictedDateField->id => '2026-12-20',
                    (string) $this->conditionalRestrictedDateField->id => '2027-05-01',
                ],
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_admin_create_enforces_date_month_limit_and_allows_free_future_months(): void
    {
        // Restricted next month rejected
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->subUnit->id,
                'form_data' => [
                    (string) $this->textField->id => 'Admin Submit Restricted Fail',
                    (string) $this->restrictedDateField->id => '2027-01-05',
                ],
            ])
            ->assertSessionHasErrors('form_data.'.$this->restrictedDateField->id);

        // Restricted end of month + free future month pass
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->subUnit->id,
                'form_data' => [
                    (string) $this->textField->id => 'Admin Submit Valid',
                    (string) $this->restrictedDateField->id => '2026-12-31',
                    (string) $this->freeDateField->id => '2027-06-15',
                ],
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_bulk_create_routes_enforce_submission_month_limit(): void
    {
        // Admin bulk: next month rejected on tickets.0.form_data.{id}
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.tickets.bulk.store'), [
                'tickets' => [
                    [
                        'unit_id' => $this->unit->id,
                        'sub_unit_id' => $this->subUnit->id,
                        'priority' => 'Sedang',
                        'form_data' => json_encode([
                            (string) $this->textField->id => 'Bulk Admin Invalid',
                            (string) $this->restrictedDateField->id => '2027-01-02',
                        ]),
                    ],
                ],
            ])
            ->assertSessionHasErrors('tickets.0.form_data.'.$this->restrictedDateField->id);

        // Admin bulk: end of month passes
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.tickets.bulk.store'), [
                'tickets' => [
                    [
                        'unit_id' => $this->unit->id,
                        'sub_unit_id' => $this->subUnit->id,
                        'priority' => 'Sedang',
                        'form_data' => json_encode([
                            (string) $this->textField->id => 'Bulk Admin Valid',
                            (string) $this->restrictedDateField->id => '2026-12-31',
                        ]),
                    ],
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->app['auth']->forgetGuards();

        // User bulk: next month rejected on tickets.0.form_data.{id}, end of month passes
        $this->actingAs($this->user, 'web')
            ->post(route('tiket.bulk.store'), [
                'tickets' => [
                    [
                        'unit_id' => $this->unit->id,
                        'sub_unit_id' => $this->subUnit->id,
                        'form_data' => json_encode([
                            (string) $this->textField->id => 'Bulk User Invalid',
                            (string) $this->restrictedDateField->id => '2027-01-10',
                        ]),
                    ],
                ],
            ])
            ->assertSessionHasErrors('tickets.0.form_data.'.$this->restrictedDateField->id);

        $this->actingAs($this->user, 'web')
            ->post(route('tiket.bulk.store'), [
                'tickets' => [
                    [
                        'unit_id' => $this->unit->id,
                        'sub_unit_id' => $this->subUnit->id,
                        'form_data' => json_encode([
                            (string) $this->textField->id => 'Bulk User Valid',
                            (string) $this->restrictedDateField->id => '2026-12-31',
                        ]),
                    ],
                ],
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_api_ticket_store_returns_422_on_restricted_month_overflow_and_accepts_valid_dates(): void
    {
        Sanctum::actingAs($this->user);

        // Next month on restricted field -> 422 JSON
        $this->postJson('/api/tickets', [
            'sub_unit_id' => $this->subUnit->id,
            'form_data' => [
                (string) $this->textField->id => 'API Date Reject',
                (string) $this->restrictedDateField->id => '2027-01-01',
            ],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['form_data.'.$this->restrictedDateField->id]);

        // End of month on restricted + future month on free field -> 201/200
        $this->postJson('/api/tickets', [
            'sub_unit_id' => $this->subUnit->id,
            'form_data' => [
                (string) $this->textField->id => 'API Date Valid',
                (string) $this->restrictedDateField->id => '2026-12-31',
                (string) $this->freeDateField->id => '2027-04-20',
            ],
        ])
            ->assertSuccessful();
    }

    public function test_admin_edit_form_uses_ticket_submission_month_and_allows_untouched_legacy_dates(): void
    {
        // Ticket created in November (`2026-11-15`), edited in December (`2026-12-10`)
        Carbon::setTestNow(Carbon::parse('2026-11-15 09:00:00', 'Asia/Jakarta'));

        $ticket = Ticket::create([
            'user_id' => $this->user->id,
            'unit_id' => $this->unit->id,
            'sub_unit_id' => $this->subUnit->id,
            'status' => 'open',
            'priority' => 'Sedang',
            'form_data' => [
                (string) $this->textField->id => 'Permohonan Awal',
                (string) $this->restrictedDateField->id => '2026-11-20',
            ],
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00', 'Asia/Jakarta'));

        // 1. Edit only text field without changing untouched Nov date -> passes
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.form', $ticket), [
                'form_data' => [
                    (string) $this->textField->id => 'Permohonan Diperbarui',
                    (string) $this->restrictedDateField->id => '2026-11-20',
                ],
                'priority' => 'Sedang',
                'edit_reason' => 'Memperjelas keperluan saja',
            ])
            ->assertSessionHasNoErrors();

        // 2. Edit restricted date to end of submission month (2026-11-30) -> passes
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.form', $ticket), [
                'form_data' => [
                    (string) $this->textField->id => 'Permohonan Diperbarui',
                    (string) $this->restrictedDateField->id => '2026-11-30',
                ],
                'priority' => 'Sedang',
                'edit_reason' => 'Geser ke akhir bulan November',
            ])
            ->assertSessionHasNoErrors();

        // 3. Edit restricted date past November (`2026-12-01`) -> rejected
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.form', $ticket), [
                'form_data' => [
                    (string) $this->textField->id => 'Permohonan Diperbarui',
                    (string) $this->restrictedDateField->id => '2026-12-01',
                ],
                'priority' => 'Sedang',
                'edit_reason' => 'Mencoba melewati bulan November',
            ])
            ->assertSessionHasErrors('form_data.'.$this->restrictedDateField->id);

        // 4. Edit date before ticket created_at (`2026-11-10` < `2026-11-15`) -> rejected
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.form', $ticket), [
                'form_data' => [
                    (string) $this->textField->id => 'Permohonan Diperbarui',
                    (string) $this->restrictedDateField->id => '2026-11-10',
                ],
                'priority' => 'Sedang',
                'edit_reason' => 'Mencoba mundur sebelum tanggal pengajuan',
            ])
            ->assertSessionHasErrors('form_data.'.$this->restrictedDateField->id);
    }

    public function test_dmy_slash_dates_are_canonically_normalized_to_ymd_and_monitored_bookings_stay_in_submission_month(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-10 09:00:00', 'Asia/Jakarta'));

        $vehicleSubUnit = SubUnit::create([
            'unit_id' => $this->unit->id,
            'nama_layanan' => 'Peminjaman Ruang Rapat',
            'deskripsi' => 'Monitored Booking',
            'aktif' => true,
            'is_monitored' => true,
            'monitor_kategori' => 'Ruangan',
        ]);

        $assetField = FormField::create([
            'sub_unit_id' => $vehicleSubUnit->id,
            'label' => 'Ruangan',
            'tipe_field' => 'dropdown',
            'opsi' => ['Aula Utama'],
            'wajib' => true,
            'urutan' => 1,
        ]);

        $dateField = FormField::create([
            'sub_unit_id' => $vehicleSubUnit->id,
            'label' => 'Tanggal Pinjam',
            'tipe_field' => 'tanggal',
            'wajib' => true,
            'restrict_to_submission_month' => true,
            'urutan' => 2,
        ]);

        $startField = FormField::create([
            'sub_unit_id' => $vehicleSubUnit->id,
            'label' => 'Jam Mulai',
            'tipe_field' => 'waktu',
            'wajib' => true,
            'urutan' => 3,
        ]);

        $endField = FormField::create([
            'sub_unit_id' => $vehicleSubUnit->id,
            'label' => 'Jam Selesai',
            'tipe_field' => 'waktu',
            'wajib' => true,
            'urutan' => 4,
        ]);

        $vehicleSubUnit->update([
            'monitor_asset_field_id' => $assetField->id,
            'monitor_date_field_id' => $dateField->id,
            'monitor_start_field_id' => $startField->id,
            'monitor_end_field_id' => $endField->id,
        ]);

        // `01/02/2026` is Feb 1 (d/m/Y), must be rejected in Jan even though m/d/Y would parse as Jan 2
        $this->actingAs($this->user, 'web')
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $vehicleSubUnit->id,
                'form_data' => [
                    (string) $assetField->id => 'Aula Utama',
                    (string) $dateField->id => '01/02/2026',
                    (string) $startField->id => '09:00',
                    (string) $endField->id => '11:00',
                ],
            ])
            ->assertSessionHasErrors('form_data.'.$dateField->id);

        // `12/01/2026` (12 Jan 2026) via User Wizard -> saved canonically as `2026-01-12` and booked in January
        $this->actingAs($this->user, 'web')
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $vehicleSubUnit->id,
                'form_data' => [
                    (string) $assetField->id => 'Aula Utama',
                    (string) $dateField->id => '12/01/2026',
                    (string) $startField->id => '09:00',
                    (string) $endField->id => '11:00',
                ],
            ])
            ->assertRedirect(route('tiket.riwayat'))
            ->assertSessionHasNoErrors();

        $wizardTicket = Ticket::where('user_id', $this->user->id)
            ->whereNull('created_by_admin_id')
            ->firstOrFail();
        $this->assertSame('2026-01-12', $wizardTicket->form_data[(string) $dateField->id]);
        $booking = RoomVehicleBooking::where('ticket_id', $wizardTicket->id)->firstOrFail();
        $this->assertSame('2026-01-12', Carbon::parse($booking->tanggal_mulai)->format('Y-m-d'));

        $this->app['auth']->forgetGuards();

        // `25/01/2026` (>12 day) via Admin Create & API -> normalized to `2026-01-25` without Carbon m/d/Y crash
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $vehicleSubUnit->id,
                'form_data' => [
                    (string) $assetField->id => 'Aula Utama',
                    (string) $dateField->id => '25/01/2026',
                    (string) $startField->id => '13:00',
                    (string) $endField->id => '15:00',
                ],
            ])
            ->assertRedirect(route('admin.tiket.index'))
            ->assertSessionHasNoErrors();

        $adminTicket = Ticket::where('created_by_admin_id', $this->admin->id)->firstOrFail();
        $this->assertSame('2026-01-25', $adminTicket->form_data[(string) $dateField->id]);

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->user);
        $apiResponse = $this->postJson('/api/tickets', [
            'sub_unit_id' => $vehicleSubUnit->id,
            'form_data' => [
                (string) $assetField->id => 'Aula Utama',
                (string) $dateField->id => '26-01-2026',
                (string) $startField->id => '09:00',
                (string) $endField->id => '11:00',
            ],
        ]);
        $apiResponse->assertSuccessful();

        $apiTicketId = $apiResponse->json('data.id');
        $this->assertNotNull($apiTicketId, 'API response missing data.id: '.$apiResponse->getContent());
        $apiTicket = Ticket::findOrFail((int) str_replace('-', '', (string) $apiTicketId));
        $this->assertSame('2026-01-26', $apiTicket->form_data[(string) $dateField->id]);

        // Verify `restrict_to_submission_month` metadata parity on API show endpoint
        $this->getJson('/api/tickets/'.$apiTicket->id)
            ->assertOk()
            ->assertJsonFragment([
                'id' => $dateField->id,
                'restrict_to_submission_month' => true,
            ]);

        $this->app['auth']->forgetGuards();

        // Admin Edit Form normalizes `d/m/Y` change to canonical `Y-m-d`
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.form', $wizardTicket), [
                'form_data' => [
                    (string) $assetField->id => 'Aula Utama',
                    (string) $dateField->id => '18/01/2026',
                    (string) $startField->id => '09:00',
                    (string) $endField->id => '11:00',
                ],
                'priority' => 'Sedang',
                'edit_reason' => 'Normalisasi tanggal d/m/Y',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('2026-01-18', $wizardTicket->fresh()->form_data[(string) $dateField->id]);
        $this->assertSame('2026-01-18', Carbon::parse($booking->fresh()->tanggal_mulai)->format('Y-m-d'));
        $this->assertSame('2026-01-18', Carbon::parse($booking->fresh()->tanggal_selesai)->format('Y-m-d'));
    }

    public function test_nested_array_parent_payload_and_array_date_payload_do_not_crash_or_persist(): void
    {
        // Conditional required child must safely skip nested array parent `[['x']]` without 500
        $requiredChild = FormField::create([
            'sub_unit_id' => $this->subUnit->id,
            'label' => 'Alasan Wajib Bersyarat',
            'tipe_field' => 'teks_pendek',
            'wajib' => true,
            'parent_field_id' => $this->triggerParentField->id,
            'trigger_value' => 'Ya',
            'urutan' => 6,
        ]);

        // Wizard & Admin Create: nested array parent does not crash (500)
        $this->actingAs($this->user, 'web')
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->subUnit->id,
                'form_data' => [
                    (string) $this->textField->id => 'Nested Parent Wizard',
                    (string) $this->triggerParentField->id => [['x']],
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->subUnit->id,
                'form_data' => [
                    (string) $this->textField->id => 'Nested Parent Admin',
                    (string) $this->triggerParentField->id => [['x']],
                ],
            ])
            ->assertSessionHasNoErrors();

        $ticket = Ticket::where('created_by_admin_id', $this->admin->id)->firstOrFail();

        // Admin Edit: nested array parent safely skips child required check, and `[]` on optional date is rejected cleanly
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.form', $ticket), [
                'form_data' => [
                    (string) $this->textField->id => 'Nested Parent Admin Edit',
                    (string) $this->triggerParentField->id => [['x']],
                ],
                'priority' => 'Sedang',
                'edit_reason' => 'Uji nested array parent',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.form', $ticket), [
                'form_data' => [
                    (string) $this->textField->id => 'Array On Date Field',
                    (string) $this->restrictedDateField->id => [],
                ],
                'priority' => 'Sedang',
                'edit_reason' => 'Uji payload array pada field tanggal',
            ])
            ->assertSessionHasErrors('form_data.'.$this->restrictedDateField->id);

        $this->assertNotNull($requiredChild->id);
    }

    public function test_unrestricted_past_date_mode_allows_past_and_future_dates_while_future_only_keeps_today_lock(): void
    {
        // Create unrestricted date field (`allow_past_dates = true` should normalize `restrict_to_submission_month = false`)
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.peraturan-form.store', $this->subUnit->id), [
                'label' => 'Tanggal Lampau Bebas',
                'tipe_field' => 'tanggal',
                'wajib' => false,
                'restrict_to_submission_month' => true,
                'allow_past_dates' => true,
            ])
            ->assertSessionHasNoErrors();

        $pastAllowedField = FormField::where('label', 'Tanggal Lampau Bebas')->firstOrFail();
        $this->assertTrue($pastAllowedField->allow_past_dates);
        $this->assertFalse($pastAllowedField->restrict_to_submission_month);
        $this->assertTrue($pastAllowedField->allowsPastDates());
        $this->assertFalse($pastAllowedField->isRestrictedToSubmissionMonth());

        $this->app['auth']->forgetGuards();

        // User Wizard: accepts past date (`15/11/2026` -> normalized `2026-11-15`), rejects invalid calendar date
        $this->actingAs($this->user, 'web')
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->subUnit->id,
                'form_data' => [
                    (string) $this->textField->id => 'Rekaman CCTV Lampau',
                    (string) $pastAllowedField->id => '15/11/2026',
                ],
            ])
            ->assertRedirect(route('tiket.riwayat'))
            ->assertSessionHasNoErrors();

        $wizardTicket = Ticket::where('user_id', $this->user->id)
            ->whereNull('created_by_admin_id')
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('2026-11-15', $wizardTicket->form_data[(string) $pastAllowedField->id]);

        $this->actingAs($this->user, 'web')
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->subUnit->id,
                'form_data' => [
                    (string) $this->textField->id => 'Tanggal Mustahil',
                    (string) $pastAllowedField->id => '2026-02-30',
                ],
            ])
            ->assertSessionHasErrors('form_data.'.$pastAllowedField->id);

        $this->app['auth']->forgetGuards();

        // Admin Create: accepts past date on unrestricted field, rejects past date on future_only field
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->subUnit->id,
                'form_data' => [
                    (string) $this->textField->id => 'Admin Past Date Valid',
                    (string) $pastAllowedField->id => '2025-08-17',
                    (string) $this->freeDateField->id => '2027-02-10',
                ],
            ])
            ->assertSessionHasNoErrors();

        // Bulk Create (Admin & User): accepts past date on `allow_past_dates = true`, rejects past on `future_only`
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.tickets.bulk.store'), [
                'tickets' => [
                    [
                        'unit_id' => $this->unit->id,
                        'sub_unit_id' => $this->subUnit->id,
                        'priority' => 'Sedang',
                        'form_data' => json_encode([
                            (string) $this->textField->id => 'Bulk Past Valid',
                            (string) $pastAllowedField->id => '2026-01-05',
                        ]),
                    ],
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.tickets.bulk.store'), [
                'tickets' => [
                    [
                        'unit_id' => $this->unit->id,
                        'sub_unit_id' => $this->subUnit->id,
                        'priority' => 'Sedang',
                        'form_data' => json_encode([
                            (string) $this->textField->id => 'Bulk FutureOnly Rejects Past',
                            (string) $this->freeDateField->id => '2026-12-09',
                        ]),
                    ],
                ],
            ])
            ->assertSessionHasErrors('tickets.0.form_data.'.$this->freeDateField->id);

        $this->app['auth']->forgetGuards();

        // API store + show metadata parity for `allow_past_dates`
        Sanctum::actingAs($this->user);
        $apiResponse = $this->postJson('/api/tickets', [
            'sub_unit_id' => $this->subUnit->id,
            'form_data' => [
                (string) $this->textField->id => 'API Past Date Valid',
                (string) $pastAllowedField->id => '2026-10-01',
            ],
        ]);
        $apiResponse->assertSuccessful();

        $apiTicketId = (int) str_replace('-', '', (string) $apiResponse->json('data.id'));
        $this->getJson('/api/tickets/'.$apiTicketId)
            ->assertOk()
            ->assertJsonFragment([
                'id' => $pastAllowedField->id,
                'restrict_to_submission_month' => false,
                'allow_past_dates' => true,
            ]);

        $this->app['auth']->forgetGuards();

        // Admin Edit: unrestricted allows changing to earlier date (< ticket.created_at), while future_only rejects it
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.form', $wizardTicket), [
                'form_data' => [
                    (string) $this->textField->id => 'Edit Tanggal Lampau',
                    (string) $pastAllowedField->id => '01/10/2026',
                ],
                'priority' => 'Sedang',
                'edit_reason' => 'Koreksi tanggal kejadian lampau',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('2026-10-01', $wizardTicket->fresh()->form_data[(string) $pastAllowedField->id]);

        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.form', $wizardTicket), [
                'form_data' => [
                    (string) $this->textField->id => 'Edit FutureOnly Lampau Ditolak',
                    (string) $this->freeDateField->id => '2026-12-09',
                ],
                'priority' => 'Sedang',
                'edit_reason' => 'Uji tolak tanggal sebelum pengajuan pada mode mulai hari ini',
            ])
            ->assertSessionHasErrors('form_data.'.$this->freeDateField->id);

        // Switching field back to submission_month (omitting allow_past_dates) clears allow_past_dates; switching type clears both
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.peraturan-form.update', $pastAllowedField->id), [
                'label' => 'Tanggal Lampau Bebas',
                'tipe_field' => 'tanggal',
                'wajib' => false,
                'restrict_to_submission_month' => true,
            ])
            ->assertSessionHasNoErrors();

        $this->assertFalse($pastAllowedField->fresh()->allow_past_dates);
        $this->assertTrue($pastAllowedField->fresh()->restrict_to_submission_month);

        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.peraturan-form.update', $pastAllowedField->id), [
                'label' => 'Tanggal Lampau Bebas',
                'tipe_field' => 'tanggal',
                'wajib' => false,
                'allow_past_dates' => true,
            ])
            ->assertSessionHasNoErrors();
        $this->assertTrue($pastAllowedField->fresh()->allow_past_dates);

        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.peraturan-form.update', $pastAllowedField->id), [
                'label' => 'Tanggal Lampau Bebas',
                'tipe_field' => 'teks_pendek',
                'wajib' => false,
            ])
            ->assertSessionHasNoErrors();

        $this->assertFalse($pastAllowedField->fresh()->allow_past_dates);
        $this->assertFalse($pastAllowedField->fresh()->restrict_to_submission_month);
    }
}
