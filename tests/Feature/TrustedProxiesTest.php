<?php

namespace Tests\Feature;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Rate limits are per IP, so the IP must be the real client's. Behind nginx and a reverse proxy the client's own
 * X-Forwarded-For header is the first entry; only the proxies in front of the app may be believed.
 */
class TrustedProxiesTest extends TestCase
{
    private function clientIp(array|string $proxies, string $remoteAddr, string $forwardedFor): string
    {
        config(['trustedproxy.proxies' => $proxies]);
        TrustProxies::flushState();
        Route::get('/__client-ip', fn (Request $request) => $request->ip());

        return $this->withServerVariables(['REMOTE_ADDR' => $remoteAddr])
            ->get('/__client-ip', ['X-Forwarded-For' => $forwardedFor])
            ->getContent();
    }

    public function test_with_private_ranges_trusted_the_real_client_ip_is_used(): void
    {
        $proxies = ['127.0.0.1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16'];

        // client -> proxy manager (192.168.1.5) -> nginx container (172.18.0.3) -> app
        $this->assertSame('198.51.100.7', $this->clientIp($proxies, '172.18.0.3', '198.51.100.7, 192.168.1.5'));
    }

    public function test_a_forged_forwarded_for_header_cannot_choose_the_ip(): void
    {
        $proxies = ['127.0.0.1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16'];

        $this->assertSame('198.51.100.7', $this->clientIp($proxies, '172.18.0.3', '1.2.3.4, 198.51.100.7, 192.168.1.5'));
    }

    public function test_a_wildcard_trusts_only_the_nearest_proxy(): void
    {
        // The reason the workflow does not set TRUSTED_PROXIES=*: "*" trusts only the caller (the nginx container), so
        // behind the proxy manager every visitor gets its IP and they all share one per-IP rate limit.
        $this->assertSame('192.168.1.5', $this->clientIp('*', '172.18.0.3', '1.2.3.4, 198.51.100.7, 192.168.1.5'));
    }
}
