<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable([
    'name',
    'email',
    'phone',
    'address',
    'city',
    'state',
    'country',
    'logo',
])]
class Business extends Model
{
    //
}