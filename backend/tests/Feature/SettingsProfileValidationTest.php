<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class SettingsProfileValidationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_profile_update_rejects_numeric_or_digit_containing_names(): void
    {
        $user = User::factory()->create([
            'role' => 'teacher',
        ]);

        foreach (['123456', 'Teacher 123'] as $name) {
            $this->actingAs($user)
                ->putJson('/api/settings/profile', [
                    'name' => $name,
                    'email' => $user->email,
                    'contact' => null,
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('name');
        }

        $this->assertSame($user->getOriginal('name'), $user->fresh()->name);
    }

    public function test_profile_update_accepts_common_punctuation_and_unicode_letters(): void
    {
        $user = User::factory()->create([
            'role' => 'teacher',
        ]);

        $this->actingAs($user)
            ->putJson('/api/settings/profile', [
                'name' => '  José O’Neil-Smith.  ',
                'email' => $user->email,
                'contact' => null,
            ])
            ->assertOk()
            ->assertJsonPath('user.name', 'José O’Neil-Smith.');

        $this->assertSame('José O’Neil-Smith.', $user->fresh()->name);
    }

    public function test_profile_update_limits_names_to_forty_characters(): void
    {
        $user = User::factory()->create([
            'role' => 'teacher',
        ]);

        $this->actingAs($user)
            ->putJson('/api/settings/profile', [
                'name' => str_repeat('A', 41),
                'email' => $user->email,
                'contact' => null,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->actingAs($user)
            ->putJson('/api/settings/profile', [
                'name' => str_repeat('A', 40),
                'email' => $user->email,
                'contact' => null,
            ])
            ->assertOk()
            ->assertJsonPath('user.name', str_repeat('A', 40));
    }

    public function test_profile_update_rejects_non_digit_or_wrong_length_contact_numbers(): void
    {
        $user = User::factory()->create([
            'role' => 'teacher',
        ]);

        foreach (['abcdefghijk', '12345', '123456789012'] as $contact) {
            $this->actingAs($user)
                ->putJson('/api/settings/profile', [
                    'name' => $user->name,
                    'email' => $user->email,
                    'contact' => $contact,
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('contact');
        }

        $this->assertNull($user->fresh()->phone);
    }

    public function test_profile_update_accepts_eleven_digit_contact_number(): void
    {
        $user = User::factory()->create([
            'role' => 'teacher',
        ]);

        $this->actingAs($user)
            ->putJson('/api/settings/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'contact' => '09123456789',
            ])
            ->assertOk()
            ->assertJsonPath('user.contact', '09123456789');

    }

    public function test_profile_update_rejects_clearing_a_previously_saved_contact_number(): void
    {
        $user = User::factory()->create([
            'role' => 'teacher',
            'phone' => '09123456789',
        ]);

        $this->actingAs($user)
            ->putJson('/api/settings/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'contact' => ' ',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('contact');

        $this->assertSame('09123456789', $user->fresh()->phone);
    }

    public function test_profile_update_allows_blank_contact_if_none_was_saved(): void
    {
        $user = User::factory()->create([
            'role' => 'teacher',
        ]);

        $this->actingAs($user)
            ->putJson('/api/settings/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'contact' => ' ',
            ])
            ->assertOk()
            ->assertJsonPath('user.contact', null);
    }
}
