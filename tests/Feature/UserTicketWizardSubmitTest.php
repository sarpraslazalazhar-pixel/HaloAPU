<?php

namespace Tests\Feature;

use App\Models\FormField;
use App\Models\SubUnit;
use App\Models\Ticket;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserTicketWizardSubmitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    #[DataProvider('zeroAnswers')]
    public function test_zero_is_accepted_as_a_required_answer(string $type, string|int $value): void
    {
        $field = $this->requiredField($type);

        $this->submit($field, [$field->id => $value])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('tiket.riwayat'));

        $this->assertEquals($value, Ticket::sole()->form_data[$field->id]);
    }

    public static function zeroAnswers(): array
    {
        return [
            'angka' => ['angka', '0'],
            'angka integer' => ['angka', 0],
            'nominal' => ['nominal_rp', '0'],
        ];
    }

    #[DataProvider('emptyAnswers')]
    public function test_empty_required_answer_is_still_rejected(string $type, mixed $value): void
    {
        $field = $this->requiredField($type);

        $this->submit($field, [$field->id => $value])
            ->assertSessionHasErrors("form_data.{$field->id}");

        $this->assertSame(0, Ticket::count());
    }

    public static function emptyAnswers(): array
    {
        return [
            'string kosong' => ['teks_pendek', ''],
            'hanya spasi' => ['teks_pendek', '   '],
            'null' => ['angka', null],
            'checkbox tidak dicentang' => ['checkbox', false],
            'multi pilih kosong' => ['multi_pilih', []],
        ];
    }

    public function test_blank_form_returns_an_indonesian_message(): void
    {
        $this->submit($this->requiredField('teks_pendek'), [])
            ->assertSessionHasErrors([
                'form_data' => 'Isian formulir kosong. Muat ulang halaman lalu isi kembali formulir.',
            ]);
    }

    private function requiredField(string $type): FormField
    {
        $unit = Unit::create(['nama_unit' => 'Umum']);
        $subUnit = SubUnit::create(['unit_id' => $unit->id, 'nama_layanan' => 'Layanan Uji']);

        return FormField::create([
            'sub_unit_id' => $subUnit->id,
            'label' => 'Isian Uji',
            'tipe_field' => $type,
            'wajib' => true,
            'urutan' => 1,
        ]);
    }

    private function submit(FormField $field, array $formData): TestResponse
    {
        return $this->actingAs(User::factory()->create())
            ->from(route('tiket.create'))
            ->post(route('tiket.store'), [
                'unit_id' => $field->subUnit->unit_id,
                'sub_unit_id' => $field->sub_unit_id,
                'form_data' => json_encode((object) $formData),
            ]);
    }
}
