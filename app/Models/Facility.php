<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Facility extends Model
{
    protected $fillable = ['name', 'type', 'address', 'phone', 'location'];
    public function doctors() { return $this->hasMany(Doctor::class); }
}
