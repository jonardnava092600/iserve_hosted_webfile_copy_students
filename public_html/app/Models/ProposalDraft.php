<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProposalDraft extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['details' => 'array', 'files' => 'array'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
