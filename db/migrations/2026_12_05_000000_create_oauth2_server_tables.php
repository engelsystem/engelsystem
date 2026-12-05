<?php

declare(strict_types=1);

namespace Engelsystem\Migrations;

use Engelsystem\Database\Migration\Migration;
use Illuminate\Database\Schema\Blueprint;

class CreateOauth2ServerTables extends Migration
{
    use Reference;

    /**
     * Run the migration
     */
    public function up(): void
    {
        $this->schema->create('oauth2_clients', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('identifier', 80)->unique();
            $table->string('name');
            $table->text('secret')->nullable();
            $table->text('redirect_uris');
            $table->text('grants');
            $table->text('scopes');
            $table->boolean('confidential')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        $this->schema->create('oauth2_client_angel_type', function (Blueprint $table): void {
            $table->increments('id');
            $this->references($table, 'oauth2_clients', 'oauth2_client_id');
            $this->references($table, 'angel_types');
            $table->unique(['oauth2_client_id', 'angel_type_id']);
        });

        $this->schema->create('oauth2_access_tokens', function (Blueprint $table): void {
            $table->string('id', 100)->primary();
            $this->references($table, 'oauth2_clients', 'oauth2_client_id');
            $this->referencesUser($table);
            $table->text('scopes');
            $table->boolean('revoked')->default(false);
            $table->dateTime('expires_at');
            $table->timestamps();
        });

        $this->schema->create('oauth2_refresh_tokens', function (Blueprint $table): void {
            $table->string('id', 100)->primary();
            $this->references($table, 'oauth2_access_tokens', 'access_token_id', 'id', false, 'string');
            $table->boolean('revoked')->default(false);
            $table->dateTime('expires_at');
            $table->timestamps();
        });

        $this->schema->create('oauth2_auth_codes', function (Blueprint $table): void {
            $table->string('id', 100)->primary();
            $this->references($table, 'oauth2_clients', 'oauth2_client_id');
            $this->referencesUser($table);
            $table->text('scopes');
            $table->boolean('revoked')->default(false);
            $table->dateTime('expires_at');
            $table->text('redirect_uri')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migration
     */
    public function down(): void
    {
        $this->schema->drop('oauth2_auth_codes');
        $this->schema->drop('oauth2_refresh_tokens');
        $this->schema->drop('oauth2_access_tokens');
        $this->schema->drop('oauth2_client_angel_type');
        $this->schema->drop('oauth2_clients');
    }
}
