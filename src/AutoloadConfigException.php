<?php

declare(strict_types=1);

namespace Trysac\ComposerAutoloadAnalyzer;

/**
 * Thrown when the composer.json autoload configuration is invalid or unreadable.
 */
class AutoloadConfigException extends \InvalidArgumentException
{
    /** Error code used when composer.json contains invalid JSON. */
    public const CODE_INVALID_JSON = 'invalid-json';

    /** Error code used when the project root is not a directory. */
    public const CODE_PROJECT_ROOT_NOT_DIR = 'project-root-not-dir';

    /** Error code used when composer.json cannot be read. */
    public const CODE_COMPOSER_JSON_NOT_READABLE = 'composer-json-not-readable';

    /** Error code used when composer.json is larger than the allowed size. */
    public const CODE_COMPOSER_JSON_TOO_LARGE = 'composer-json-too-large';

    /** Machine-readable code describing the configuration error. */
    public readonly string $errorCode;

    /**
     * Creates an exception with a message and a machine-readable error code.
     */
    public function __construct(string $message, string $errorCode = self::CODE_INVALID_JSON, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->errorCode = $errorCode;
    }

    /**
     * Returns the machine-readable code describing the configuration error.
     */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
}
