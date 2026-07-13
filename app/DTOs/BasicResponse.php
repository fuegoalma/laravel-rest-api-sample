<?php

namespace App\DTOs;

readonly class BasicResponse
{
    private function __construct(
        public bool $success,
        public mixed $data,
        public int $code,
    ) {
    }

    public static function success(mixed $data = null, int $code = 200): self
    {
        return new self(true, $data, $code);
    }

    public static function error(string $message, array $error = [], int $code = 422): self
    {
        return new self(false, [
            'message' => $message,
            'error' => $error,
        ], $code);
    }

    public function toArray(): array
    {
        return [
            'success' => $this->success,
            'data' => $this->data,
            'code' => $this->code,
        ];
    }
}
