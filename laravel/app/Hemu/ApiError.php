<?php

namespace App\Hemu;

// API xatosi: Node'dagi ApiError bilan bir xil — { error: { code, message, details } }
class ApiError extends \RuntimeException
{
    public function __construct(public int $status, public string $key, public $details = null)
    {
        parent::__construct($key);
    }

    public static function fail(int $status, string $key, $details = null): never
    {
        throw new self($status, $key, $details);
    }

    public static function notFound(): never
    {
        throw new self(404, 'err.not_found');
    }

    public static function forbidden(): never
    {
        throw new self(403, 'err.forbidden');
    }

    public static function invalid(string $field, string $reason = 'invalid'): never
    {
        throw new self(422, 'err.validation', [$field => $reason]);
    }
}
