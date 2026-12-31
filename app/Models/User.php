<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'avatar', 'avatar_type', 'social_provider', 'social_provider_id', 'is_system_user'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    use HasFactory, HasRoles, Notifiable, TwoFactorAuthenticatable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_system_user' => 'boolean',
        ];
    }

    public static function aiUser(): ?self
    {
        return self::query()
            ->where('is_system_user', true)
            ->where('email', 'ai@mondialiq.local')
            ->first();
    }

    public function scopeSystemUser(Builder $query): Builder
    {
        return $query->where('is_system_user', true);
    }

    public function scopeHuman(Builder $query): Builder
    {
        return $query->where('is_system_user', false);
    }

    public function predictions(): HasMany
    {
        return $this->hasMany(Prediction::class);
    }

    public function preference(): HasOne
    {
        return $this->hasOne(UserPreference::class);
    }

    public function userPreference(): UserPreference
    {
        return $this->preference ?? $this->preference()->firstOrCreate([], [
            'predictions_visibility' => 'public',
            'default_prediction_visibility' => 'public',
            'show_on_leaderboards' => true,
            'allow_group_visibility' => true,
        ]);
    }

    public function allowsPublicPredictionViewing(): bool
    {
        $preference = $this->preference;

        if ($preference === null) {
            return true;
        }

        return $preference->show_on_leaderboards && $preference->predictionsArePublic();
    }

    public function allowsGroupPredictionViewing(): bool
    {
        $preference = $this->preference;

        if ($preference === null) {
            return true;
        }

        return $preference->allow_group_visibility;
    }

    public function predictionsArePublic(): bool
    {
        $preference = $this->preference;

        if ($preference === null) {
            return true;
        }

        return $preference->predictionsArePublic();
    }

    public function feedbackMessages(): HasMany
    {
        return $this->hasMany(FeedbackMessage::class);
    }

    public function scoreboards(): BelongsToMany
    {
        return $this->belongsToMany(Scoreboard::class, 'users_has_scoreboards')
            ->withPivot(['role', 'joined_at'])
            ->withTimestamps();
    }

    public function ownedPredictionGroups(): HasMany
    {
        return $this->hasMany(Scoreboard::class, 'owner_id');
    }

    public function scoreboardPredictions(): HasManyThrough
    {
        return $this->hasManyThrough(
            ScoreboardPrediction::class,
            Prediction::class,
            'user_id',
            'prediction_id',
            'id',
            'id',
        );
    }

    public function predictionGroups(): BelongsToMany
    {
        return $this->scoreboards();
    }

    public function avatarUrl(): ?string
    {
        $avatar = $this->getAttribute('avatar');

        if (blank($avatar)) {
            return null;
        }

        return Str::startsWith($avatar, ['http://', 'https://'])
            ? $avatar
            : Storage::disk('public')->url($avatar);
    }

    public function removeUploadedAvatar(): void
    {
        if ($this->avatar_type === 'upload' && preg_match('~^avatars/[a-zA-Z0-9_-]+\.[a-zA-Z0-9]+$~D', (string) $this->avatar)
            && ! self::where('avatar', $this->avatar)->exists()) {
            Storage::disk('public')->delete($this->avatar);
        }
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin'
            && $this->hasAnyRole(['admin', 'super_admin'])
            && $this->hasEnabledTwoFactorAuthentication();
    }
}
