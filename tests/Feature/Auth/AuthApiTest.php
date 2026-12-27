<?php

namespace Tests\Feature\Auth;

use App\Models\Department;
use App\Models\User;
use App\Modules\Users\Application\Jobs\SendUserCredentialsEmailJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_user_is_blocked_until_changing_default_password_then_gains_full_access(): void
    {
        $admin = User::withoutEvents(
            fn () => User::factory()->create(['must_change_password' => false])
        );
        $department = Department::factory()->active()->create(['name' => 'قسم التقنية']);

        // 1. Admin creates user WITH required email -> temporary_password is NOT returned in response
        Queue::fake();
        $this->actingAsSuperAdmin($admin);
        $createResponse = $this->postJson('/api/v1/users', [
            'name' => 'أحمد محمد',
            'phone' => '771234567',
            'email' => 'initial.ahmed@gmail.com',
            'department_id' => $department->id,
        ])->assertCreated()
            ->assertJsonPath('data.credentials_email_queued', true);

        $this->assertArrayNotHasKey('temporary_password', $createResponse->json('data'));

        $temporaryPassword = '';
        Queue::assertPushed(SendUserCredentialsEmailJob::class, static function (SendUserCredentialsEmailJob $job) use (&$temporaryPassword): bool {
            $temporaryPassword = $job->credentialsMessage->temporaryPassword;

            return true;
        });

        $userId = $createResponse->json('data.user.id');

        // 2. First login as the new user -> receives restricted token with must_change_password = true
        auth()->forgetGuards();
        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'user_name' => '771234567',
            'password' => $temporaryPassword,
            'device_name' => 'postman',
        ]);

        $loginResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'يجب تغيير كلمة المرور الافتراضية وتحديث البريد الإلكتروني قبل الدخول إلى النظام.')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.must_change_password', true)
            ->assertJsonPath('data.user.id', $userId)
            ->assertJsonPath('data.user.user_name', '771234567')
            ->assertJsonPath('data.user.email', 'initial.ahmed@gmail.com')
            ->assertJsonPath('data.user.departments.0.name', 'قسم التقنية');

        $restrictedToken = $loginResponse->json('data.token');
        $this->assertIsString($restrictedToken);

        // 3. Attempting to enter protected routes before changing password is BLOCKED (403)
        $this->withToken($restrictedToken)
            ->getJson('/api/v1/auth/me')
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.code', 'PASSWORD_CHANGE_REQUIRED');

        $this->withToken($restrictedToken)
            ->getJson('/api/v1/departments')
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'PASSWORD_CHANGE_REQUIRED');

        $this->withToken($restrictedToken)
            ->getJson('/api/user')
            ->assertNotFound();

        // 4a. Suspicious / disposable email is rejected
        $this->withToken($restrictedToken)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => $temporaryPassword,
                'new_password' => 'StrongPass99',
                'new_password_confirmation' => 'StrongPass99',
                'email' => 'fake@yopmail.com',
            ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        // 4c. Short 6-character temporary password cannot be used as new password (< 8 chars)
        $this->withToken($restrictedToken)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => $temporaryPassword,
                'new_password' => $temporaryPassword,
                'new_password_confirmation' => $temporaryPassword,
                'email' => 'Ahmed@Gmail.com',
            ])->assertUnprocessable()
            ->assertJsonValidationErrors(['new_password']);

        // 5. Change password + add valid trusted email -> revokes restricted token & issues full-access token
        $changeResponse = $this->withToken($restrictedToken)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => $temporaryPassword,
                'new_password' => 'StrongPass99',
                'new_password_confirmation' => 'StrongPass99',
                'email' => '  Ahmed@Gmail.com  ',
                'device_name' => 'postman',
            ]);

        $changeResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.must_change_password', false)
            ->assertJsonPath('data.user.must_change_password', false)
            ->assertJsonPath('data.user.email', 'ahmed@gmail.com');

        $fullToken = $changeResponse->json('data.token');
        $this->assertNotSame($restrictedToken, $fullToken);

        // 6. New full token can now access the system
        auth()->forgetGuards();
        $this->withToken($fullToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $userId)
            ->assertJsonPath('data.email', 'ahmed@gmail.com')
            ->assertJsonPath('data.must_change_password', false);

        // 7. Old restricted token was revoked (clear Sanctum guard cache first)
        auth()->forgetGuards();
        $this->withToken($restrictedToken)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'غير مصرح بالدخول. يرجى تسجيل الدخول أولاً.');

        // 8. DB state & ActivityLog verification (logged_in + password_changed, no noisy updated)
        $user = User::findOrFail($userId);
        $this->assertNotNull($user->last_login_at);
        $this->assertFalse($user->must_change_password);
        $this->assertSame('ahmed@gmail.com', $user->email);
        $this->assertTrue(Hash::check('StrongPass99', $user->password));

        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'auth')
                ->where('event', 'logged_in')
                ->where('subject_id', $userId)
                ->exists()
        );

        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'auth')
                ->where('event', 'password_changed')
                ->where('subject_id', $userId)
                ->exists()
        );

        $this->assertFalse(
            Activity::query()
                ->where('log_name', 'users')
                ->where('event', 'updated')
                ->where('subject_id', $userId)
                ->exists()
        );

        // 9. Legacy user without email is still required to provide email on first password change
        $legacyNoEmail = User::withoutEvents(fn () => User::factory()->create([
            'phone' => '771234500',
            'user_name' => '771234500',
            'email' => null,
            'password' => 'TempLegacy1',
            'is_active' => true,
            'must_change_password' => true,
        ]));
        $legacyNoEmail->departments()->attach($department->id, ['is_active' => true]);

        auth()->forgetGuards();
        $legacyLogin = $this->postJson('/api/v1/auth/login', [
            'user_name' => '771234500',
            'password' => 'TempLegacy1',
        ])->assertOk();

        auth()->forgetGuards();
        $this->withToken($legacyLogin->json('data.token'))
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'TempLegacy1',
                'new_password' => 'StrongPass99',
                'new_password_confirmation' => 'StrongPass99',
            ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_user_who_already_changed_password_enters_directly_after_login(): void
    {
        $user = User::factory()->create([
            'email' => 'sara@example.com',
            'password' => 'MySecret123',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'user_name' => 'sara@example.com',
            'password' => 'MySecret123',
        ]);

        $loginResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم تسجيل الدخول بنجاح.')
            ->assertJsonPath('data.must_change_password', false);

        $this->withToken($loginResponse->json('data.token'))
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    public function test_login_allows_user_name_and_email_only_and_rejects_phone(): void
    {
        $user = User::factory()->create([
            'user_name' => 'sara_admin',
            'phone' => '777888999',
            'email' => 'sara.only@gmail.com',
            'password' => 'MySecret123',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        // Login via phone (when phone !== user_name) is rejected -> 401
        $this->postJson('/api/v1/auth/login', [
            'user_name' => '777888999',
            'password' => 'MySecret123',
        ])->assertUnauthorized();

        // Login via user_name succeeds
        $this->postJson('/api/v1/auth/login', [
            'user_name' => 'sara_admin',
            'password' => 'MySecret123',
        ])->assertOk()
            ->assertJsonPath('data.user.id', $user->id);

        // Login via email succeeds
        $this->postJson('/api/v1/auth/login', [
            'user_name' => 'sara.only@gmail.com',
            'password' => 'MySecret123',
        ])->assertOk()
            ->assertJsonPath('data.user.id', $user->id);
    }

    public function test_change_password_fails_when_current_password_is_wrong_or_unconfirmed(): void
    {
        $user = User::factory()->create([
            'password' => 'InitialPass1',
            'must_change_password' => true,
        ]);

        $token = $user->createToken('test', ['auth:change-password'])->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'WrongCurrent',
                'new_password' => 'NewSecret123',
                'new_password_confirmation' => 'NewSecret123',
            ])->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'كلمة المرور الحالية غير صحيحة.');

        $this->withToken($token)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'InitialPass1',
                'new_password' => 'NewSecret123',
                'new_password_confirmation' => 'Mismatch123',
            ])->assertUnprocessable()
            ->assertJsonValidationErrors(['new_password']);
    }

    public function test_user_who_already_has_email_can_change_password_without_resending_email(): void
    {
        $user = User::factory()->create([
            'email' => 'existing@gmail.com',
            'password' => 'OldPass123',
            'must_change_password' => false,
        ]);

        $token = $user->createToken('web', ['*'])->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'OldPass123',
                'new_password' => 'OldPass123',
                'new_password_confirmation' => 'OldPass123',
            ])->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->withToken($token)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'OldPass123',
                'new_password' => 'NewPass456',
                'new_password_confirmation' => 'NewPass456',
            ])->assertOk()
            ->assertJsonPath('data.user.email', 'existing@gmail.com');
    }

    public function test_login_fails_with_401_for_invalid_credentials(): void
    {
        User::factory()->create([
            'user_name' => '771111111',
            'phone' => '771111111',
            'password' => 'CorrectPass123',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'user_name' => '771111111',
            'password' => 'WrongPass',
        ])->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'بيانات الدخول غير صحيحة.');

        $this->postJson('/api/v1/auth/login', [
            'user_name' => 'nonexistent',
            'password' => 'WrongPass',
        ])->assertUnauthorized()
            ->assertJsonPath('success', false);
    }

    public function test_login_fails_with_403_for_deactivated_account(): void
    {
        User::factory()->inactive()->create([
            'user_name' => '772222222',
            'phone' => '772222222',
            'password' => 'CorrectPass123',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'user_name' => '772222222',
            'password' => 'CorrectPass123',
        ])->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'الحساب موقف، يرجى التواصل مع الإدارة.');
    }

    public function test_login_validates_required_fields(): void
    {
        $this->postJson('/api/v1/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_name', 'password']);
    }

    public function test_login_locks_account_after_five_failed_attempts_and_blocks_even_valid_password(): void
    {
        $user = User::factory()->create([
            'user_name' => '775555555',
            'phone' => '775555555',
            'password' => 'CorrectPass123',
            'must_change_password' => false,
        ]);

        // Attempts 1..4 -> 401 with remaining_attempts countdown (4, 3, 2, 1)
        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'user_name' => '775555555',
                'password' => 'WrongPass',
            ])->assertUnauthorized()
                ->assertJsonPath('success', false)
                ->assertJsonPath('errors.remaining_attempts', 5 - $attempt);
        }

        // Attempt 5 -> 429 Too Many Requests + Retry-After header + ActivityLog entry
        $lockedResponse = $this->postJson('/api/v1/auth/login', [
            'user_name' => '775555555',
            'password' => 'WrongPass',
        ]);

        $lockedResponse->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.code', 'TOO_MANY_LOGIN_ATTEMPTS');

        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'auth')
                ->where('event', 'login_locked')
                ->where('subject_id', $user->id)
                ->exists()
        );

        // Attempt 6 with the CORRECT password is still blocked while locked!
        $this->postJson('/api/v1/auth/login', [
            'user_name' => '775555555',
            'password' => 'CorrectPass123',
        ])->assertStatus(429)
            ->assertJsonPath('errors.code', 'TOO_MANY_LOGIN_ATTEMPTS');
    }

    public function test_successful_login_resets_failed_attempt_counter(): void
    {
        User::factory()->create([
            'user_name' => '776666666',
            'phone' => '776666666',
            'password' => 'CorrectPass123',
            'must_change_password' => false,
        ]);

        // 2 failed attempts
        $this->postJson('/api/v1/auth/login', ['user_name' => '776666666', 'password' => 'Wrong1'])->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['user_name' => '776666666', 'password' => 'Wrong2'])->assertUnauthorized();

        // Successful login resets counter
        $this->postJson('/api/v1/auth/login', ['user_name' => '776666666', 'password' => 'CorrectPass123'])->assertOk();

        // Next failed attempt starts fresh at remaining_attempts = 4
        $this->postJson('/api/v1/auth/login', ['user_name' => '776666666', 'password' => 'Wrong3'])
            ->assertUnauthorized()
            ->assertJsonPath('errors.remaining_attempts', 4);
    }

    public function test_logout_revokes_only_current_device_token_and_logs_activity(): void
    {
        $user = User::factory()->create([
            'password' => 'SecretPass1',
            'must_change_password' => false,
        ]);

        $mobileToken = $user->createToken('mobile', ['*'])->plainTextToken;
        $desktopToken = $user->createToken('desktop', ['*'])->plainTextToken;

        // Logout from mobile device only
        $this->withToken($mobileToken)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم تسجيل الخروج بنجاح.');

        // Mobile token is now revoked (401)
        auth()->forgetGuards();
        $this->withToken($mobileToken)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        // Desktop token still works!
        auth()->forgetGuards();
        $this->withToken($desktopToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);

        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'auth')
                ->where('event', 'logged_out')
                ->where('subject_id', $user->id)
                ->exists()
        );
    }

    public function test_logout_with_all_devices_revokes_all_tokens(): void
    {
        $user = User::factory()->create([
            'password' => 'SecretPass1',
            'must_change_password' => false,
        ]);

        $tokenOne = $user->createToken('device-1', ['*'])->plainTextToken;
        $tokenTwo = $user->createToken('device-2', ['*'])->plainTextToken;

        $this->withToken($tokenOne)
            ->postJson('/api/v1/auth/logout', ['all_devices' => true])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم تسجيل الخروج من جميع الأجهزة بنجاح.');

        auth()->forgetGuards();
        $this->withToken($tokenOne)->getJson('/api/v1/auth/me')->assertUnauthorized();

        auth()->forgetGuards();
        $this->withToken($tokenTwo)->getJson('/api/v1/auth/me')->assertUnauthorized();

        // Unauthenticated logout -> 401 in Arabic
        auth()->forgetGuards();
        $this->postJson('/api/v1/auth/logout')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'غير مصرح بالدخول. يرجى تسجيل الدخول أولاً.');
    }

    public function test_authenticated_user_can_update_password_from_profile_with_confirmation(): void
    {
        $user = User::factory()->create([
            'user_name' => 'profile_user',
            'email' => 'profile@gmail.com',
            'password' => 'OldSecret123',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $currentDeviceToken = $user->createToken('web', ['*'])->plainTextToken;
        $otherDeviceToken = $user->createToken('mobile', ['*'])->plainTextToken;

        // 1. Validation errors (missing / mismatch / short) -> 422
        $this->withToken($currentDeviceToken)
            ->patchJson('/api/v1/auth/me/password', [
                'new_password' => 'short',
                'new_password_confirmation' => 'different',
            ])->assertUnprocessable()
            ->assertJsonValidationErrors(['new_password']);

        // 2. Reusing same current password is rejected -> 422
        $this->withToken($currentDeviceToken)
            ->patchJson('/api/v1/auth/me/password', [
                'new_password' => 'OldSecret123',
                'new_password_confirmation' => 'OldSecret123',
            ])->assertUnprocessable()
            ->assertJsonPath('message', 'كلمة المرور الجديدة يجب أن تختلف عن كلمة المرور الحالية.');

        // 3. Valid update using new_password + new_password_confirmation succeeds (no current_password required)
        $this->withToken($currentDeviceToken)
            ->patchJson('/api/v1/auth/me/password', [
                'new_password' => 'NewSecret123',
                'new_password_confirmation' => 'NewSecret123',
            ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'تم تحديث كلمة المرور بنجاح.')
            ->assertJsonPath('data.id', $user->id);

        $this->assertTrue(Hash::check('NewSecret123', $user->fresh()->password));

        // 4. Current device session remains active, while other device token was revoked
        auth()->forgetGuards();
        $this->withToken($currentDeviceToken)->getJson('/api/v1/auth/me')->assertOk();

        auth()->forgetGuards();
        $this->withToken($otherDeviceToken)->getJson('/api/v1/auth/me')->assertUnauthorized();

        // 5. Also supports password + password_confirmation aliases via PUT
        auth()->forgetGuards();
        $this->withToken($currentDeviceToken)
            ->putJson('/api/v1/auth/me/password', [
                'password' => 'AnotherSecret99',
                'password_confirmation' => 'AnotherSecret99',
            ])->assertOk();

        $this->assertTrue(Hash::check('AnotherSecret99', $user->fresh()->password));

        // 6. Login works with the updated password
        $this->postJson('/api/v1/auth/login', [
            'user_name' => 'profile_user',
            'password' => 'AnotherSecret99',
        ])->assertOk();

        // 7. Activity log recorded under auth / password_changed
        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'auth')
                ->where('event', 'password_changed')
                ->where('subject_id', $user->id)
                ->exists()
        );

        // 8. Restricted first-login token cannot bypass change-password via profile endpoint
        $pendingUser = User::factory()->create([
            'password' => 'TempPass123',
            'must_change_password' => true,
        ]);
        $restrictedToken = $pendingUser->createToken('web', ['auth:change-password'])->plainTextToken;

        auth()->forgetGuards();
        $this->withToken($restrictedToken)
            ->patchJson('/api/v1/auth/me/password', [
                'new_password' => 'UpdatedPass123',
                'new_password_confirmation' => 'UpdatedPass123',
            ])->assertForbidden()
            ->assertJsonPath('errors.code', 'PASSWORD_CHANGE_REQUIRED');
    }

    public function test_authenticated_user_without_users_update_permission_can_update_own_profile(): void
    {
        Storage::fake('local');
        config()->set('filesystems.attachments_disk', 'local');

        $department = Department::factory()->active()->create(['name' => 'قسم التقنية']);
        $otherUser = User::factory()->create([
            'phone' => '779000111',
            'user_name' => 'taken_user',
            'email' => 'taken@gmail.com',
        ]);

        $user = User::factory()->create([
            'name' => 'موظف عادي',
            'phone' => '771000222',
            'user_name' => 'normal_emp',
            'email' => 'normal@gmail.com',
            'password' => 'StrongPass123',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $user->departments()->attach($department->id, ['is_active' => true]);

        $token = $user->createToken('web', ['*'])->plainTextToken;

        // 1. Update text fields (including user_name) and ignore disallowed admin fields
        $updateRes = $this->withToken($token)
            ->patchJson('/api/v1/auth/me', [
                'name' => '  أحمد المحدّث  ',
                'phone' => '771000333',
                'user_name' => 'ahmed_updated',
                'email' => '  Ahmed.Updated@Gmail.com ',
                'is_active' => false,
                'must_change_password' => true,
                'password' => 'HackedPass999',
                'department_ids' => [],
                'role_ids' => [1],
            ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.name', 'أحمد المحدّث')
            ->assertJsonPath('data.phone', '771000333')
            ->assertJsonPath('data.user_name', 'ahmed_updated')
            ->assertJsonPath('data.email', 'ahmed.updated@gmail.com')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.must_change_password', false)
            ->assertJsonCount(1, 'data.departments');

        $this->assertTrue(Hash::check('StrongPass123', $user->fresh()->password));
        $this->assertSame('ahmed_updated', $user->fresh()->user_name);

        // 2. Clearing email to null or empty string is strictly rejected (422)
        $this->withToken($token)
            ->patchJson('/api/v1/auth/me', ['email' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->withToken($token)
            ->patchJson('/api/v1/auth/me', ['email' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        // 3. Duplicate phone, user_name, or email belonging to another user is rejected (422)
        $this->withToken($token)
            ->patchJson('/api/v1/auth/me', [
                'phone' => $otherUser->phone,
                'user_name' => $otherUser->user_name,
                'email' => $otherUser->email,
            ])->assertUnprocessable()
            ->assertJsonValidationErrors(['phone', 'user_name', 'email']);

        // 4. Upload and replace profile image via POST + _method=PATCH
        $this->withToken($token)
            ->post('/api/v1/auth/me', [
                '_method' => 'PATCH',
                'image' => UploadedFile::fake()->image('profile.png', 200, 200),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $firstImage = $user->fresh()->image;
        $this->assertNotNull($firstImage);
        Storage::disk('local')->assertExists($firstImage);

        // Remove profile image
        $this->withToken($token)
            ->patchJson('/api/v1/auth/me', ['remove_image' => true])
            ->assertOk()
            ->assertJsonPath('data.image', null);

        Storage::disk('local')->assertMissing($firstImage);

        // 5. Same user still CANNOT use admin users/{id} update endpoint without users.update
        $this->withToken($token)
            ->patchJson("/api/v1/users/{$user->id}", ['name' => 'ممنوع'])
            ->assertForbidden();

        // 6. Unauthenticated request -> 401
        auth()->forgetGuards();
        $this->withoutToken()->patchJson('/api/v1/auth/me', ['name' => 'زائر'])->assertUnauthorized();

        // 7. Activity log recorded under auth / updated
        $this->assertTrue(
            Activity::query()
                ->where('log_name', 'auth')
                ->where('event', 'updated')
                ->where('subject_id', $user->id)
                ->exists()
        );
    }
}
