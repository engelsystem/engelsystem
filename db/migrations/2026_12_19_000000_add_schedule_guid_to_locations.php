<?php

declare(strict_types=1);

namespace Engelsystem\Migrations;

use Engelsystem\Database\Migration\Migration;
use Illuminate\Database\Schema\Blueprint;

class AddScheduleGuidToLocations extends Migration
{
    /**
     * Run the migration
     */
    public function up(): void
    {
        $this->schema->table('locations', function (Blueprint $table): void {
            $table->uuid('schedule_guid')->nullable()->unique();
        });
    }

    /**
     * Reverse the migration
     */
    public function down(): void
    {
        $this->schema->table('locations', function (Blueprint $table): void {
            $table->dropColumn('schedule_guid');
        });
    }
}
