<?php

declare(strict_types=1);

namespace Engelsystem\Controllers\OAuth2;

use Engelsystem\Config\Config;
use Engelsystem\Controllers\BaseController;
use Engelsystem\Http\Request;
use Engelsystem\Http\Response;
use Engelsystem\Models\AngelType;
use Engelsystem\Models\User\User;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\ResourceServer;
use Psr\Log\LoggerInterface;

class UserInfoController extends BaseController
{
    use ChecksOAuth2ServerEnabled;

    public function __construct(
        protected Config $config,
        protected LoggerInterface $log,
        protected ResourceServer $resourceServer,
        protected Response $response,
        protected User $user
    ) {
    }

    public function userinfo(Request $request): Response
    {
        try {
            $request = $this->resourceServer->validateAuthenticatedRequest($request);
        } catch (OAuthServerException $e) {
            $this->log->warning('OAuth2 userinfo error: {error} {hint}', [
                'error' => $e->getMessage(),
                'hint'  => $e->getHint(),
            ]);

            return $this->response
                ->withStatus(401)
                ->withHeader('WWW-Authenticate', 'Bearer error="invalid_token"')
                ->withHeader('content-type', 'application/json')
                ->withContent(json_encode([
                    'error'             => 'invalid_token',
                    'error_description' => $e->getMessage(),
                ]));
        }

        /** @var User $user */
        $user = $this->user->findOrFail($request->getAttribute('oauth_user_id'));

        return $this->response
            ->withHeader('content-type', 'application/json')
            ->withContent(json_encode($this->claims($user, $request->getAttribute('oauth_scopes'))));
    }

    /**
     * @param string[] $scopes
     */
    protected function claims(User $user, array $scopes): array
    {
        $info = ['sub' => (string) $user->id];

        if (in_array('profile', $scopes, true)) {
            $info['name'] = $user->displayName;
            $info['preferred_username'] = $user->name;

            if ($this->config->get('display_full_name')) {
                $info['given_name'] = $user->personalData->first_name;
                $info['family_name'] = $user->personalData->last_name;
            }

            if ($this->config->get('enable_pronoun')) {
                $info['pronoun'] = $user->personalData->pronoun;
            }
        }

        if (in_array('email', $scopes, true)) {
            $info['email'] = $user->email;
            $info['email_verified'] = $user->state->email_confirmed;
        }

        if (in_array('angeltypes', $scopes, true)) {
            $info['angeltypes'] = $user->userAngelTypes
                ->filter(fn(AngelType $angelType) => !$angelType->restricted || $angelType->pivot->confirm_user_id)
                ->map(fn(AngelType $angelType) => [
                    'id'        => $angelType->id,
                    'name'      => $angelType->name,
                    'supporter' => $angelType->pivot->supporter,
                ])
                ->values()
                ->all();
        }

        if (in_array('groups', $scopes, true)) {
            $info['groups'] = $user->groups->pluck('name')->all();
        }

        // Claims without a value are omitted (OpenID Connect Core 5.3.2)
        return array_filter($info, fn(mixed $value) => !in_array($value, [null, ''], true));
    }
}
