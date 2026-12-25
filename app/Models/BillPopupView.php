<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Popup jatuh tempo yang sudah ditutup hari itu (BR-40). */
#[Fillable(['bill_id', 'user_id', 'tanggal', 'ditutup_at'])]
class BillPopupView extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['tanggal' => 'immutable_date:Y-m-d', 'ditutup_at' => 'datetime'];
    }
}
