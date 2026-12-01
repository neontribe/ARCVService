<?php

namespace App;

use App\Notifications\StorePasswordResetNotification;
use App\Traits\Retirable;
use Eloquent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\belongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @mixin Eloquent
 * @property string $name
 * @property string $email
 * @property string $password
 * @property string $role
 * @property bool $downloader
 * @property Note[] $notes
 * @property Centre[] $centres
 * @property Centre[] $homeCentres
 */
class CentreUser extends Authenticatable
{
    use Notifiable;
    use SoftDeletes;
    use Retirable;

    protected string $guard = 'store';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'downloader',
    ];

    /**
     * Calculated attributes
     *
     * @var array
     */
    protected $appends = [
        'homeCentre',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'downloader' => 'boolean',
        'deleted_at' => 'datetime',
    ];

    protected function retirableFields(): array
    {
        return [
            'name' => '[User Retired]',
            'email' => 'retired_' . Str::uuid() . '@retired.invalid',
            'password' => Hash::make(Str::uuid()),
            'remember_token' => null,
        ];
    }
    /**
     * Get the Notes that belong to this CentreUser
     */
    //Because of merge and refactoring User to CentreUser, FK has to be explicitly stated here
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class, 'user_id');
    }

    /**
     * Get the CentreUser's Current Centre
     */
    public function getCentreAttribute(): Centre
    {
        // Check the session for a variable.
        $currentCentreId = session('CentreUserCurrentCentreId');

        // check it's a number
        if (is_numeric($currentCentreId)) {
            // admin centre users may use any centre, others must use one in our set
            /** @var Centre $currentCentre */
            $currentCentre = $this->isAdminCentreUser()
                ? Centre::find($currentCentreId)
                : $this->centres()->where('id', $currentCentreId)->first();
            if ($currentCentre) {
                return $currentCentre;
            }
        }

        // return default homeCentre if broken.
        /** @var Centre $currentCentre */
        $currentCentre = $this->homeCentre;
        return $currentCentre;
    }

    /**
     * Get the centres assigned to a user
     */
    public function centres(): BelongsToMany
    {
        return $this->belongsToMany(Centre::class);
    }

    /**
     * Gets the first homeCentre, makes it an attribute.
     */
    public function getHomeCentreAttribute(): ?Model
    {
        return $this->homeCentres()->first();
    }

    /**
     * Get the home centres for this user
     * Alas, we lack a belongsToThrough method to this is a collections.
     */
    protected function homeCentres(): BelongsToMany
    {
        return $this->belongsToMany(Centre::class)->wherePivot('homeCentre', true);
    }

    /**
     * Is this CentreUser homed in the admin centre?
     */
    public function isAdminCentreUser(): bool
    {
        // strict comparison; the admin centre id is usually 0, which is falsy
        $home = $this->homeCentre;
        return $home !== null && (int) $home->id === (int) config('arc.admin_centre_id');
    }

    /**
     * Get the relevant centres for this CentreUser, accounting for it's role
     *
     * @param int|null $programme null means "all programmes" for admin centre users
     */
    public function relevantCentres(?int $programme = null): Collection
    {
        if ($this->isAdminCentreUser()) {
            return Centre::query()
                ->when($programme !== null, static function ($query) use ($programme) {
                    $query->whereHas('sponsor', static function ($query) use ($programme) {
                        $query->where('programme', $programme);
                    });
                })->get();
        }

        return match ($this->role) {
            'foodmatters_user' => Centre::whereHas('sponsor', static function ($query) use ($programme) {
                $query->where('programme', $programme ?? 0);
            })->get(),

            'centre_user' => $this->centre?->neighbours()->get() ?? collect(),

            default => collect(),
        };
    }

    /**
     * Is a given centre relevant to this CentreUser?
     */
    public function isRelevantCentre(Centre $centre): bool
    {
        return $this->relevantCentres()->contains('id', $centre->id);
    }

    /**
     * Get the centres this CentreUser may switch to as their current centre
     */
    public function switchableCentres(): Collection
    {
        return $this->isAdminCentreUser()
            ? Centre::with('sponsor')->get()
            : $this->centres()->with('sponsor')->get();
    }

    /**
     * Get the switchable centres, keyed by programme (ascending),
     * with centres sorted by name (case-insensitive) within each programme
     */
    public function switchableCentresByProgramme(): Collection
    {
        return $this->switchableCentres()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->groupBy(static fn (Centre $centre) => (int) $centre->sponsor?->programme)
            ->sortKeys()
            ->map(static fn (Collection $centres) => $centres->values());
    }

    /**
     * Send the password reset notification.
     *
     * @param string $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new StorePasswordResetNotification($token, $this->name));
    }
}
