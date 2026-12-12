<?php

declare(strict_types=1);

namespace Engelsystem\Controllers\Admin;

use Engelsystem\Controllers\BaseController;
use Engelsystem\Controllers\HasUserNotifications;
use Engelsystem\Controllers\OAuth2\ChecksOAuth2ServerEnabled;
use Engelsystem\Http\Exceptions\ValidationException;
use Engelsystem\Http\Redirector;
use Engelsystem\Http\Request;
use Engelsystem\Http\Response;
use Engelsystem\Models\AngelType;
use Engelsystem\Models\OAuth2Client;
use Engelsystem\OAuth2Server\Repository\ScopeRepository;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;

class OAuth2ClientsController extends BaseController
{
    use ChecksOAuth2ServerEnabled;
    use HasUserNotifications;

    /** @var array<string> */
    protected array $permissions = [
        'oauth2.clients.edit',
    ];

    /** @var string[] */
    protected array $grants = ['authorization_code', 'refresh_token'];

    public function __construct(
        protected AngelType $angelType,
        protected OAuth2Client $client,
        protected LoggerInterface $log,
        protected Redirector $redirect,
        protected Response $response
    ) {
    }

    public function index(): Response
    {
        return $this->response->withView(
            'admin/oauth2-clients/index',
            ['clients' => $this->client->with('angelTypes')->orderBy('name')->get()]
        );
    }

    public function edit(Request $request): Response
    {
        $clientId = $request->getAttribute('client_id'); // optional

        $client = $clientId ? $this->client->findOrFail($clientId) : null;
        $secret = $client ? session()->remove('oauth2_client_secret.' . $client->id) : null;

        return $this->showEdit($client, $secret);
    }

    public function save(Request $request): Response
    {
        $clientId = $request->getAttribute('client_id'); // optional

        /** @var OAuth2Client $client */
        $client = $clientId ? $this->client->findOrFail($clientId) : $this->client->newInstance();

        if ($request->request->has('delete')) {
            return $this->delete($client);
        }

        $data = $this->validate($request, [
            'name'              => 'required|length:0:255',
            'identifier'        => 'optional|regex:/^[\x21-\x7e]{1,80}$/D',
            'redirect_uris'     => 'required',
            'grants'            => 'required',
            'scopes'            => 'required',
            'angel_types'       => 'optional',
            'confidential'      => 'optional|checked',
            'active'            => 'optional|checked',
            'regenerate_secret' => 'optional|checked',
        ]);

        if (!$client->exists) {
            $client->identifier = $data['identifier'] ?? Str::random(40);
            if (OAuth2Client::whereIdentifier($client->identifier)->exists()) {
                throw new ValidationException($this->validator->addErrors([
                    'identifier' => ['validation.identifier.exists'],
                ]));
            }
        }

        $client->name = $data['name'];
        $client->redirect_uris = Str::of($data['redirect_uris'])
            ->explode("\n")
            ->map(fn(string $uri) => trim($uri))
            ->filter()
            ->values()
            ->all();
        $client->grants = array_values(array_intersect($this->grants, (array) $data['grants']));
        $client->scopes = array_values(array_intersect(ScopeRepository::SCOPES, (array) $data['scopes']));
        $client->confidential = (bool) $data['confidential'];
        $client->active = (bool) $data['active'];

        $secret = null;
        if (!$client->confidential) {
            $client->secret = null;
        } elseif (!$client->secret || $data['regenerate_secret']) {
            $secret = Str::random(64);
            $client->secret = password_hash($secret, PASSWORD_DEFAULT);
        }

        $client->save();
        $client->angelTypes()->sync(
            $this->angelType->whereIn('id', (array) ($data['angel_types'] ?? []))->pluck('id')
        );

        $this->log->info('Saved OAuth2 client "{name}" ({id})', ['name' => $client->name, 'id' => $client->id]);
        $this->addNotification('oauth2.client.edit.success');

        if ($secret) {
            session()->set('oauth2_client_secret.' . $client->id, $secret);
        }

        return $this->redirect->to('/admin/oauth2-clients/edit/' . $client->id);
    }

    protected function delete(OAuth2Client $client): Response
    {
        $client->delete();

        $this->log->info('Deleted OAuth2 client "{name}" ({id})', ['name' => $client->name, 'id' => $client->id]);
        $this->addNotification('oauth2.client.delete.success');

        return $this->redirect->to('/admin/oauth2-clients');
    }

    protected function showEdit(?OAuth2Client $client, ?string $secret = null): Response
    {
        return $this->response->withView(
            'admin/oauth2-clients/edit',
            [
                'client'      => $client,
                'secret'      => $secret,
                'angel_types' => $this->angelType->orderBy('name')->pluck('name', 'id'),
                'grants'      => array_combine($this->grants, $this->grants),
                'scopes'      => collect(ScopeRepository::SCOPES)
                    ->mapWithKeys(fn(string $scope) => [$scope => 'oauth2.scope.' . $scope]),
            ]
        );
    }
}
