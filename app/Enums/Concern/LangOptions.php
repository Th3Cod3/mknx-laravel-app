<?php

namespace App\Enums\Concern;

trait LangOptions
{
    /** @return list<array{value: string, name: string}> */
    public static function getAsArray(): array
    {
        return array_map(static fn (self $case): array => $case->toArray(), self::cases());
    }

    /** @return array{value: string, name: string} */
    public function toArray(): array
    {
        return [
            'value' => $this->value,
            'name' => $this->label(),
        ];
    }

    abstract public function label(): string;
}
