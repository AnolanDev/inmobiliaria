<?php

namespace App\Support\Doctor;

use App\Enums\CheckStatus;

/**
 * One line of app:doctor or of the "Server" page. Its texts never carry the
 * domain, paths of the account, user names or secrets: the output is meant
 * to be pasted in a chat.
 */
final readonly class Check
{
    public function __construct(
        public CheckStatus $status,
        public string $label,
        public ?string $detail = null,
    ) {}

    public static function ok(string $label, ?string $detail = null): self
    {
        return new self(CheckStatus::Ok, $label, $detail);
    }

    public static function warning(string $label, string $detail): self
    {
        return new self(CheckStatus::Warning, $label, $detail);
    }

    public static function failed(string $label, string $detail): self
    {
        return new self(CheckStatus::Failed, $label, $detail);
    }

    public static function unknown(string $label, string $detail): self
    {
        return new self(CheckStatus::Unknown, $label, $detail);
    }

    public static function info(string $label, ?string $detail = null): self
    {
        return new self(CheckStatus::Info, $label, $detail);
    }
}
