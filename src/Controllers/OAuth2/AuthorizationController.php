<?php

declare(strict_types=1);

namespace Engelsystem\Controllers\OAuth2;

use Carbon\Carbon;
use Engelsystem\Controllers\BaseController;
use Engelsystem\Controllers\HasUserNotifications;
use Engelsystem\Controllers\NotificationType;
use Engelsystem\Helpers\Authenticator;
use Engelsystem\Http\Exceptions\HttpException;
use Engelsystem\Http\Redirector;
use Engelsystem\Http\Request;
use Engelsystem\Http\Response;
use Engelsystem\Models\User\User;
use Engelsystem\OAuth2Server\Entity\ClientEntity;
use Engelsystem\OAuth2Server\Entity\UserEntity;
use Engelsystem\OAuth2Server\Repository\ScopeRepository;
use Illuminate\Support\Str;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\RequestTypes\AuthorizationRequest;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

class AuthorizationController extends BaseController
{
    use ChecksOAuth2ServerEnabled;
    use ConvertsPsrResponses;
    use HasUserNotifications;

    public function __construct(
        protected AuthorizationServer $server,
        protected Authenticator $auth,
        protected LoggerInterface $log,
        protected Redirector $redirect,
        protected Response $response,
        protected ScopeRepository $scopes,
        protected SessionInterface $session
    ) {
    }

    public function authorize(Request $request): Response
    {
        $user = $this->auth->user();
        $prompt = explode(' ', $request->query->getString('prompt'));
        $maxAge = $request->query->get('max_age');
        $loginRequired = !$user
            || in_array('login', $prompt, true)
            || (!is_null($maxAge) && time() - $this->authTime() > (int) $maxAge);

        if (in_array('none', $prompt, true)) {
            return $this->promptNone($request, $loginRequired ? null : $user);
        }

        if ($loginRequired) {
            return $this->login($request, (bool) $user);
        }

        try {
            $authRequest = $this->validateRequest($request, $user);
        } catch (OAuthServerException $e) {
            return $this->errorResponse($e);
        }

        // Pending requests are identified by a form field so that consent given in one tab
        // can not approve a request opened in another tab
        $requestId = Str::random(32);
        $pending = $this->session->get('oauth2_authorize_requests', []);
        $pending[$requestId] = $request->getQueryParams();
        $this->session->set('oauth2_authorize_requests', $pending);

        /** @var ClientEntity $client */
        $client = $authRequest->getClient();

        return $this->response->withView('pages/oauth2/authorize', [
            'client'     => $client->getModel(),
            'scopes'     => $authRequest->getScopes(),
            'request_id' => $requestId,
        ]);
    }

    public function processAuthorization(Request $request): Response
    {
        $user = $this->auth->user();
        if (!$user) {
            return $this->redirect->to('/login');
        }

        $pending = $this->session->get('oauth2_authorize_requests', []);
        $requestId = (string) $request->postData('request_id');
        $params = $pending[$requestId] ?? null;

        unset($pending[$requestId]);
        $this->session->set('oauth2_authorize_requests', $pending);

        if (!$params) {
            $this->addNotification('oauth2.authorize.expired', NotificationType::ERROR);

            return $this->redirect->to('/');
        }

        $approved = $request->request->has('approve');

        try {
            $authRequest = $this->validateRequest($request->withQueryParams($params), $user);
            $authRequest->setUser(new UserEntity($user));
            $authRequest->setAuthorizationApproved($approved);

            $this->log->info('OAuth2 authorization {decision} for client {client}', [
                'decision' => $approved ? 'approved' : 'denied',
                'client'   => $authRequest->getClient()->getName(),
            ]);

            return $this->fromPsrResponse(
                $this->server->completeAuthorizationRequest($authRequest, $this->newPsrResponse())
            );
        } catch (OAuthServerException $e) {
            return $this->errorResponse($e);
        }
    }

    protected function login(Request $request, bool $loggedIn): Response
    {
        // Logging in again starts a new session anyway
        if ($loggedIn) {
            $this->session->invalidate();
        }

        // The new login satisfies them, keeping them would require another one after it
        $query = $request->getQueryParams();
        unset($query['prompt'], $query['max_age']);

        // Used by AuthController::loginUser to continue here after logging in
        $targetUrl = strtok($request->getRequestTarget(), '?') . '?' . http_build_query($query);
        $this->session->set('oauth2_target_url', $targetUrl);
        $this->session->set('oauth2_target_expires_at', Carbon::now()->addMinutes(10));

        return $this->redirect->to('/login');
    }

    /**
     * Consent is asked for on every authorization, so it is always required if the user is logged in
     */
    protected function promptNone(Request $request, ?User $user): Response
    {
        try {
            $authRequest = $user
                ? $this->validateRequest($request, $user)
                : $this->server->validateAuthorizationRequest($request);
        } catch (OAuthServerException $e) {
            return $this->errorResponse($e);
        }

        return $this->errorResponse(new OAuthServerException(
            $user ? 'The user has to approve the request' : 'The user has to log in',
            0,
            $user ? 'consent_required' : 'login_required',
            400,
            null,
            $this->redirectUriWithState($authRequest)
        ));
    }

    /**
     * AuthController::loginUser() starts a new session, so it was created when the user logged in
     */
    protected function authTime(): int
    {
        return $this->session->getMetadataBag()->getCreated();
    }

    protected function validateRequest(Request $request, User $user): AuthorizationRequest
    {
        $authRequest = $this->server->validateAuthorizationRequest(
            $request->withAttribute('auth_time', $this->authTime())
        );

        if ($authRequest->getCodeChallengeMethod() === 'plain') {
            throw OAuthServerException::invalidRequest('code_challenge_method', 'Use S256');
        }

        /** @var ClientEntity $client */
        $client = $authRequest->getClient();
        if (!$client->getModel()->allowsUser($user)) {
            throw OAuthServerException::accessDenied(
                'User is not allowed to use this client',
                $this->redirectUriWithState($authRequest)
            );
        }

        $authRequest->setScopes(
            $this->scopes->finalizeScopes($authRequest->getScopes(), $authRequest->getGrantTypeId(), $client)
        );

        return $authRequest;
    }

    protected function redirectUriWithState(AuthorizationRequest $authRequest): string
    {
        $redirectUri = $authRequest->getRedirectUri() ?? ((array) $authRequest->getClient()->getRedirectUri())[0];
        $state = $authRequest->getState();

        if ($state === null) {
            return $redirectUri;
        }

        return $redirectUri . (str_contains($redirectUri, '?') ? '&' : '?') . http_build_query(['state' => $state]);
    }

    /**
     * Errors are sent back to the client if the redirect URI is known to be valid,
     * otherwise they are shown to the user
     */
    protected function errorResponse(OAuthServerException $e): Response
    {
        $this->log->warning('OAuth2 authorization error: {error} {hint}', [
            'error' => $e->getMessage(),
            'hint'  => $e->getHint(),
        ]);

        if (!$e->hasRedirect()) {
            throw new HttpException($e->getHttpStatusCode(), 'oauth2.authorize.invalid', [], 0, $e);
        }

        return $this->fromPsrResponse($e->generateHttpResponse($this->newPsrResponse()));
    }
}
