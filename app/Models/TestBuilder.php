<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TestBuilder extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'tags',
        'file_name',
        'steps',
        'user_id',
    ];

    // JSON di DB otomatis jadi array PHP, dan sebaliknya
    protected $casts = [
        'steps' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}