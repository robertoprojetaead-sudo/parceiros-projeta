<?php

namespace App\Services\Billing;

/**
 * Aritmética monetária sem float.
 *
 * - Centavos (int): valores de boleto, sempre inteiros.
 * - Frações (int): 1/10000 de real (4 casas), usadas para a parte de cada aluno
 *   em cada cobrança (coluna charge_enrollment.amount decimal(12,4)).
 *   1 centavo = 100 frações.
 */
final class Money
{
    public const FRACTIONS_PER_CENT = 100;

    /** "2.500,00" | "2500.00" | 2500 → 250000 centavos. */
    public static function toCents(string|int|float $reais): int
    {
        if (is_int($reais)) {
            return $reais * 100;
        }
        $s = (string) $reais;
        if (str_contains($s, ',')) {
            $s = str_replace(['.', ','], ['', '.'], $s);
        }
        [$int, $dec] = array_pad(explode('.', $s, 2), 2, '0');
        $dec = substr(str_pad($dec, 3, '0'), 0, 3);
        $neg = str_starts_with($int, '-');
        $int = ltrim($int, '-');
        $value = (int) $int * 1000 + (int) $dec; // milésimos
        $cents = intdiv($value + 5, 10);           // meio centavo para cima

        return $neg ? -$cents : $cents;
    }

    public static function format(int $cents): string
    {
        $neg = $cents < 0;
        $cents = abs($cents);

        return ($neg ? '-' : '').'R$ '.number_format(intdiv($cents, 100), 0, ',', '.').','.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Divisão inteira com arredondamento "meio para cima" (half up, sinal simétrico). */
    public static function divRound(int $numerator, int $denominator): int
    {
        if ($denominator <= 0) {
            throw new \InvalidArgumentException('Denominador deve ser positivo.');
        }
        $sign = $numerator < 0 ? -1 : 1;
        $n = abs($numerator);

        return $sign * intdiv(2 * $n + $denominator, 2 * $denominator);
    }

    /** Frações → string decimal com 4 casas, para gravar em decimal(12,4). */
    public static function fractionsToDecimal(int $fractions): string
    {
        $neg = $fractions < 0;
        $f = abs($fractions);

        return ($neg ? '-' : '').intdiv($f, 10000).'.'.str_pad((string) ($f % 10000), 4, '0', STR_PAD_LEFT);
    }

    /** decimal(12,4) do banco → frações. */
    public static function decimalToFractions(string $decimal): int
    {
        $neg = str_starts_with($decimal, '-');
        [$int, $dec] = array_pad(explode('.', ltrim($decimal, '-'), 2), 2, '0');
        $v = (int) $int * 10000 + (int) substr(str_pad($dec, 4, '0'), 0, 4);

        return $neg ? -$v : $v;
    }

    /**
     * Reparte $total (frações) entre as chaves de $weights proporcionalmente,
     * pelo método do maior resto, garantindo que a soma das partes seja exatamente $total.
     * Empates no resto vão para a chave menor (determinístico).
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, int>  $weights
     * @return array<TKey, int>
     */
    public static function allocate(int $total, array $weights): array
    {
        $sum = array_sum($weights);
        if ($sum <= 0) {
            throw new \InvalidArgumentException('Soma dos pesos deve ser positiva.');
        }
        $parts = [];
        $remainders = [];
        foreach ($weights as $k => $w) {
            $raw = $total * $w;
            $parts[$k] = intdiv($raw, $sum);
            $remainders[$k] = $raw % $sum;
        }
        $left = $total - array_sum($parts);
        uksort($remainders, function ($a, $b) use ($remainders) {
            return [$remainders[$b], $a] <=> [$remainders[$a], $b];
        });
        foreach (array_keys($remainders) as $k) {
            if ($left <= 0) {
                break;
            }
            $parts[$k]++;
            $left--;
        }

        return $parts;
    }
}
