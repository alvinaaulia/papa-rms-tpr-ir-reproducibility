<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Contract extends Model
{
    protected $table = 'contract';
    protected $primaryKey = 'id_contract';

    protected $fillable = [
        'id_user',
        'contract_number',
        'contract_date',
        'start_contract',
        'end_contract',
        'leave_stock',
        'status',
    ];

    protected $casts = [
        'contract_date' => 'date',
        'start_contract' => 'date',
        'end_contract' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id');
    }
}
