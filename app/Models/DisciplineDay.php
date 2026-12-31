<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DisciplineDay extends Model
{
    protected $fillable = ['day', 'disciplined'];

    protected function casts(): array
    {
        return ['day' => 'immutable_date:Y-m-d', 'disciplined' => 'boolean'];
    }
}
