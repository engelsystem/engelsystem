<?php

declare(strict_types=1);

namespace Engelsystem\Controllers\Admin;

use Engelsystem\Config\Config;
use Engelsystem\Controllers\BaseController;
use Engelsystem\Controllers\HasUserNotifications;
use Engelsystem\Http\Exceptions\HttpNotFound;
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
        protected Config $config,
        protected LoggerInterface $log,
        protected Redirector $redirect,
        protected Response $response
    ) {
        if (!$this->config->get('oauth2_server.enabled')) {
            throw new HttpNotFound();
        }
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

        return $this->showEdit($this->client->find($clientId));
    }

    public function save(Request $request): Response
    {
        $clientId = $request->getAttribute('client_id'); // optional

        /** @var OAuth2Client $client */
        $client = $this->client->findOrNew($clientId);

        if ($request->request->has('delete')) {
            return $this->delete($client);
        }

        $data = $this->validate($request, [
            'name'              => 'required|length:0:255',
            'redirect_uris'     => 'required',
            'grants'            => 'required',
            'scopes'            => 'required',
            'angel_types'       => 'optional',
            'confidential'      => 'optional|checked',
            'active'            => 'optional|checked',
            'regenerate_secret' => 'optional|checked',
        ]);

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
        $client->identifier ??= Str::random(40);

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
            return $this->showEdit($client, $secret);
        }

        return $this->redirect->to('/admin/oauth2-clients');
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
