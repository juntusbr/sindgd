<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Validação de CNPJ — formato numérico (pré-2026) e alfanumérico (IN RFB 2229/2024).
 *
 * A partir de julho/2026 a Receita Federal emite CNPJs com letras nas 12 primeiras
 * posições. O algoritmo de dígito verificador continua
 * sendo mod-11 mas usa o valor ASCII do caractere menos 48 (A=17 … Z=42).
 * CNPJs antigos puramente numéricos continuam válidos com o mesmo resultado.
 *
 * Formato aceito: [A-Z0-9]{12}\d{2}  (12 chars alfanum + 2 dígitos verificadores)
 */
final class Cnpj
{
    /**
     * Valida um CNPJ, removendo pontuação antes de verificar.
     * Aceita formatos: "12.345.678/0001-90", "12345678000190", "AB.CDE.FGH/0001-90".
     */
    public static function validate(string $raw): bool
    {
        $clean = strtoupper(preg_replace('/[^A-Z0-9]+/', '', $raw) ?? '');

        // Deve ter exatamente 14 chars: 12 alfanum + 2 dígitos verificadores
        if (!preg_match('/^[A-Z0-9]{12}\d{2}$/', $clean)) {
            return false;
        }

        // Rejeita sequências de caracteres todos iguais (ex: 00000000000000)
        if (count(array_unique(str_split($clean))) === 1) {
            return false;
        }

        // Converte cada caractere para o valor oficial: codigo ASCII - 48.
        $values = array_map(
            static fn (string $c): int => ord($c) - 48,
            str_split($clean)
        );

        // Primeiro dígito verificador
        $d1 = self::checkDigit($values, [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
        if ($values[12] !== $d1) {
            return false;
        }

        // Segundo dígito verificador
        $d2 = self::checkDigit($values, [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
        return $values[13] === $d2;
    }

    /**
     * Remove qualquer pontuação e retorna a string limpa com letras maiúsculas.
     * Não valida — use junto com validate() se precisar.
     */
    public static function normalize(string $raw): string
    {
        return strtoupper(preg_replace('/[^A-Z0-9]+/', '', $raw) ?? '');
    }

    /**
     * Aplica a máscara XX.XXX.XXX/XXXX-XX ao CNPJ.
     * Aceita qualquer formato de entrada (com ou sem máscara).
     * CNPJs com menos de 14 chars (ex.: placeholders 99...) são retornados sem máscara.
     */
    public static function format(string $raw): string
    {
        $clean = substr(self::normalize($raw), 0, 14);
        if (strlen($clean) < 14) {
            return $clean;
        }
        return substr($clean, 0, 2) . '.' . substr($clean, 2, 3) . '.' . substr($clean, 5, 3)
            . '/' . substr($clean, 8, 4) . '-' . substr($clean, 12, 2);
    }

    /** @param list<int> $values @param list<int> $weights */
    private static function checkDigit(array $values, array $weights): int
    {
        $sum = 0;
        foreach ($weights as $i => $w) {
            $sum += $values[$i] * $w;
        }
        $r = $sum % 11;
        return $r < 2 ? 0 : 11 - $r;
    }
}
