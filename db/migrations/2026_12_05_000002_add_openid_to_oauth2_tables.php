<?php

declare(strict_types=1);

namespace Engelsystem\Migrations;

use Engelsystem\Database\Migration\Migration;
use Illuminate\Database\Schema\Blueprint;

class AddOpenidToOauth2Tables extends Migration
{
    /**
     * Run the migration
     */
    public function up(): void
    {
        $this->schema->table('oauth2_auth_codes', function (Blueprint $table): void {
            $table->text('nonce')->nullable()->after('redirect_uri');
            $table->unsignedInteger('auth_time')->nullable()->after('nonce');
        });

        $this->schema->table('oauth2_access_tokens', function (Blueprint $table): void {
            $table->unsignedInteger('auth_time')->nullable()->after('scopes');
        });
    }

    /**
     * Reverse the migration
     */
    public function down(): void
    {
        $this->schema->table('oauth2_auth_codes', function (Blueprint $table): void {
            $table->dropColumn(['nonce', 'auth_time']);
        });

        $this->schema->table('oauth2_access_tokens', function (Blueprint $table): void {
            $table->dropColumn('auth_time');
        });
    }
}
