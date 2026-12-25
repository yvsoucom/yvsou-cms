<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Contracts\Plugins\PluginProcessBackend;
use App\Data\Plugins\VerifiedPluginProcess;
use App\Services\PluginSupervisorManager;
use RuntimeException;
use Tests\TestCase;

final class PluginSupervisorManagerTest extends TestCase
{
    public function test_process_can_register_with_one_time_ed25519_challenge(): void
    {
        $backend = new FakePluginProcessBackend();
        $backend->add($this->process('instance-a', 'eduplugin', 'pid-100-start-1', ['shortcodes.render']));
        $manager = new PluginSupervisorManager();
        self::assertSame(1, $manager->reconcile($backend));

        $challenge = $manager->issueRegistrationChallenge('instance-a');
        $pair = sodium_crypto_sign_keypair();
        $secret = sodium_crypto_sign_secretkey($pair);
        $public = sodium_crypto_sign_publickey($pair);
        $signature = sodium_crypto_sign_detached(
            $this->transcript('instance-a', 'eduplugin', 'pid-100-start-1', $challenge),
            $secret,
        );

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

        $this->expectException(RuntimeException::class);
        $manager->acceptRegistrationProof(
            'instance-a',
            $challenge['challenge_id'],
            $challenge['challenge'],
            $this->encode($public),
            $this->encode($signature),
        );
    }

    public function test_plugin_restart_invalidates_only_that_instances_registration(): void
    {
        $backend = new FakePluginProcessBackend();
        $backend->add($this->process('instance-a', 'eduplugin', 'generation-1'));
        $backend->add($this->process('instance-b', 'moneyplugin', 'generation-1'));
        $manager = new PluginSupervisorManager();
        $manager->reconcile($backend);
        $keyId = $this->register($manager, 'instance-a', 'eduplugin', 'generation-1');

        $backend->add($this->process('instance-a', 'eduplugin', 'generation-2'));
        $manager->reconcile($backend);

        self::assertFalse($manager->isRegistered('instance-a', 'generation-1', $keyId));
        self::assertFalse($manager->isRegistered('instance-a', 'generation-2', $keyId));
        self::assertSame('running', $manager->instance('instance-a')['state']);
        self::assertSame('running', $manager->instance('instance-b')['state']);
    }

    public function test_new_core_manager_starts_empty_and_requires_backend_rediscovery(): void
    {
        $backend = new FakePluginProcessBackend();
        $backend->add($this->process('instance-a', 'eduplugin', 'generation-1'));
        $first = new PluginSupervisorManager();
        $first->reconcile($backend);
        $keyId = $this->register($first, 'instance-a', 'eduplugin', 'generation-1');

        $restarted = new PluginSupervisorManager();
        self::assertNull($restarted->instance('instance-a'));
        $restarted->reconcile($backend);
        self::assertFalse($restarted->isRegistered('instance-a', 'generation-1', $keyId));
        $challenge = $restarted->issueRegistrationChallenge('instance-a');
        self::assertNotSame('', $challenge['challenge_id']);
        self::assertSame('challenged', $restarted->instance('instance-a')['state']);
    }

    public function test_unknown_instance_and_invalid_lifetime_are_rejected(): void
    {
        $backend = new FakePluginProcessBackend();
        $manager = new PluginSupervisorManager();
        $manager->reconcile($backend);

        try {
            $manager->issueRegistrationChallenge('missing');
            self::fail('Unknown instances must not receive challenges.');
        } catch (RuntimeException) {
            self::assertTrue(true);
        }

        $backend->add($this->process('instance-a', 'eduplugin', 'generation-1'));
        $manager->reconcile($backend);
        $this->expectException(RuntimeException::class);
        $manager->issueRegistrationChallenge('instance-a', 301);
    }

    public function test_local_and_remote_processes_use_the_same_isolated_identity_contract(): void
    {
        $backend = new FakePluginProcessBackend();
        $backend->add($this->process('local-a', 'eduplugin', 'local-generation', [], 'local'));
        $backend->add($this->process('remote-a', 'moneyplugin', 'remote-generation', [], 'remote'));
        $manager = new PluginSupervisorManager();

        self::assertSame(2, $manager->reconcile($backend));
        self::assertSame('local', $manager->instance('local-a')['deployment_type']);
        self::assertSame('remote', $manager->instance('remote-a')['deployment_type']);
        self::assertSame('running', $manager->instance('local-a')['state']);
        self::assertSame('running', $manager->instance('remote-a')['state']);
    }

    public function test_lifecycle_start_and_stop_are_delegated_to_backend(): void
    {
        $backend = new FakePluginProcessBackend();
        $backend->add($this->process('instance-a', 'eduplugin', 'generation-1'));
        $manager = new PluginSupervisorManager();

        $started = $manager->startInstance($backend, 'instance-a');
        self::assertSame('running', $started['state']);
        self::assertSame('instance-a', $manager->instance('instance-a')['instance_id']);

        $manager->stopInstance($backend, 'instance-a');
        self::assertNull($manager->instance('instance-a'));
        self::assertSame([], iterator_to_array((function () use ($backend) {
            yield from $backend->discover();
        })()));
    }

    private function process(
        string $id,
        string $plugin,
        string $generation,
        array $scopes = [],
        string $deployment = 'local',
    ): VerifiedPluginProcess {
        return new VerifiedPluginProcess($id, $plugin, $generation, $deployment, $scopes);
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

/** Test-only backend; production adapters must independently attest processes. */
final class FakePluginProcessBackend implements PluginProcessBackend
{
    /** @var array<string, VerifiedPluginProcess> */
    private array $processes = [];

    public function add(VerifiedPluginProcess $process): void
    {
        $this->processes[$process->instanceId] = $process;
    }

    public function start(string $instanceId): VerifiedPluginProcess
    {
        return $this->processes[$instanceId] ?? throw new RuntimeException('Unknown test process.');
    }

    public function discover(): iterable
    {
        return array_values($this->processes);
    }

    public function stop(string $instanceId): void
    {
        unset($this->processes[$instanceId]);
    }
}
