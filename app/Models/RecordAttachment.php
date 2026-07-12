<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecordAttachment extends Model
{
    protected $fillable = ['medical_record_id', 'original_name', 'path', 'mime_type', 'size'];
    protected function casts(): array { return ['size' => 'integer']; }
    public function medicalRecord() { return $this->belongsTo(MedicalRecord::class); }
}
