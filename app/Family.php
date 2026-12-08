<?php

namespace App;

use App\Services\VoucherEvaluator\AbstractEvaluator;
use App\Services\VoucherEvaluator\EvaluatorFactory;
use App\Services\VoucherEvaluator\Evaluators\VoucherEvaluator;
use App\Services\VoucherEvaluator\IEvaluee;
use App\Traits\Aliasable;
use App\Traits\Evaluable;
use Carbon\Carbon;
use DB;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Log;

/**
 * @mixin Eloquent
 * @property Carbon|null $leaving_on
 * @property string $leaving_leaving_reason
 * @property Carbon|null $rejoin_on
 * @property string $leave_amount
 * @property int $centre_sequence
 * @property Collection|Carer[] $carers
 * @property Collection|Child[] $children
 * @property Collection|Note[] $notes
 * @property Collection|Registration[] $registrations
 * @property Centre $initialCentre
 * @property string $rvid
 * @property-read string|null $pri_carer
 *
 */
class Family extends Model implements IEvaluee
{
    use Aliasable;
    use Evaluable;

    public const PROGRAMME_ALIASES = [
        "Family",
        "Household",
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'leaving_on',
        'leaving_reason',
        'centre_sequence',
        'rejoin_on',
        'leave_amount',
    ];

    /**
     * The attributes that are cast as dates.
     *
     * @var array
     */
    protected $casts = [
        'leaving_on' => 'datetime',
        'rejoin_on' => 'datetime',
    ];

    /**
     * Attributes to auto-calculate and add when we ask.
     *
     * @var array
     */
    protected $appends = [
        'expecting',
        'rvid',
    ];

    public static function findByRvid(string $rvid): ?self
    {
        $rvid = strtoupper(trim($rvid));

        if ($rvid === '') {
            return null;
        }

        // IMPORTANT: longest prefix first (prevents AB matching before AB1)
        $centres = Centre::query()
            ->select('id', 'prefix')
            ->orderByRaw('LENGTH(prefix) DESC')
            ->get()->all();

        foreach ($centres as $centre) {
            if (!str_starts_with($rvid, $centre->prefix)) {
                continue;
            }
            $sequencePart = substr($rvid, strlen($centre->prefix));

            if (!ctype_digit($sequencePart)) {
                continue;
            }

            $sequence = (int)$sequencePart;

            return self::query()
                ->where('initial_centre_id', $centre->id)
                ->where('centre_sequence', $sequence)
                ->first();
        }

        return null;
    }

    /**
     * Gets the evaluator from up the chain.
     *
     * @return VoucherEvaluator
     */
    public function getEvaluator(): AbstractEvaluator
    {
        if (!empty($this->registrations)) {
            return $this->registrations()->first()->getEvaluator();
        }

        $this->_evaluator = ($this->_evaluator) ?? EvaluatorFactory::make();
        return $this->_evaluator;
    }

    /**
     * Gets the due date of the earliest extant pregnancy or Null
     *
     * @return Carbon|null
     */
    public function getExpectingAttribute(): ?Carbon
    {
        return $this->children
            ->where('born', false)
            ->min('dob');
    }

    /**
     * Check if family has any unborn children (active pregnancy)
     *
     * @return bool
     */
    public function isPregnant(): bool
    {
        return $this->children->contains(fn (Child $child) => !$child->born);
    }

    /**
     * Generates and sets the components required for an RVID.
     *
     * @param Centre $centre
     * @param bool $switch Force the user to switch centre and change RVID.
     */
    public function lockToCentre(Centre $centre, bool $switch = false): void
    {
        // Check we don't have one.
        if (!$this->centre_sequence || $switch) {
            if ($centre) {
                // Get the centre's next sequence.
                $this->centre_sequence = $centre->nextCentreSequence();
                // set the sequence
                $this->initialCentre()->associate($centre);
            } else {
                Log::info('Failed to generate RVID: No Centre given.');
            }
        } else {
            Log::info('Failed to generate RVID: ' . $this->rvid . ' already exists.');
        }
    }

    /**
     * Calculate the 'rvid' attribute and return it.
     *
     * @return string
     */
    public function getRvidAttribute(): string
    {
        $rvid = "UNKNOWN";
        if ($this->initialCentre && $this->centre_sequence) {
            $rvid = $this->initialCentre->prefix . str_pad((string)$this->centre_sequence, 4, "0", STR_PAD_LEFT);
        }
        return $rvid;
    }

    /**
     * Get the Family's designated Carers
     * There should always be ONE of these!
     *
     * @return HasMany<Carer, $this>
     */
    public function carers(): HasMany
    {
        return $this->hasMany(Carer::class);
    }

    /**
     * Get the Family's Children
     * @return HasMany<Child, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Child::class);
    }

    /**
     * Get Notes about this Family
     *
     * @return HasMany<Note, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    /**
     * Get the Registrations with Centres for this Family
     *
     * @return HasMany<Registration, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    /**
     * Get the Family's intial registered Centre.
     * @return BelongsTo<Centre, $this>
     */
    public function initialCentre(): BelongsTo
    {
        return $this->belongsTo(Centre::class, 'initial_centre_id');
    }

    public function scopeWithPrimaryCarer($query)
    {
        $subQuery = DB::table('carers')
            ->select('name')
            ->whereRaw('family_id = families.id')
            ->orderBy('id', 'asc')
            ->limit(1);

        return $query->select('families.*')->selectSub($subQuery, 'pri_carer');
    }

    /** Check status of family (active or not active)
     * @return bool
     */
    public function status(): bool
    {
        return $this->leaving_on === null
            || ($this->rejoin_on > $this->leaving_on);
    }

    /**
     * Fetches only Families on the project; the SQL equivalent of status()
     * @param Builder $query
     * @return Builder
     */
    public function scopeOnProject(Builder $query): Builder
    {
        return $query->where(function ($q) {
            $q->whereNull('leaving_on')
                ->orWhereColumn('rejoin_on', '>', 'leaving_on');
        });
    }
}
