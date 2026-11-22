<?php

namespace Tests\Unit;

use App\Support\ClientIp;
use PHPUnit\Framework\TestCase;

class ClientIpTest extends TestCase
{
    private const PEER = '10.0.0.7'; // the proxy that actually connected to us

    public function test_zero_hops_ignores_the_header_entirely(): void
    {
        $this->assertSame(self::PEER, ClientIp::resolve(self::PEER, '1.2.3.4', 0));
        $this->assertSame(self::PEER, ClientIp::resolve(self::PEER, '1.2.3.4, 5.6.7.8', 0));
    }

    public function test_one_hop_returns_the_entry_before_the_one_our_proxy_appended(): void
    {
        // Vercel saw client 203.0.113.9; Render appended Vercel's address.
        $this->assertSame('203.0.113.9', ClientIp::resolve(self::PEER, '203.0.113.9, 76.76.21.21', 1));
    }

    public function test_spoofed_entries_on_the_left_are_ignored(): void
    {
        $this->assertSame('203.0.113.9', ClientIp::resolve(self::PEER, '6.6.6.6, 7.7.7.7, 203.0.113.9, 76.76.21.21', 1));
        $this->assertSame('203.0.113.9', ClientIp::resolve(self::PEER, '9.9.9.9,203.0.113.9,76.76.21.21', 1));
    }

    public function test_two_hops(): void
    {
        $this->assertSame('203.0.113.9', ClientIp::resolve(self::PEER, 'x, 203.0.113.9, 76.76.21.21, 10.1.1.1', 2));
    }

    public function test_chain_shorter_than_expected_falls_back_to_the_peer(): void
    {
        $this->assertSame(self::PEER, ClientIp::resolve(self::PEER, '203.0.113.9', 1));
        $this->assertSame(self::PEER, ClientIp::resolve(self::PEER, '203.0.113.9, 76.76.21.21', 2));
    }

    public function test_missing_or_empty_header_falls_back_to_the_peer(): void
    {
        $this->assertSame(self::PEER, ClientIp::resolve(self::PEER, null, 1));
        $this->assertSame(self::PEER, ClientIp::resolve(self::PEER, '', 1));
        $this->assertSame(self::PEER, ClientIp::resolve(self::PEER, '  ,  ', 1));
    }

    public function test_garbage_in_the_selected_slot_falls_back_to_the_peer(): void
    {
        $this->assertSame(self::PEER, ClientIp::resolve(self::PEER, 'not-an-ip, 76.76.21.21', 1));
        $this->assertSame(self::PEER, ClientIp::resolve(self::PEER, "1.2.3.4; DROP TABLE users, 76.76.21.21", 1));
        $this->assertSame(self::PEER, ClientIp::resolve(self::PEER, '999.1.1.1, 76.76.21.21', 1));
    }

    public function test_ipv6_is_supported(): void
    {
        $this->assertSame('2001:db8::1', ClientIp::resolve(self::PEER, '2001:db8::1, 76.76.21.21', 1));
    }

    public function test_negative_hops_behave_like_zero(): void
    {
        $this->assertSame(self::PEER, ClientIp::resolve(self::PEER, '1.2.3.4, 5.6.7.8', -1));
    }
}
