<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Department extends Model
{
    //
    protected $fillable = [
        'name',
        'description',
        'isActive'
    ];

    protected $attributes = [
        'isActive' => true
    ];
}
