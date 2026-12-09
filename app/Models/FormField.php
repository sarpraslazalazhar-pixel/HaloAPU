<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FormField extends Model
{
    const TIPE_FIELDS = [
        'teks_pendek', 'teks_panjang', 'angka', 'tanggal', 'waktu', 'datetime',
        'dropdown', 'radio', 'checkbox', 'multi_pilih', 'upload_gambar',
        'upload_file', 'nominal_rp', 'info_peraturan'
    ];

    const TIPE_DENGAN_OPSI = ['dropdown', 'radio', 'multi_pilih'];

    protected $fillable = [
        'sub_unit_id', 'label', 'tipe_field', 'wajib', 'opsi',
        'parent_field_id', 'trigger_value', 'urutan', 'extends_resolution_sla',
        'restrict_to_submission_month', 'allow_past_dates',
    ];

    protected $casts = [
        'id'             => 'integer',
        'sub_unit_id'    => 'integer',
        'parent_field_id'=> 'integer',
        'urutan'         => 'integer',
        'opsi'           => 'array',
        'wajib'          => 'boolean',
        'extends_resolution_sla' => 'boolean',
        'restrict_to_submission_month' => 'boolean',
        'allow_past_dates' => 'boolean',
    ];

    protected static function booted()
    {
        static::saved(function ($field) {
            \Illuminate\Support\Facades\Cache::forget("form_fields_{$field->sub_unit_id}");
        });
        static::deleted(function ($field) {
            \Illuminate\Support\Facades\Cache::forget("form_fields_{$field->sub_unit_id}");
        });
    }

    public function subUnit()
    {
        return $this->belongsTo(SubUnit::class);
    }

    public function parentField()
    {
        return $this->belongsTo(FormField::class, 'parent_field_id');
    }

    public function childFields()
    {
        return $this->hasMany(FormField::class, 'parent_field_id')->orderBy('urutan');
    }

    public function isUpload(): bool
    {
        return in_array($this->tipe_field, ['upload_gambar', 'upload_file']);
    }

    public function allowsPastDates(): bool
    {
        return $this->tipe_field === 'tanggal' && (bool) ($this->allow_past_dates ?? false);
    }

    public function isRestrictedToSubmissionMonth(): bool
    {
        return $this->tipe_field === 'tanggal'
            && ! $this->allowsPastDates()
            && (bool) ($this->restrict_to_submission_month ?? false);
    }
}
