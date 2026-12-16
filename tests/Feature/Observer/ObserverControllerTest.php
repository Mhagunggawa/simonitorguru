<?php

namespace Tests\Feature\Observer;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ObserverControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_toggled_observer_appears_in_active_observers_list(): void
    {
        $wakasek = User::factory()->create(['role' => 'wakasek']);
        $guru = User::factory()->create(['role' => 'guru', 'is_observer' => false]);

        $this->actingAs($wakasek)
            ->post(route('observers.toggle', $guru), ['is_observer' => true])
            ->assertRedirect();

        $this->assertTrue($guru->fresh()->is_observer);

        $this->actingAs($wakasek)
            ->get(route('observers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Observer/Index')
                ->has('observers', 1)
                ->where('observers.0.id', $guru->id)
                ->where('observers.0.name', $guru->name)
            );
    }
}
