<?php

declare(strict_types=1);

/**
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

namespace Erikwang2013\Encryptable\Tests;

use Erikwang2013\Encryptable\Encryptable;
use Erikwang2013\Encryptable\Encryption;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;

final class EncryptableCastTest extends TestCase
{
    private Encryptable $cast;

    protected function setUp(): void
    {
        Encryption::setFallbackConfig(new KeyRingTestConfig(str_repeat('k', 32), [], 'aes-256-gcm'));
        $this->cast = new Encryptable;
    }

    private function modelWithEmailCast(): Model
    {
        return new class extends Model {
            protected $guarded = [];

            protected $casts = ['email' => Encryptable::class];
        };
    }

    protected function tearDown(): void
    {
        Encryption::setFallbackConfig(null);
        parent::tearDown();
    }

    public function test_get_decrypts_stored_value(): void
    {
        $payload = $this->cast->set(new \stdClass, 'email', 'user@example.com', []);

        self::assertSame('user@example.com', $this->cast->get(new \stdClass, 'email', $payload, []));
    }

    public function test_set_encrypts_value(): void
    {
        $payload = $this->cast->set(new \stdClass, 'email', 'secret', []);

        self::assertIsString($payload);
        self::assertTrue(Encryption::isEncrypted($payload));
        self::assertSame('secret', Encryption::php()->decrypt($payload));
    }

    public function test_get_null_returns_null(): void
    {
        self::assertNull($this->cast->get(new \stdClass, 'email', null, []));
    }

    public function test_set_null_returns_null(): void
    {
        self::assertNull($this->cast->set(new \stdClass, 'email', null, []));
    }

    public function test_roundtrip_preserves_scalar_types(): void
    {
        foreach ([42, 3.14, true, 'str'] as $value) {
            $payload = $this->cast->set(new \stdClass, 'attr', $value, []);
            self::assertSame($value, $this->cast->get(new \stdClass, 'attr', $payload, []));
        }
    }

    public function test_set_reuses_existing_ciphertext_for_same_value(): void
    {
        $existing = $this->cast->set(new \stdClass, 'email', 'same@example.com', []);

        $again = $this->cast->set(new \stdClass, 'email', 'same@example.com', ['email' => $existing]);

        self::assertSame($existing, $again);
    }

    public function test_set_reuses_ciphertext_for_unchanged_full_precision_float(): void
    {
        $value = 0.1 + 0.2;
        $existing = $this->cast->set(new \stdClass, 'amount', $value, []);

        $again = $this->cast->set(new \stdClass, 'amount', $value, ['amount' => $existing]);

        self::assertSame($existing, $again);
        self::assertSame($value, $this->cast->get(new \stdClass, 'amount', $existing, []));
    }

    public function test_set_reencrypts_when_value_changes(): void
    {
        $existing = $this->cast->set(new \stdClass, 'email', 'old@example.com', []);

        $updated = $this->cast->set(new \stdClass, 'email', 'new@example.com', ['email' => $existing]);

        self::assertNotSame($existing, $updated);
        self::assertSame('new@example.com', $this->cast->get(new \stdClass, 'email', $updated, []));
    }

    public function test_set_does_not_reuse_plaintext_attribute(): void
    {
        $payload = $this->cast->set(new \stdClass, 'email', 'plain@example.com', ['email' => 'plain@example.com']);

        self::assertNotSame('plain@example.com', $payload);
        self::assertTrue(Encryption::isEncrypted($payload));
    }

    public function test_set_does_not_reuse_undecryptable_lookalike(): void
    {
        $lookalike = base64_encode("\x02" . str_repeat("\x00", 60));

        $payload = $this->cast->set(new \stdClass, 'email', 'value', ['email' => $lookalike]);

        self::assertNotSame($lookalike, $payload);
        self::assertSame('value', Encryption::php()->decrypt($payload));
    }

    public function test_eloquent_model_same_value_is_not_dirty(): void
    {
        $model = $this->modelWithEmailCast();
        $payload = Encryption::php()->encrypt('user@example.com');
        self::assertIsString($payload);
        $model->setRawAttributes(['email' => $payload]);
        $model->syncOriginal();

        $model->email = 'user@example.com';

        self::assertFalse($model->isDirty());
        self::assertSame($payload, $model->getAttributes()['email']);
    }

    public function test_eloquent_model_revert_to_original_ciphertext_is_not_dirty(): void
    {
        $model = $this->modelWithEmailCast();
        $payload = Encryption::php()->encrypt('user@example.com');
        self::assertIsString($payload);
        $model->setRawAttributes(['email' => $payload]);
        $model->syncOriginal();

        $model->email = 'changed@example.com';
        self::assertTrue($model->isDirty('email'));

        $model->email = 'user@example.com';
        self::assertFalse($model->isDirty('email'));
        self::assertSame($payload, $model->getAttributes()['email']);
    }
}
