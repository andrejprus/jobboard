<?php

namespace Tests\Unit\Cabinets;

use App\Support\Audit\MetaSanitizer;
use PHPUnit\Framework\TestCase;

class MetaSanitizerTest extends TestCase
{
    public function test_it_strips_secret_looking_keys_at_any_depth(): void
    {
        $meta = [
            'reason' => 'spam',
            'password' => 'x',
            'current_password' => 'x',
            'password_confirmation' => 'x',
            'api_token' => 'x',
            'Remember-Token' => 'x',
            'client_secret' => 'x',
            'stripe_key' => 'x',
            'X-Api-Key' => 'x',
            'Authorization' => 'Bearer x',
            'Set-Cookie' => 'x',
            'two_factor_secret' => 'x',
            'two_factor_recovery_codes' => 'x',
            'nested' => ['ok' => 1, 'access_token' => 'x', 'deeper' => ['Password' => 'x', 'kept' => true]],
            0 => 'list item',
        ];

        $this->assertSame([
            'reason' => 'spam',
            'nested' => ['ok' => 1, 'deeper' => ['kept' => true]],
            0 => 'list item',
        ], MetaSanitizer::clean($meta));
    }

    public function test_it_keeps_harmless_keys_untouched(): void
    {
        $meta = ['email' => 'a@example.com', 'keyword' => 'php', 'level' => 'owner', 'before' => ['name' => 'A'], 'after' => ['name' => 'B']];

        $this->assertSame($meta, MetaSanitizer::clean($meta));
        $this->assertSame([], MetaSanitizer::clean([]));
    }
}
