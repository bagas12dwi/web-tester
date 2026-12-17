<?php

namespace Tests\Feature;

use App\Models\TestBuilder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestBuilderFlowViewTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    public function test_create_page_contains_flow_diagram_controls(): void
    {
        $response = $this->actingAs($this->admin())->get(route('test-builders.create'));

        $response->assertOk()
            ->assertSeeInOrder(['drawflow@0.0.60', 'css/app.css', 'js/app.js', 'data-flow-canvas'], false)
            ->assertSee('Diagram Flow')
            ->assertSee('sk-flow-toolbar', false)
            ->assertSee('Rapikan Posisi');
    }

    public function test_edit_page_renders_saved_steps_for_the_flow_diagram(): void
    {
        $builder = TestBuilder::create([
            'user_id' => $this->admin()->id,
            'name' => 'Skenario Flow',
            'tags' => ['smoke'],
            'file_name' => 'builder-flow-test.spec.ts',
            'steps' => [
                ['action' => 'login'],
                ['action' => 'goto', 'url' => '/purchasing/order'],
            ],
        ]);

        $response = $this->actingAs($this->admin())
            ->get(route('test-builders.edit', $builder));

        $response->assertOk()
            ->assertSee('Diagram Flow')
            ->assertSee('data-flow-canvas', false)
            ->assertSee('purchasing', false);
    }
}
