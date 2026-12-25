<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class SupportMessage extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = ['form' => 'array', 'answers' => 'encrypted:array', 'answered_at' => 'datetime'];
}
