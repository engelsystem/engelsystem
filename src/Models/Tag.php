<?php

declare(strict_types=1);

namespace Engelsystem\Models;

use Engelsystem\Helpers\Color;
use Engelsystem\Models\Shifts\Shift;
use Engelsystem\Models\Shifts\ShiftType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $name
 * @property string $color
 *
 * @property-read Collection|Faq[]       $faqs
 * @property-read Collection|Shift[]     $shifts
 * @property-read Collection|ShiftType[] $shiftTypes
 *
 * @method static Builder|Group whereId($value)
 * @method static Builder|Group whereName($value)
 * @method static Builder|Group whereColor($value)
 */
class Tag extends BaseModel
{
    use HasFactory;

    /** @var string[] */
    protected $fillable = [ // phpcs:ignore
        'name',
        'color',
    ];

    /** @var array Default attributes */
    protected $attributes = [ // phpcs:ignore
        'color' => '',
    ];

    public function __construct(array $attributes = [])
    {
        $this->attributes['color'] = Color::random();
        parent::__construct($attributes);
    }

    public function faqs(): BelongsToMany
    {
        return $this->belongsToMany(Faq::class, 'faq_tags');
    }

    public function shifts(): BelongsToMany
    {
        return $this->belongsToMany(Shift::class, 'shift_tags');
    }

    public function shiftTypes(): BelongsToMany
    {
        return $this->belongsToMany(ShiftType::class, 'shift_type_tags');
    }
}
