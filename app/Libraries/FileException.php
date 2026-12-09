<?php

namespace App\Libraries;

/**
 * Galat operasi file yang aman ditampilkan ke pengguna.
 * Kode = status HTTP yang sesuai (400, 403, 404, 409, 413, 422, ...).
 */
class FileException extends \RuntimeException
{
    /** @param array<string,mixed> $extra data tambahan untuk balasan JSON (mis. ['virus' => true]) */
    public function __construct(string $message, int $httpCode = 400, private array $extra = [])
    {
        parent::__construct($message, $httpCode);
    }

    /** @return array<string,mixed> */
    public function extra(): array
    {
        return $this->extra;
    }

    public function httpCode(): int
    {
        return $this->getCode() ?: 400;
    }
}
