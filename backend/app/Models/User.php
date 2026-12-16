<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Note: API handlers must never pass request('role') into create/update.
     * Public register / profile reject role. Admin paths use validated forceFill.
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'student_id',
        'role',
        'profile_photo',
        'must_change_password',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function announcements()
    {
        return $this->hasMany(Announcement::class);
    }

    public function organizedEvents()
    {
        return $this->hasMany(Event::class);
    }

    public function events()
    {
        return $this->organizedEvents();
    }

    public function rsvpedEvents()
    {
        return $this->belongsToMany(Event::class, 'event_rsvps')
            ->withPivot(['status', 'rsvp_at'])
            ->withTimestamps();
    }

    public function schedules()
    {
        return $this->hasMany(Schedule::class);
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isFaculty(): bool
    {
        return $this->role === 'faculty';
    }

    public function isStudent(): bool
    {
        return $this->role === 'student';
    }

    public function isStaff(): bool
    {
        return in_array($this->role, ['admin', 'faculty']);
    }

    public function chatbotMessages()
    {
        return $this->hasMany(ChatbotMessage::class);
    }
}
