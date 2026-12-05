<?php

declare(strict_types=1);

namespace Engelsystem\Models;

use Carbon\Carbon;
use Engelsystem\Models\User\UsesUserModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * @property string      $id
 * @property int         $oauth2_client_id
 * @property string[]    $scopes
 * @property bool        $revoked
 * @property Carbon      $expires_at
 * @property string|null $redirect_uri
 * @property string|null $nonce
 * @property int|null    $auth_time
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property-read OAuth2Client $client
 *
 * @method static QueryBuilder|OAuth2AuthCode[] whereId($value)
 * @method static QueryBuilder|OAuth2AuthCode[] whereOauth2ClientId($value)
 * @method static QueryBuilder|OAuth2AuthCode[] whereRevoked($value)
 */
class OAuth2AuthCode extends BaseModel
{
    use HasFactory;
    use UsesUserModel;

    public $table = 'oauth2_auth_codes'; // phpcs:ignore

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
        'revoked',
        'expires_at',
        'redirect_uri',
        'nonce',
        'auth_time',
    ];

    /** @var array<string, string> */
    protected $casts = [ // phpcs:ignore
        'oauth2_client_id' => 'integer',
        'user_id'          => 'integer',
        'scopes'           => 'array',
        'revoked'          => 'boolean',
        'expires_at'       => 'datetime',
        'auth_time'        => 'integer',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(OAuth2Client::class, 'oauth2_client_id');
    }
}
