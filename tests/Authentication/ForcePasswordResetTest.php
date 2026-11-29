<?php

declare(strict_types=1);

/**
 * This file is part of CodeIgniter Shield.
 *
 * (c) CodeIgniter Foundation <admin@codeigniter.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace CodeIgniter\Shield\Tests\Authentication;

use CodeIgniter\Shield\Models\UserIdentityModel;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Shield\Tests\TestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;

/**
 * @internal
 */
final class ForcePasswordResetTest extends TestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;
    use AuthenticationTesting;

    protected $refresh = true;
    protected $namespace;
    private string $routeFilter = 'force-reset';

    protected function setUp(): void
    {
        parent::setUp();

        // Load our Auth routes in the collection
        $routeCollection = service('routes');
        auth()->routes($routeCollection);

        $routeCollection->get('profile', static function (): void {
            echo 'Profile';
        }, ['filter' => $this->routeFilter]);

        Services::injectMock('routes', $routeCollection);
    }

    public function testUserRequiresPasswordReset(): void
    {
        $user = fake(UserModel::class);
        $user->createEmailIdentity(['email' => 'foo@example.com', 'password' => 'secret123']);

        $identity = model(UserIdentityModel::class);
        $identity->set('force_reset', 1);
        $identity->where('user_id', $user->id);
        $identity->update();

        $this->assertTrue($user->requiresPasswordReset());
    }

    public function testUserWithoutEmailPasswordIdentityDoesNotRequirePasswordReset(): void
    {
        $user = fake(UserModel::class);

        $this->assertFalse($user->requiresPasswordReset());
    }

    public function testForceResetFilterAllowsUserWithoutEmailPasswordIdentity(): void
    {
        $users = model(UserModel::class);
        $users->insert(['username' => 'resetless-user', 'active' => true]);

        $user = $users->findById($users->getInsertID());
        $this->assertNotNull($user);

        $result = $this->actingAs($user)->get('profile');

        $result->assertStatus(200);
        $result->assertSee('Profile');
    }

    public function testForcePasswordResetOnUser(): void
    {
        $user = fake(UserModel::class);
        $user->createEmailIdentity(['email' => 'foo@example.com', 'password' => 'secret123']);
        $user->forcePasswordReset();

        $this->assertTrue($user->requiresPasswordReset());
    }

    public function testUndoForcePasswordResetOnUser(): void
    {
        $user = fake(UserModel::class);
        $user->createEmailIdentity(['email' => 'foo@example.com', 'password' => 'secret123']);
        $user->forcePasswordReset();
        $user->undoForcePasswordReset();

        $this->assertFalse($user->requiresPasswordReset());
    }

    public function testRequiresPasswordResetRedirect(): void
    {
        $user = fake(UserModel::class);
        $user->createEmailIdentity(['email' => 'foo@example.com', 'password' => 'secret123']);
        $user->forcePasswordReset();

        $result = $this->actingAs($user)->get('profile');

        // This should redirect to the stated url in Auth redirects
        $result->assertStatus(302);
        $result->assertRedirectTo(config('Auth')->forcePasswordResetRedirect());
    }

    public function testForceGlobalPasswordReset(): void
    {
        $users = [];

        for ($i = 0; $i < 3; $i++) {
            $user = fake(UserModel::class);
            $user->createEmailIdentity([
                'email' => 'foo' . $i . '@example.com', 'password' => $i . 'secret123',
            ]);

            $users[$i] = $user;
        }

        $identities = model(UserIdentityModel::class);
        $identities->forceGlobalPasswordReset();

        for ($i = 0; $i < 3; $i++) {
            $this->assertTrue($users[$i]->requiresPasswordReset());
        }
    }
}
