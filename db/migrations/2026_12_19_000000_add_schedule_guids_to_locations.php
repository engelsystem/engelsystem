<?php

declare(strict_types=1);

namespace Engelsystem\Migrations;

use Engelsystem\Database\Migration\Migration;
use Illuminate\Database\Schema\Blueprint;

class AddScheduleGuidsToLocations extends Migration
{
    /**
     * Run the migration
     */
    public function up(): void
    {
        $this->schema->table('locations', function (Blueprint $table): void {
            $table->json('schedule_guids')->nullable()->after('dect');
        });
    }

    /**
     * Reverse the migration
     */
    public function down(): void
    {
        $this->schema->table('locations', function (Blueprint $table): void {
            $table->dropColumn('schedule_guids');
        });
    }
}
