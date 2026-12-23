<?php

namespace Tests;

use App\Models\Member;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * The admins of two households. Sign in as one with
     * `$this->actingAs($admin->user)` and try the records of the other.
     *
     * @return array{Member, Member}
     */
    protected function createTwoHouseholds(): array
    {
        return [
            Member::factory()->admin()->create(),
            Member::factory()->admin()->create(),
        ];
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
