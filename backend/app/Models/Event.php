<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Event extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'title',
        'description',
        'location',
        'date',
        'time_start',
        'time_end',
        'category',
        'status',
        'capacity',
        'is_free',
        'contact_email',
        'image_url',
        'registration_deadline',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'registration_deadline' => 'date',
            'is_free' => 'boolean',
            'capacity' => 'integer',
        ];
    }

    protected $appends = [
        'seats_available',
        'is_full',
    ];

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function user(): BelongsTo
    {
        return $this->organizer();
    }

    public function rsvps(): HasMany
    {
        return $this->hasMany(EventRsvp::class);
    }

    public function attendees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_rsvps')
            ->withPivot(['status', 'rsvp_at'])
            ->withTimestamps();
    }

    public function getRsvpCountAttribute(): int
    {
        return $this->relationLoaded('rsvps')
            ? $this->rsvps->count()
            : ($this->rsvps_count ?? $this->rsvps()->count());
    }

    public function getSeatsAvailableAttribute(): ?int
    {
        if (is_null($this->capacity)) {
            return null;
        }

        $rsvpsCount = $this->rsvp_count;

        return max(0, $this->capacity - $rsvpsCount);
    }

    public function getIsFullAttribute(): bool
    {
        if (is_null($this->capacity)) {
            return false;
        }

        $rsvpsCount = $this->rsvp_count;

        return $rsvpsCount >= $this->capacity;
    }

    public function scopeByCategory(Builder $query, string $category): Builder
    {
        return $query->where('category', $category);
    }

    public function scopeFree(Builder $query): Builder
    {
        return $query->where('is_free', true);
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->where('status', 'upcoming')
            ->where('date', '>=', now()->toDateString());
    }
}
