<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Support\MediaDisk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_signed_in_user_can_see_their_profile(): void
    {
        $student = User::factory()->student()->create([
            'name' => 'Ada Student',
            'email' => 'ada@example.test',
        ]);

        $this->actingAs($student)
            ->get(route('profile'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Profile/Show')
                ->where('user.name', 'Ada Student')
                ->where('user.email', 'ada@example.test')
                ->where('user.bio', null)
                ->where('user.role', 'student')
                ->where('user.avatar_url', null)
                ->where('totals.courses_teaching', 0)
                ->where('totals.classes', 0)
            );
    }

    public function test_a_user_can_update_their_personal_details(): void
    {
        $student = User::factory()->student()->create([
            'name' => 'Ada Student',
            'email' => 'ada@example.test',
        ]);

        $this->actingAs($student)
            ->patch(route('profile.update'), [
                'name' => 'Ada Lovelace',
                'email' => 'Ada.Lovelace@Example.Test',
                'bio' => 'Mathematics, computing, and a little poetry.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $student->refresh();

        $this->assertSame('Ada Lovelace', $student->name);
        $this->assertSame('ada.lovelace@example.test', $student->email);
        $this->assertSame('Mathematics, computing, and a little poetry.', $student->bio);
    }

    public function test_a_profile_update_cannot_take_another_accounts_email(): void
    {
        $student = User::factory()->student()->create();
        User::factory()->create(['email' => 'taken@example.test']);

        $this->actingAs($student)
            ->patch(route('profile.update'), [
                'name' => $student->name,
                'email' => 'taken@example.test',
                'bio' => null,
            ])
            ->assertSessionHasErrors('email');

        $this->assertNotSame('taken@example.test', $student->refresh()->email);
    }

    public function test_a_user_can_change_their_password(): void
    {
        $student = User::factory()->student()->create(['password' => 'password']);

        $this->actingAs($student)
            ->put(route('profile.password'), [
                'current_password' => 'password',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue(Hash::check('new-password-123', $student->refresh()->password));
    }

    public function test_a_password_change_requires_the_current_password(): void
    {
        $student = User::factory()->student()->create(['password' => 'password']);

        $this->actingAs($student)
            ->put(route('profile.password'), [
                'current_password' => 'wrong-password',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('password', $student->refresh()->password));
    }

    public function test_a_user_can_upload_and_remove_a_profile_photo(): void
    {
        Storage::fake(MediaDisk::name());

        $student = User::factory()->student()->create();

        $this->actingAs($student)
            ->post(route('profile.avatar'), [
                'avatar' => UploadedFile::fake()->image('portrait.jpg', 320, 320),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $student->refresh();
        $path = (string) $student->avatar_path;

        $this->assertNotSame('', $path);
        $this->assertSame(MediaDisk::name(), $student->avatar_disk);
        Storage::disk(MediaDisk::name())->assertExists($path);
        $this->assertNotNull($student->avatarUrl());

        $this->actingAs($student)
            ->get((string) $student->avatarUrl())
            ->assertOk()
            ->assertHeader('content-type', 'image/jpeg');

        $this->actingAs($student)
            ->delete(route('profile.avatar'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNull($student->refresh()->avatar_path);
        $this->assertNull($student->avatar_disk);
        Storage::disk(MediaDisk::name())->assertMissing($path);
    }

    public function test_a_profile_photo_must_be_an_image(): void
    {
        Storage::fake(MediaDisk::name());

        $student = User::factory()->student()->create();

        $this->actingAs($student)
            ->post(route('profile.avatar'), [
                'avatar' => UploadedFile::fake()->create('notes.pdf', 12, 'application/pdf'),
            ])
            ->assertSessionHasErrors('avatar');

        $this->assertNull($student->refresh()->avatar_path);
    }

    public function test_guests_are_redirected_from_the_profile(): void
    {
        $this->get(route('profile'))->assertRedirect(route('login'));
    }

    public function test_guests_cannot_view_profile_photos(): void
    {
        $user = User::factory()->create();

        $this->get(route('avatars.show', $user))->assertRedirect(route('login'));
    }
}
