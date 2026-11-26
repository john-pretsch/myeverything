<?php

namespace App\Services\Interest;

/** Embeddings are stored as little-endian float32 blobs and compared by dot product (they are unit length). */
class VectorMath
{
    /** @param list<float> $vector */
    public static function pack(array $vector): string
    {
        return pack('g*', ...$vector);
    }

    /** @return list<float> */
    public static function unpack(string $blob): array
    {
        return array_values(unpack('g*', $blob));
    }

    /** @param list<float> $vector @return list<float> */
    public static function normalize(array $vector): array
    {
        $length = sqrt(array_sum(array_map(fn ($x) => $x * $x, $vector)));

        return $length > 0 ? array_map(fn ($x) => $x / $length, $vector) : $vector;
    }

    /**
     * Unit-length mean of the given vectors, or null when there are none.
     *
     * @param  list<list<float>>  $vectors
     * @return list<float>|null
     */
    public static function centroid(array $vectors): ?array
    {
        if ($vectors === []) {
            return null;
        }

        $sum = array_fill(0, count($vectors[0]), 0.0);
        foreach ($vectors as $vector) {
            foreach ($vector as $i => $x) {
                $sum[$i] += $x;
            }
        }

        return self::normalize($sum);
    }

    /** @param list<float> $a @param list<float> $b */
    public static function dot(array $a, array $b): float
    {
        $total = 0.0;
        foreach ($a as $i => $x) {
            $total += $x * $b[$i];
        }

        return $total;
    }
}
