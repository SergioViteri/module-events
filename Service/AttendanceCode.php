<?php
/**
 * Secret code that travels in the attendance QR of a registration.
 *
 * The registration id is sequential, so on its own it let anyone walk the ids
 * and read the customer's name, event and store. The QR link (and the QR
 * image link in emails) now carries this code as well, and the attendance and
 * QR controllers refuse to load anything unless it matches.
 *
 * The code is an HMAC of the registration id keyed with the install's crypt
 * key: unguessable, stable for the life of the registration and with nothing
 * to store, so it cannot be wiped by a stale model being saved over it.
 */

namespace Zaca\Events\Service;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Config\ConfigOptionsListConstants;

class AttendanceCode
{
    private const CODE_LENGTH = 32;

    private DeploymentConfig $deploymentConfig;

    public function __construct(DeploymentConfig $deploymentConfig)
    {
        $this->deploymentConfig = $deploymentConfig;
    }

    public function forRegistrationId(int $registrationId): string
    {
        return substr(
            hash_hmac('sha256', 'zaca_events_attendance|' . $registrationId, $this->getKey()),
            0,
            self::CODE_LENGTH
        );
    }

    public function isValid(int $registrationId, string $code): bool
    {
        if ($registrationId <= 0 || $code === '') {
            return false;
        }
        return hash_equals($this->forRegistrationId($registrationId), strtolower($code));
    }

    /**
     * First crypt key of the install. A key rotation appends new keys, so the
     * first one keeps already issued QRs valid.
     */
    private function getKey(): string
    {
        $keys = preg_split('/\s+/s', trim((string) $this->deploymentConfig->get(
            ConfigOptionsListConstants::CONFIG_PATH_CRYPT_KEY
        )));
        $key = (string) ($keys[0] ?? '');
        if ($key === '') {
            throw new \RuntimeException('Crypt key is not configured.');
        }
        return $key;
    }
}
