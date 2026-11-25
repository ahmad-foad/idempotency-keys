<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = [
        'reference',
        'customer_email',
        'amount',
        'currency',
        'status',
        'protected_by',
    ];
}
