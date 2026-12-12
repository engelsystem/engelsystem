<?php

declare(strict_types=1);

namespace Engelsystem\Models;

use Carbon\Carbon;
use Engelsystem\Models\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * @property int         $id
 * @property string      $identifier
 * @property string      $name
 * @property string|null $secret
 * @property string[]    $redirect_uris
 * @property string[]    $grants
 * @property string[]    $scopes
 * @property bool        $confidential
 * @property bool        $active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property-read Collection|AngelType[]         $angelTypes
 * @property-read Collection|OAuth2AccessToken[] $accessTokens
 * @property-read Collection|OAuth2AuthCode[]    $authCodes
 *
 * @method static QueryBuilder|OAuth2Client[] whereId($value)
 * @method static QueryBuilder|OAuth2Client[] whereIdentifier($value)
 * @method static QueryBuilder|OAuth2Client[] whereName($value)
 * @method static QueryBuilder|OAuth2Client[] whereActive($value)
 */
class OAuth2Client extends BaseModel
{
    use HasFactory;

    public $table = 'oauth2_clients'; // phpcs:ignore

    /** @var bool Enable timestamps */
    public $timestamps = true; // phpcs:ignore

    /** @var array<string, mixed> default attributes */
    protected $attributes = [ // phpcs:ignore
        'secret'       => null,
        'confidential' => true,
        'active'       => true,
    ];

    /** @var array<string> */
    protected $fillable = [ // phpcs:ignore
        'identifier',
        'name',
        'secret',
        'redirect_uris',
        'grants',
        'scopes',
        'confidential',
        'active',
    ];

    /** @var array<string, string> */
    protected $casts = [ // phpcs:ignore
        'redirect_uris' => 'array',
        'grants'        => 'array',
        'scopes'        => 'array',
        'confidential'  => 'boolean',
        'active'        => 'boolean',
    ];

    /** @var array<string> */
    protected $hidden = ['secret']; // phpcs:ignore

    public function angelTypes(): BelongsToMany
    {
        return $this->belongsToMany(AngelType::class, 'oauth2_client_angel_type', 'oauth2_client_id');
    }

    public function accessTokens(): HasMany
    {
        return $this->hasMany(OAuth2AccessToken::class, 'oauth2_client_id');
    }

    public function authCodes(): HasMany
    {
        return $this->hasMany(OAuth2AuthCode::class, 'oauth2_client_id');
    }

    /**
     * Restricted clients require a membership in one of their angel types,
     * restricted angel types require a confirmed membership
     */
    public function allowsUser(User $user): bool
    {
        if (!$this->active) {
            return false;
        }

        if ($this->angelTypes->isEmpty()) {
            return true;
        }

        return $user->userAngelTypes()
            ->whereIn('angel_types.id', $this->angelTypes->pluck('id'))
            ->where(function (Builder $query): void {
                $query->where('angel_types.restricted', false)
                    ->orWhereNotNull('user_angel_type.confirm_user_id');
            })
            ->exists();
    }
}
