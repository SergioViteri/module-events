<?php
/**
 * Caps wrong store-code attempts on the attendance screens (event QR and
 * member-card QR), per client IP. Behind Varnish REMOTE_ADDR can be the local
 * proxy for everybody, so the IP comes from CF-Connecting-IP, which Cloudflare
 * always overwrites and the origin only accepts through Cloudflare (same as
 * Zaca\Cookies\Model\CustomerIp).
 *
 * After MAX_FAILURES wrong codes the IP is locked out for LOCK_SECONDS since
 * its last failure; a right code clears the counter.
 */

namespace Zaca\Events\Service;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;

class LocationCodeThrottle
{
    public const MAX_FAILURES = 5;
    public const LOCK_SECONDS = 900;

    private const CACHE_PREFIX = 'zaca_events_location_code_fail_';

    private CacheInterface $cache;
    private RequestInterface $request;
    private RemoteAddress $remoteAddress;

    public function __construct(CacheInterface $cache, RequestInterface $request, RemoteAddress $remoteAddress)
    {
        $this->cache = $cache;
        $this->request = $request;
        $this->remoteAddress = $remoteAddress;
    }

    public function isLocked(): bool
    {
        return $this->getFailures() >= self::MAX_FAILURES;
    }

    public function registerFailure(): void
    {
        $this->cache->save(
            (string) ($this->getFailures() + 1),
            $this->getCacheKey(),
            [],
            self::LOCK_SECONDS
        );
    }

    public function clear(): void
    {
        $this->cache->remove($this->getCacheKey());
    }

    private function getFailures(): int
    {
        return (int) $this->cache->load($this->getCacheKey());
    }

    private function getCacheKey(): string
    {
        return self::CACHE_PREFIX . sha1($this->getClientIp());
    }

    private function getClientIp(): string
    {
        $ip = trim((string) $this->request->getServer('HTTP_CF_CONNECTING_IP', ''));
        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
        return (string) $this->remoteAddress->getRemoteAddress();
    }
}
