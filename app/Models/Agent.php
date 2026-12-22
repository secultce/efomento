<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Agent extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'director_position',
        'director_email',
    ];

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function collectives(): BelongsToMany
    {
        return $this->belongsToMany(Collective::class, 'agent_collective')->withTimestamps();
    }

    public function profileSnapshots(): MorphMany
    {
        return $this->morphMany(ProfileSnapshot::class, 'object');
    }

    public function latestSnapshot(): MorphOne
    {
        return $this->morphOne(ProfileSnapshot::class, 'object')->latestOfMany('recorded_at');
    }
}
