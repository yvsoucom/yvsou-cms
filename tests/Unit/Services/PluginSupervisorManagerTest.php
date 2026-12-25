<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\PluginSupervisorManager;
use RuntimeException;
use Tests\TestCase;

final class PluginSupervisorManagerTest extends TestCase
{
    public function test_process_can_register_with_one_time_ed25519_challenge(): void
    {
        $manager = new PluginSupervisorManager();
        $manager->observeVerifiedInstance('instance-a', 'eduplugin', 'pid-100-start-1', ['shortcodes.render']);
        $challenge = $manager->issueRegistrationChallenge('instance-a');
        $pair = sodium_crypto_sign_keypair();
        $secret = sodium_crypto_sign_secretkey($pair);
        $public = sodium_crypto_sign_publickey($pair);
        $transcript = $this->transcript('instance-a', 'eduplugin', 'pid-100-start-1', $challenge);
        $signature = sodium_crypto_sign_detached($transcript, $secret);

        $result = $manager->acceptRegistrationProof(
            'instance-a',
            $challenge['challenge_id'],
            $challenge['challenge'],
            $this->encode($public),
            $this->encode($signature),
        );

        self::assertSame('registered', $result['state']);
        self::assertSame('eduplugin', $result['plugin']);
        self::assertSame(['shortcodes.render'], $result['scopes']);
        self::assertTrue($manager->isRegistered('instance-a', 'pid-100-start-1', $result['key_id']));

        try {
            $manager->acceptRegistrationProof(
                'instance-a',
                $challenge['challenge_id'],
                $challenge['challenge'],
                $this->encode($public),
                $this->encode($signature),
            );
            self::fail('A registration challenge must be single-use.');
        } catch (RuntimeException) {
            self::assertTrue(true);
        }
    }

    public function test_plugin_restart_invalidates_only_that_instances_registration(): void
    {
        $manager = new PluginSupervisorManager();
        $manager->observeVerifiedInstance('instance-a', 'eduplugin', 'generation-1');
        $manager->observeVerifiedInstance('instance-b', 'moneyplugin', 'generation-1');
        $keyId = $this->register($manager, 'instance-a', 'eduplugin', 'generation-1');

        $manager->observeVerifiedInstance('instance-a', 'eduplugin', 'generation-2');

        self::assertFalse($manager->isRegistered('instance-a', 'generation-1', $keyId));
        self::assertFalse($manager->isRegistered('instance-a', 'generation-2', $keyId));
        self::assertSame('running', $manager->instance('instance-a')['state']);
        self::assertSame('running', $manager->instance('instance-b')['state']);
    }

    public function test_new_core_manager_starts_empty_and_requires_process_rediscovery(): void
    {
        $first = new PluginSupervisorManager();
        $first->observeVerifiedInstance('instance-a', 'eduplugin', 'generation-1');
        $keyId = $this->register($first, 'instance-a', 'eduplugin', 'generation-1');

        // A new Core lifecycle owner has no inherited runtime registration.
        $restarted = new PluginSupervisorManager();
        self::assertNull($restarted->instance('instance-a'));

        // The trusted process backend must rediscover the process before a
        // fresh challenge can be issued.
        $restarted->observeVerifiedInstance('instance-a', 'eduplugin', 'generation-1');
        self::assertFalse($restarted->isRegistered('instance-a', 'generation-1', $keyId));
        $challenge = $restarted->issueRegistrationChallenge('instance-a');
        self::assertNotSame('', $challenge['challenge_id']);
        self::assertSame('challenged', $restarted->instance('instance-a')['state']);
    }

    public function test_unknown_instance_and_invalid_lifetime_are_rejected(): void
    {
        $manager = new PluginSupervisorManager();
        try {
            $manager->issueRegistrationChallenge('missing');
            self::fail('Unknown instances must not receive challenges.');
        } catch (RuntimeException) {
            self::assertTrue(true);
        }

        $manager->observeVerifiedInstance('instance-a', 'eduplugin', 'generation-1');
        $this->expectException(RuntimeException::class);
        $manager->issueRegistrationChallenge('instance-a', 301);
    }

    private function register(PluginSupervisorManager $manager, string $id, string $plugin, string $generation): string
    {
        $challenge = $manager->issueRegistrationChallenge($id);
        $pair = sodium_crypto_sign_keypair();
        $secret = sodium_crypto_sign_secretkey($pair);
        $public = sodium_crypto_sign_publickey($pair);
        $signature = sodium_crypto_sign_detached(
            $this->transcript($id, $plugin, $generation, $challenge),
            $secret,
        );
        $result = $manager->acceptRegistrationProof(
            $id,
            $challenge['challenge_id'],
            $challenge['challenge'],
            $this->encode($public),
            $this->encode($signature),
        );
        return $result['key_id'];
    }

    private function transcript(string $id, string $plugin, string $generation, array $challenge): string
    {
        return json_encode([
            'version' => 'yvsou-plugin-registration-v1',
            'instance_id' => $id,
            'plugin' => $plugin,
            'process_generation' => $generation,
            'challenge_id' => $challenge['challenge_id'],
            'challenge' => $challenge['challenge'],
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
