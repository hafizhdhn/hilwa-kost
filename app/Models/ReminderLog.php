<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['bill_id', 'jenis', 'hari_telat', 'user_id', 'kanal', 'status', 'percobaan', 'error', 'tanggal', 'sent_at'])]
class ReminderLog extends Model
{
    public const KANAL = ['push' => 'Push', 'email' => 'Email', 'aplikasi' => 'Aplikasi'];

    public const STATUS = ['terjadwal' => 'Terjadwal', 'terkirim' => 'Terkirim', 'gagal' => 'Gagal', 'dilewati' => 'Dilewati'];

    protected function casts(): array
    {
        return ['tanggal' => 'immutable_date:Y-m-d', 'sent_at' => 'datetime', 'hari_telat' => 'integer', 'percobaan' => 'integer'];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
