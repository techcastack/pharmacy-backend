<?php

namespace Tests\Feature;

use App\Helpers\HasUploader;
use App\Http\Controllers\Api\Auth\AcnooForgotPasswordController;
use App\Http\Middleware\BusinessApiMiddleware;
use App\Models\Business;
use App\Models\Party;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SecurityAuditTest extends TestCase
{
    private function bootstrapMinimalSchema(): void
    {
        if (! Schema::hasTable('businesses')) {
            Schema::create('businesses', function (Blueprint $table) {
                $table->id();
                $table->string('companyName')->nullable();
                $table->string('will_expire')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id')->nullable();
                $table->string('name');
                $table->string('email')->unique();
                $table->string('role')->default('shop-owner');
                $table->string('password');
                $table->string('remember_token')->nullable();
                $table->timestamp('email_verified_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('parties')) {
            Schema::create('parties', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->string('name');
                $table->string('type')->default('Retailer');
                $table->decimal('due', 12, 2)->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('gateways')) {
            Schema::create('gateways', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('namespace')->nullable();
                $table->string('mode')->nullable();
                $table->json('data')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('plans')) {
            Schema::create('plans', function (Blueprint $table) {
                $table->id();
                $table->string('subscriptionName');
                $table->decimal('subscriptionPrice', 10, 2)->default(100);
                $table->decimal('offerPrice', 10, 2)->nullable();
                $table->integer('duration')->default(30);
                $table->timestamps();
            });
        }
    }

    public function test_public_maintenance_routes_require_authentication(): void
    {
        foreach (['/reset', '/publish', '/update', '/cache-clear'] as $uri) {
            $res = $this->get($uri);
            $this->assertContains($res->getStatusCode(), [302, 401, 403], "Route {$uri} must not be publicly accessible.");
        }
    }

    public function test_legacy_password_reset_rejects_missing_or_invalid_code(): void
    {
        $this->bootstrapMinimalSchema();

        $user = User::create([
            'name' => 'Victim',
            'email' => 'victim@example.com',
            'role' => 'shop-owner',
            'password' => Hash::make('oldpass123'),
            'remember_token' => '654321',
            'email_verified_at' => now()->addMinutes(15),
        ]);

        $controller = new AcnooForgotPasswordController();

        // Missing code must fail validation
        try {
            $req = Request::create('/api/v1/password-reset', 'POST', [
                'email' => 'victim@example.com',
                'password' => 'hacked123',
            ]);
            $controller->resetPassword($req);
            $this->fail('Expected validation exception for missing reset code.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('code', $e->errors());
        }

        // Wrong code must return 422 and keep old password
        $reqWrong = Request::create('/api/v1/password-reset', 'POST', [
            'email' => 'victim@example.com',
            'code' => 111111,
            'password' => 'hacked123',
        ]);
        $resWrong = $controller->resetPassword($reqWrong);
        $this->assertSame(422, $resWrong->getStatusCode());
        $this->assertTrue(Hash::check('oldpass123', $user->fresh()->password));

        // Valid code resets password and clears token
        $reqOk = Request::create('/api/v1/password-reset', 'POST', [
            'email' => 'victim@example.com',
            'code' => 654321,
            'password' => 'newpass123',
        ]);
        $resOk = $controller->resetPassword($reqOk);
        $this->assertSame(200, $resOk->getStatusCode());
        $this->assertTrue(Hash::check('newpass123', $user->fresh()->password));
        $this->assertNull($user->fresh()->remember_token);
    }

    public function test_unverified_payment_success_and_sslcommerz_are_rejected(): void
    {
        $this->bootstrapMinimalSchema();

        $res = $this->get('/payment/success');
        $res->assertRedirect(route('order.status', ['status' => 'failed']));

        $sslRes = $this->post('/ssl-commerz/payment/success', [
            'value_a' => 1,
            'value_b' => 1,
            'value_c' => 1,
        ]);
        $sslRes->assertRedirect(route('order.status', ['status' => 'failed']));
    }

    public function test_expired_subscription_blocks_operational_routes_but_allows_billing(): void
    {
        $this->bootstrapMinimalSchema();

        $biz = Business::create([
            'companyName' => 'Expired Store',
            'will_expire' => now()->subDays(2)->toDateString(),
        ]);

        $user = User::create([
            'business_id' => $biz->id,
            'name' => 'Owner',
            'email' => 'expired@example.com',
            'role' => 'shop-owner',
            'password' => Hash::make('secret123'),
        ]);

        $mw = new BusinessApiMiddleware();

        // Operational endpoint -> 402
        $opReq = Request::create('/api/spa/business/sales', 'POST');
        $opReq->setUserResolver(fn () => $user);
        $opRes = $mw->handle($opReq, fn () => response()->json(['ok' => true]));
        $this->assertSame(402, $opRes->getStatusCode());

        // Subscription renewal endpoint -> 200
        $billReq = Request::create('/api/spa/business/subscriptions', 'GET');
        $billReq->setUserResolver(fn () => $user);
        $billRes = $mw->handle($billReq, fn () => response()->json(['ok' => true]));
        $this->assertSame(200, $billRes->getStatusCode());
    }

    public function test_tenant_scoped_exists_rule_rejects_other_tenants_party(): void
    {
        $this->bootstrapMinimalSchema();

        $bizA = Business::create(['companyName' => 'Store A']);
        $bizB = Business::create(['companyName' => 'Store B']);
        $partyB = Party::create(['business_id' => $bizB->id, 'name' => 'Tenant B Customer']);

        $validator = \Illuminate\Support\Facades\Validator::make(
            ['party_id' => $partyB->id],
            ['party_id' => ['required', \Illuminate\Validation\Rule::exists('parties', 'id')->where('business_id', $bizA->id)]]
        );

        $this->assertTrue($validator->fails());
    }

    public function test_has_uploader_rejects_php_file_upload(): void
    {
        $uploader = new class {
            use HasUploader;

            public function testUpload(Request $request): string
            {
                return $this->upload($request, 'attachment');
            }
        };

        $file = UploadedFile::fake()->create('shell.php', 10, 'text/x-php');
        $req = Request::create('/upload', 'POST', [], [], ['attachment' => $file]);

        $this->expectException(\InvalidArgumentException::class);
        $uploader->testUpload($req);
    }

    public function test_runtime_config_keys_are_registered(): void
    {
        $this->assertIsInt(config('app.cache_lifetime'));
        $this->assertIsInt(config('app.otp_visibility_time'));
        $this->assertIsBool(config('app.queue_mail'));
        $this->assertIsBool(config('app.demo_mode'));
        $this->assertIsBool(config('app.message_enabled'));
    }
}
