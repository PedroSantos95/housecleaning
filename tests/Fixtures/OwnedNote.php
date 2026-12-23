<?php

namespace Tests\Fixtures;

use App\Models\HouseholdOwnedModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A minimal household record, to test the shared scoping on its own.
 *
 * @property int $id
 * @property string $body
 */
#[Fillable(['body', 'household_id'])]
class OwnedNote extends HouseholdOwnedModel
{
    public $timestamps = false;

    public static function createTable(): void
    {
        Schema::create('owned_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained();
            $table->string('body');
        });
    }
}
