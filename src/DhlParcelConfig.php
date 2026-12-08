<?php

declare(strict_types=1);

namespace Beziworld\DhlParcel;

use Beziworld\DhlParcel\Data\Address;
use Beziworld\DhlParcel\Exceptions\InvalidConfiguration;
use Beziworld\DhlParcel\Support\RetryPolicy;

/**
 * Validated, immutable view of the "dhl-parcel" configuration file.
 */
final readonly class DhlParcelConfig
{
    public const string NAMESPACE_PRODUCTION = 'https://dhl24.com.pl/webapi2/provider/service.html?ws=1';

    public const string NAMESPACE_SANDBOX = 'https://sandbox.dhl24.com.pl/webapi2/provider/service.html?ws=1';

    public function __construct(
        public string $username,
        #[\SensitiveParameter]
        public string $password,
        public ?string $accountNumber = null,
        public bool $sandbox = false,
        public int $timeout = 30,
        public string $labelType = 'BLP',
        public ?Address $shipper = null,
        public int $retryAttempts = 3,
        public int $retrySleep = 200,
        public ?string $logChannel = null,
    ) {}

    /**
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        $string = static fn(array $source, string $key): ?string => is_scalar($source[$key] ?? null) && trim((string) $source[$key]) !== '' ? trim((string) $source[$key]) : null;
        $shipper = is_array($config['shipper'] ?? null) ? $config['shipper'] : [];
        $shipperName = $string($shipper, 'name');
        $shipperPostalCode = $string($shipper, 'postal_code');

        return new self(
            username: $string($config, 'username') ?? throw InvalidConfiguration::missing('username', 'DHL_PARCEL_USERNAME'),
            password: is_scalar($config['password'] ?? null) && (string) $config['password'] !== '' ? (string) $config['password'] : throw InvalidConfiguration::missing('password', 'DHL_PARCEL_PASSWORD'),
            accountNumber: $string($config, 'account_number'),
            sandbox: filter_var($config['sandbox'] ?? false, FILTER_VALIDATE_BOOL),
            timeout: is_numeric($config['timeout'] ?? null) && (int) $config['timeout'] > 0 ? (int) $config['timeout'] : 30,
            labelType: $string($config, 'label_type') ?? 'BLP',
            shipper: $shipperName !== null && $shipperPostalCode !== null
                ? new Address(
                    name: $shipperName,
                    postalCode: $shipperPostalCode,
                    city: $string($shipper, 'city') ?? '',
                    street: $string($shipper, 'street') ?? '',
                    houseNumber: $string($shipper, 'house_number') ?? '',
                    apartmentNumber: $string($shipper, 'apartment_number'),
                    contactPerson: $string($shipper, 'contact_person'),
                    contactPhone: $string($shipper, 'contact_phone'),
                    contactEmail: $string($shipper, 'contact_email'),
                )
                : null,
            retryAttempts: self::positiveInt(data_get($config, 'retry.attempts'), 3),
            retrySleep: self::positiveInt(data_get($config, 'retry.sleep'), 200),
            logChannel: is_string($channel = data_get($config, 'log.channel')) && trim($channel) !== '' ? trim($channel) : null,
        );
    }

    public function namespace(): string
    {
        return $this->sandbox ? self::NAMESPACE_SANDBOX : self::NAMESPACE_PRODUCTION;
    }

    public function endpoint(): string
    {
        return $this->namespace();
    }

    public function retryPolicy(): RetryPolicy
    {
        return new RetryPolicy($this->retryAttempts, $this->retrySleep);
    }

    private static function positiveInt(mixed $value, int $default): int
    {
        return is_numeric($value) && (int) $value >= 1 ? (int) $value : $default;
    }
}
