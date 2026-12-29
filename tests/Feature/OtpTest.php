<?php

namespace Tests\Feature;

use App\Models\OtpChallenge;
use App\Models\User;
use App\Support\SaudiPhone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** No test here reaches the network: stray requests fail. */
class OtpTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '+966500007777';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        // The route throttle has its own numbers. These tests are about the OTP limits.
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_an_sms_is_sent_in_the_documented_format_and_its_code_works(): void
    {
        $this->enableSms();
        $this->app['env'] = 'production';

        $answer = $this->requestCode(phone: '٠٥٠ ٠٠٠ ٧٧٧٧')->assertOk()
            ->assertJsonPath('data.ttl_seconds', 300)
            ->assertJsonPath('data.resend_after_seconds', 45)
            ->assertJsonMissingPath('data.debug_code');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r->url() === 'https://sms.test/v1/messages'
            && $r->hasHeader('Authorization', 'Bearer test-token')
            && $r->isJson()
            && $r['recipients'] === ['966500007777']
            && $r['sender'] === 'TestSender');

        $code = $this->sentCode();
        $this->assertStringNotContainsString($code, OtpChallenge::query()->value('code_hash'));
        $this->assertStringNotContainsString('"'.$code.'"', $answer->getContent());
        $this->verifyCode($code)->assertOk()->assertJsonPath('data.next', 'complete_profile');
        $this->verifyCode($code)->assertStatus(422)->assertJsonPath('error.code', 'otp_invalid');
    }

    public function test_enabled_sms_never_uses_or_shows_the_test_code(): void
    {
        $this->enableSms();

        $this->requestCode()->assertOk()->assertJsonMissingPath('data.debug_code');
        Http::assertSentCount(1);
    }

    public function test_production_without_sms_says_so_instead_of_pretending(): void
    {
        $this->app['env'] = 'production';

        $this->requestCode()->assertStatus(503)->assertJsonPath('error.code', 'sms_unavailable');
        $this->assertSame(0, OtpChallenge::query()->count());
    }

    public function test_a_rejected_sms_is_reported_and_can_be_tried_again_at_once(): void
    {
        $this->enableSms([
            'statusCode' => 400, 'message' => 'Sender Name not active', 'errorCode' => 14,
        ], 400);
        Log::spy();

        $this->requestCode()->assertStatus(503)->assertJsonPath('error.code', 'sms_unavailable');
        $this->requestCode()->assertStatus(503);

        $code = $this->sentCode();
        Log::shouldHaveReceived('warning')->twice()->withArgs(function (string $message, array $context) use ($code) {
            $logged = $message.json_encode($context);

            return $context['error_code'] === 14
                && ! str_contains($logged, $code)
                && ! str_contains($logged, 'test-token')
                && ! str_contains($logged, '500007777');
        });
    }

    public function test_a_number_listed_as_rejected_is_a_failure(): void
    {
        $this->enableSms(['statusCode' => 201, 'accepted' => '[]', 'rejected' => '[966500007777,]'], 201);

        $this->requestCode()->assertStatus(503);
    }

    public function test_missing_account_data_is_a_failure_without_a_call(): void
    {
        $this->enableSms();
        config(['services.taqnyat.sender' => null]);

        $this->requestCode()->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_a_timeout_keeps_the_code_as_the_message_may_arrive(): void
    {
        $this->enableSms();
        Http::swap(new Factory);
        Http::fake(['*' => Http::failedConnection('cURL error 28: Operation timed out')]);

        $this->requestCode()->assertOk();
        $this->assertSame(1, OtpChallenge::query()->count());
        $this->requestCode()->assertStatus(429);

        Http::swap(new Factory);
        Http::fake(['*' => Http::failedConnection('cURL error 7: Failed to connect')]);
        $this->requestCode(phone: '0500008888')->assertStatus(503);
    }

    public function test_a_resend_waits_and_then_replaces_the_code(): void
    {
        $this->enableSms();
        $this->requestCode()->assertOk();
        $first = $this->sentCode();

        $this->requestCode()->assertStatus(429)
            ->assertJsonPath('error.code', 'otp_cooldown')
            ->assertJsonPath('error.retry_after', 45)
            ->assertHeader('Retry-After', 45);
        Http::assertSentCount(1);

        $this->travel(46)->seconds();
        // A different code than the first one, which is random.
        do {
            $this->requestCode()->assertOk();
            $second = $this->sentCode();
            $this->travel(46)->seconds();
        } while ($second === $first);

        $this->verifyCode($first)->assertStatus(422);
        $this->verifyCode($second)->assertOk();
    }

    public function test_a_request_during_another_send_does_not_send(): void
    {
        $this->enableSms();
        Cache::lock('otp-send:'.self::PHONE, 20)->get();

        $this->requestCode()->assertStatus(429)->assertJsonPath('error.code', 'otp_cooldown');
        Http::assertNothingSent();
    }

    public function test_sends_are_limited_per_number_and_per_ip(): void
    {
        config(['zahab.otp.max_sends_per_phone' => 2, 'zahab.otp.max_sends_per_ip' => 3]);

        $this->requestCode()->assertOk();
        $this->requestCode(actor: 'captain')->assertOk();
        $this->travel(46)->seconds();
        $this->requestCode()->assertStatus(429)->assertJsonPath('error.code', 'otp_send_limit');

        $this->requestCode(phone: '0500000001')->assertOk();
        $this->requestCode(phone: '0500000002')->assertStatus(429)->assertJsonPath('error.code', 'otp_send_limit');

        $this->travel(3601)->seconds();
        $this->requestCode()->assertOk();
    }

    public function test_guessing_is_stopped_even_across_new_codes(): void
    {
        config(['zahab.otp.max_attempts' => 2, 'zahab.otp.max_failures_per_phone' => 3]);

        $this->requestCode()->assertOk();
        $this->verifyCode('0000')->assertStatus(422);
        $this->verifyCode('0000')->assertStatus(422);
        $this->verifyCode('1234')->assertStatus(429)->assertJsonPath('error.code', 'otp_locked');

        $this->travel(46)->seconds();
        $this->requestCode()->assertOk();
        $this->verifyCode('0000')->assertStatus(422);
        $this->verifyCode('1234')->assertStatus(429)->assertJsonPath('error.code', 'otp_locked');
    }

    public function test_an_old_code_expires(): void
    {
        $this->requestCode()->assertOk();
        $this->travel(301)->seconds();

        $this->verifyCode('1234')->assertStatus(422)->assertJsonPath('error.code', 'otp_expired');
    }

    public function test_a_code_works_only_for_its_purpose_and_actor(): void
    {
        $this->user();
        $this->requestCode(purpose: 'reset_password')->assertOk();

        $this->verifyCode('1234', purpose: 'login')->assertStatus(422);
        $this->verifyCode('1234', purpose: 'reset_password', actor: 'captain')->assertStatus(422);
        $this->verifyCode('1234', purpose: 'reset_password')->assertOk();
    }

    public function test_a_password_is_reset_with_one_code_and_a_single_use_token(): void
    {
        foreach (['customer', 'captain'] as $actor) {
            $user = $this->user($actor);
            $user->createToken('mobile:v0');

            $this->postJson('/api/v1/auth/password/forgot', ['phone' => '0500007777', 'actor_type' => $actor])
                ->assertOk();
            $this->resetPassword($actor, 'made-up')->assertStatus(422)
                ->assertJsonPath('error.code', 'verification_expired');

            $token = $this->verifyCode('1234', purpose: 'reset_password', actor: $actor)->assertOk()
                ->assertJsonPath('data.next', 'new_password')
                ->assertJsonMissingPath('data.access_token')
                ->json('data.verification_token');

            // A refused password does not cost the user the token.
            $this->resetPassword($actor, $token, 'short')->assertStatus(422)
                ->assertJsonPath('error.code', 'validation_error');
            $this->resetPassword($actor, $token)->assertOk();
            $this->assertTrue(Hash::check('new-password-1', $user->fresh()->password_hash));
            $this->assertSame(0, $user->tokens()->count());

            $this->resetPassword($actor, $token, 'other-password')->assertStatus(422);
            $this->assertTrue(Hash::check('new-password-1', $user->fresh()->password_hash));
        }
    }

    public function test_a_token_belongs_to_its_purpose_number_and_time(): void
    {
        $this->requestCode()->assertOk();
        $registerToken = $this->verifyCode('1234')->json('data.verification_token');
        $this->user();
        $this->resetPassword('customer', $registerToken)->assertStatus(422);

        $this->user(phone: '+966500008888');
        $this->requestCode(purpose: 'reset_password')->assertOk();
        $token = $this->verifyCode('1234', purpose: 'reset_password')->json('data.verification_token');
        $this->resetPassword('customer', $token, phone: '0500008888')->assertStatus(422);

        $this->travel(16)->minutes();
        $this->resetPassword('customer', $token)->assertStatus(422);
    }

    public function test_accounts_are_checked_before_paying_for_an_sms(): void
    {
        $this->enableSms();

        // The same answer as for an existing account.
        $this->requestCode(purpose: 'reset_password')->assertOk()->assertJsonPath('data.sent', true);
        $this->requestCode(purpose: 'reset_password')->assertStatus(429);

        $this->user();
        $this->requestCode()->assertStatus(422)->assertJsonPath('error.code', 'phone_taken');
        $this->requestCode(phone: '12345')->assertStatus(422)->assertJsonPath('error.code', 'invalid_phone');
        Http::assertNothingSent();
    }

    public function test_saudi_numbers_have_one_format(): void
    {
        foreach ([
            '0500007777', '500007777', '966500007777', '+966 50 000 7777',
            '00966500007777', '+9660500007777', '٠٥٠٠٠٠٧٧٧٧',
        ] as $input) {
            $this->assertSame(self::PHONE, SaudiPhone::normalize($input), $input);
        }

        foreach (['0112345678', '05000077', '+201001234567', ''] as $input) {
            $this->assertFalse(SaudiPhone::isMobile(SaudiPhone::normalize($input)), $input);
        }
    }

    /** @param  array<string, mixed>|null  $answer */
    private function enableSms(?array $answer = null, int $status = 201): void
    {
        config(['services.taqnyat' => [
            'enabled' => true,
            'base_url' => 'https://sms.test',
            'token' => 'test-token',
            'sender' => 'TestSender',
            'timeout' => 10,
        ]]);
        Http::fake(['sms.test/*' => Http::response($answer ?? [
            'statusCode' => 201, 'messageId' => 1, 'accepted' => '[966500007777,]', 'rejected' => '[]',
        ], $status)]);
    }

    private function sentCode(): string
    {
        $body = Http::recorded()->last()[0]['body'];
        $this->assertSame(1, preg_match('/\b(\d{4})\b/u', $body, $match), $body);

        return $match[1];
    }

    private function requestCode(
        string $phone = self::PHONE,
        string $purpose = 'register',
        string $actor = 'customer',
    ): TestResponse {
        return $this->postJson('/api/v1/auth/otp/request', [
            'phone' => $phone, 'actor_type' => $actor, 'purpose' => $purpose,
        ]);
    }

    private function verifyCode(
        string $code,
        string $purpose = 'register',
        string $actor = 'customer',
    ): TestResponse {
        return $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => self::PHONE, 'actor_type' => $actor, 'purpose' => $purpose, 'code' => $code,
        ]);
    }

    private function resetPassword(
        string $actor,
        string $token,
        string $password = 'new-password-1',
        string $phone = '0500007777',
    ): TestResponse {
        return $this->postJson('/api/v1/auth/password/reset', [
            'phone' => $phone, 'actor_type' => $actor, 'verification_token' => $token, 'password' => $password,
        ]);
    }

    private function user(string $actor = 'customer', string $phone = self::PHONE): User
    {
        return User::query()->create([
            'actor_type' => $actor, 'phone' => $phone, 'status' => 'active', 'password' => 'old-password-1',
        ]);
    }
}
