<?php

declare(strict_types=1);

namespace Engelsystem\Migrations;

use Engelsystem\Database\Migration\Migration;
use Illuminate\Database\Schema\Blueprint;

class AddShiftTypeTags extends Migration
{
    use Reference;

    /**
     * Run the migration
     */
    public function up(): void
    {
        $this->schema->create('shift_type_tags', function (Blueprint $table): void {
            $table->increments('id');
            $this->references($table, 'shift_types');
            $this->references($table, 'tags');

            $table->unique(['shift_type_id', 'tag_id']);
        });
    }

    /**
     * Reverse the migration
     */
    public function down(): void
    {
        $this->schema->drop('shift_type_tags');
    }
}
