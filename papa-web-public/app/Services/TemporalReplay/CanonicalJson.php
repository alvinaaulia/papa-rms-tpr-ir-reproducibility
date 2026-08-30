<?php

namespace App\Services\TemporalReplay;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use JsonException;

class CanonicalJson
{
    /** @throws JsonException */
    public function encode(mixed $value): string
    {
        return json_encode(
            $this->normalize($value),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR
        );
    }

    public function sha256(mixed $value): string
    {
        return hash('sha256', $this->encode($value));
    }

    /**
     * Convert runtime objects and numeric values to the scalar/array shape that
     * will survive a JSON write/read cycle. Artifact hashes must be calculated
     * from this frozen representation.
     */
    public function freezeForArtifact(mixed $value): mixed
    {
        return json_decode($this->encode($value), true, 512, JSON_THROW_ON_ERROR);
    }

    public function encodeArtifact(mixed $value, bool $pretty = false): string
    {
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR;
        if ($pretty) {
            $flags |= JSON_PRETTY_PRINT;
        }

        return json_encode($value, $flags);
    }

    public function money(mixed $value): string
    {
        return (string) BigDecimal::of((string) $value)->toScale(6, RoundingMode::HALF_UP);
    }

    public function normalize(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $child) {
            $value[$key] = $this->normalize($child);
        }

        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return $value;
    }
}
