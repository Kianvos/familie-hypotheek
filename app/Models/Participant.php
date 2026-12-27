<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'role', 'user_id', 'invitation', 'expires_at'])]
#[Hidden(['invitation'])]
class Participant extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }
}
