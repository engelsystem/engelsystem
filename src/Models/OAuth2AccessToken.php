<?php

declare(strict_types=1);

namespace Engelsystem\Models;

use Carbon\Carbon;
use Engelsystem\Models\User\UsesUserModel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * @property string      $id
 * @property int         $oauth2_client_id
 * @property string[]    $scopes
 * @property int|null    $auth_time
 * @property bool        $revoked
 * @property Carbon      $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property-read OAuth2Client                    $client
 * @property-read Collection|OAuth2RefreshToken[] $refreshTokens
 *
 * @method static QueryBuilder|OAuth2AccessToken[] whereId($value)
 * @method static QueryBuilder|OAuth2AccessToken[] whereOauth2ClientId($value)
 * @method static QueryBuilder|OAuth2AccessToken[] whereRevoked($value)
 */
class OAuth2AccessToken extends BaseModel
{
    use HasFactory;
    use UsesUserModel;

    public $table = 'oauth2_access_tokens'; // phpcs:ignore

    /** @var bool Enable timestamps */
    public $timestamps = true; // phpcs:ignore

    public $incrementing = false; // phpcs:ignore

    protected $keyType = 'string'; // phpcs:ignore

    /** @var array<string, bool> default attributes */
    protected $attributes = [ // phpcs:ignore
        'revoked' => false,
    ];

    /** @var array<string> */
    protected $fillable = [ // phpcs:ignore
        'id',
        'oauth2_client_id',
        'user_id',
        'scopes',
        'auth_time',
        'revoked',
        'expires_at',
    ];

    /** @var array<string, string> */
    protected $casts = [ // phpcs:ignore
        'oauth2_client_id' => 'integer',
        'user_id'          => 'integer',
        'scopes'           => 'array',
        'auth_time'        => 'integer',
        'revoked'          => 'boolean',
        'expires_at'       => 'datetime',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(OAuth2Client::class, 'oauth2_client_id');
    }

    public function refreshTokens(): HasMany
    {
        return $this->hasMany(OAuth2RefreshToken::class, 'access_token_id');
    }

    public function revoke(): void
    {
        $this->revoked = true;
        $this->save();
        $this->refreshTokens()->update(['revoked' => true]);
    }
}
