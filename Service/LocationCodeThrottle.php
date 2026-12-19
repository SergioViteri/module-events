<?php
/**
 * Caps wrong store-code attempts on the attendance screens (event QR and
 * member-card QR), per client IP. Nginx takes the real IP from Cloudflare, so
 * REMOTE_ADDR is the visitor's and not the proxy's.
 *
 * After MAX_FAILURES wrong codes the IP is locked out for LOCK_SECONDS since
 * its last failure; a right code clears the counter.
 */

namespace Zaca\Events\Service;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;

class LocationCodeThrottle
{
    public const MAX_FAILURES = 5;
    public const LOCK_SECONDS = 900;

    private const CACHE_PREFIX = 'zaca_events_location_code_fail_';

    private CacheInterface $cache;
    private RemoteAddress $remoteAddress;

    public function __construct(CacheInterface $cache, RemoteAddress $remoteAddress)
    {
        $this->cache = $cache;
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
        return self::CACHE_PREFIX . sha1((string) $this->remoteAddress->getRemoteAddress());
    }
}
